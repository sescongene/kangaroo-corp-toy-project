<?php

namespace Tests\Feature;

use App\Models\Customer;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Meilisearch\Client;
use Tests\TestCase;

class MeilisearchCustomerSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_displays_the_search_index_total_and_keeps_the_phone_search_in_links(): void
    {
        $customer = Customer::factory()->create(['name' => 'Riley Sample', 'phone' => '(02) 9555 7643']);
        $history = [];
        $this->fakeMeilisearch(['hits' => [['id' => $customer->id]], 'totalHits' => 14], $history);

        $response = $this->withoutVite()->get(route('customers.index', ['search' => '(02) 9555 7643', 'per_page' => 10]));

        $response->assertOk()->assertSeeText('14 matches')->assertSeeText('Riley Sample')->assertDontSeeText('Showing');
        $page = $response->viewData('customers');
        parse_str(parse_url($page->nextPageUrl(), PHP_URL_QUERY), $nextQuery);
        $this->assertSame(['search' => '(02) 9555 7643', 'per_page' => '10', 'page' => '2'], $nextQuery);
        $this->assertCount(1, $history);
        $payload = json_decode((string) $history[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('0295557643', $payload['q']);
        $this->assertSame(10, $payload['hitsPerPage']);
        $this->assertSame(['created_at:desc', 'id:desc'], $payload['sort']);
    }

    public function test_a_total_at_the_index_limit_is_displayed_as_a_lower_bound(): void
    {
        $history = [];
        $this->fakeMeilisearch(['hits' => [], 'totalHits' => 1000], $history);

        $response = $this->withoutVite()->get(route('customers.index', ['search' => 'Smith', 'per_page' => 100, 'page' => 11]));

        $response->assertOk()
            ->assertSeeText('1,000+ matches')
            ->assertSeeText('No customers on this page.')
            ->assertSeeText('Return to the first page.')
            ->assertSee(route('customers.index', ['search' => 'Smith', 'field' => 'any', 'per_page' => 100]));
    }

    public function test_an_empty_search_result_shows_zero_matches(): void
    {
        $history = [];
        $this->fakeMeilisearch(['hits' => [], 'totalHits' => 0], $history);

        $response = $this->withoutVite()->get(route('customers.index', ['search' => 'no hits']));

        $response->assertOk()->assertSeeText('0 matches')->assertSeeText('No customers found.');
    }

    public function test_customer_lookup_indexes_normalized_phone_digits_and_the_last_four(): void
    {
        $customer = Customer::factory()->make(['phone' => '(02) 9555 7643']);

        $fields = $customer->toSearchableArray();

        $this->assertSame('0295557643', $fields['phone_digits']);
        $this->assertSame('7643', $fields['phone_last_four']);
    }

    public function test_company_remains_a_search_field_without_a_standalone_filter(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'Ella Torres',
            'company' => 'North Cooling',
            'status' => 'active',
        ]);
        $history = [];
        $this->fakeMeilisearch(['hits' => [['id' => $customer->id]], 'totalHits' => 1], $history);

        $response = $this->withoutVite()->get(route('customers.index', [
            'search' => 'North Cooling',
            'field' => 'company',
            'company' => 'Ignored company filter',
            'status' => 'active',
        ]));

        $response->assertOk()->assertSeeText('Ella Torres');
        $this->assertCount(1, $history);
        $payload = json_decode((string) $history[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('North Cooling', $payload['q']);
        $this->assertSame(['company'], $payload['attributesToSearchOn']);
        $this->assertSame('status="active"', $payload['filter']);
    }

    public function test_status_can_filter_the_index_without_search_text(): void
    {
        $history = [];
        $this->fakeMeilisearch(['hits' => [], 'totalHits' => 0], $history);

        $response = $this->withoutVite()->get(route('customers.index', ['status' => 'inactive']));

        $response->assertOk()->assertSeeText('0 matches');
        $this->assertCount(1, $history);
        $payload = json_decode((string) $history[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('', $payload['q']);
        $this->assertSame(25, $payload['hitsPerPage']);
        $this->assertSame('status="inactive"', $payload['filter']);
    }

    /**
     * @param  array{hits: list<array{id: int}>, totalHits: int}  $result
     * @param  array<int, array<string, mixed>>  $history
     */
    private function fakeMeilisearch(array $result, array &$history): void
    {
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode($result, JSON_THROW_ON_ERROR)),
        ]));
        $stack->push(Middleware::history($history));

        config(['scout.driver' => 'meilisearch']);
        $this->app->instance(Client::class, new Client('http://meilisearch.test:7700', httpClient: new HttpClient(['handler' => $stack])));
    }
}
