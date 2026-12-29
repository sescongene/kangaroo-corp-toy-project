<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function searchableFields(): array
    {
        return [
            'name fragment' => ['name', 'Jules McLaren', 'claren'],
            'email fragment' => ['email', 'jules+parts@example.test', '+parts@'],
            'last four phone digits' => ['phone', '(02) 9555 7643', '7643'],
            'company fragment' => ['company', 'North Refrigeration Ltd', 'frigeration'],
        ];
    }

    #[DataProvider('searchableFields')]
    public function test_search_matches_fragments_in_each_customer_field(string $field, string $value, string $search): void
    {
        $attributes = [
            'name' => 'Matching customer',
            'email' => null,
            'phone' => null,
            'company' => null,
        ];
        $match = Customer::factory()->create(array_replace($attributes, [$field => $value]));
        Customer::factory()->create(array_replace($attributes, ['name' => 'Unrelated customer']));

        $response = $this->get(route('customers.index', ['search' => $search]));

        $response->assertOk()
            ->assertViewHas('customers', fn ($customers): bool => $customers->getCollection()->modelKeys() === [$match->id]);
    }

    public function test_search_displays_an_empty_state_when_no_customers_match(): void
    {
        Customer::factory()->create([
            'name' => 'Taylor Example',
            'email' => null,
            'phone' => null,
            'company' => null,
        ]);

        $response = $this->get(route('customers.index', ['search' => 'no matching term']));

        $response->assertOk()->assertSeeText('No customers found.');
    }

    public function test_blank_search_keeps_numbered_pages_and_the_exact_total(): void
    {
        Customer::factory()->count(26)->create();

        $response = $this->get(route('customers.index', ['search' => '', 'page' => 2]));

        $response->assertOk()
            ->assertSee('value="25" selected', false)
            ->assertViewHas('customers', fn ($customers): bool => $customers->total() === 26
                && $customers->perPage() === 25
                && $customers->lastPage() === 2
                && $customers->currentPage() === 2
                && $customers->count() === 1);
    }

    public function test_blank_search_uses_the_selected_page_size(): void
    {
        Customer::factory()->count(11)->create();

        $response = $this->get(route('customers.index', ['per_page' => 10]));

        $response->assertOk()->assertSee('value="10" selected', false)
            ->assertSee(route('customers.index', ['per_page' => 10, 'page' => 2]))
            ->assertViewHas('customers', fn ($customers): bool => $customers->currentPage() === 1
                && $customers->count() === 10);
    }

    public function test_filtered_pages_keep_the_search_and_order_customers_with_equal_timestamps(): void
    {
        $tiedCustomers = Customer::factory()->count(11)->create([
            'company' => 'Arctic Parts',
            'created_at' => '2026-01-02 12:00:00',
        ]);
        $olderCustomer = Customer::factory()->create([
            'company' => 'Arctic Parts',
            'created_at' => '2026-01-01 12:00:00',
        ]);
        $expectedOrder = [...array_reverse($tiedCustomers->modelKeys()), $olderCustomer->id];
        DB::enableQueryLog();

        $firstResponse = $this->get(route('customers.index', ['search' => 'Arctic Parts', 'per_page' => 10]));

        $customerQueries = collect(DB::getQueryLog())
            ->filter(fn (array $query): bool => str_contains($query['query'], 'customers'));
        DB::disableQueryLog();

        $firstResponse->assertOk()->assertDontSeeText('Showing');
        $this->assertCount(1, $customerQueries);
        $firstPage = $firstResponse->viewData('customers');
        $this->assertSame(array_slice($expectedOrder, 0, 10), $firstPage->getCollection()->modelKeys());
        $this->assertNull($firstPage->previousPageUrl());
        $nextUrl = $firstPage->nextPageUrl();
        $this->assertNotNull($nextUrl);
        parse_str(parse_url($nextUrl, PHP_URL_QUERY), $nextQuery);
        $this->assertSame('Arctic Parts', $nextQuery['search']);
        $this->assertSame('10', $nextQuery['per_page']);

        $secondResponse = $this->get($nextUrl);

        $secondResponse->assertOk();
        $secondPage = $secondResponse->viewData('customers');
        $this->assertSame(array_slice($expectedOrder, 10), $secondPage->getCollection()->modelKeys());
        $this->assertNull($secondPage->nextPageUrl());
        $previousUrl = $secondPage->previousPageUrl();
        $this->assertNotNull($previousUrl);
        $this->get($previousUrl)->assertOk()->assertViewHas('customers', fn ($customers): bool => $customers->getCollection()->modelKeys() === array_slice($expectedOrder, 0, 10));
    }

    public function test_zero_is_a_search_term(): void
    {
        $match = Customer::factory()->create(['phone' => '0424 555 777']);
        Customer::factory()->create(['name' => 'Unrelated customer', 'email' => null, 'phone' => null, 'company' => null]);

        $response = $this->get(route('customers.index', ['search' => '0']));

        $response->assertOk()->assertSeeText('Clear')
            ->assertViewHas('customers', fn ($customers): bool => $customers->getCollection()->modelKeys() === [$match->id]);
    }

    public function test_search_rejects_array_input(): void
    {
        $response = $this->get(route('customers.index', ['search' => ['unexpected']]));

        $response->assertBadRequest();
    }

    public function test_search_rejects_an_unsupported_page_size(): void
    {
        $url = route('customers.index');

        $response = $this->from($url)->get(route('customers.index', ['per_page' => 1000]));

        $response->assertRedirect($url)->assertSessionHasErrors(['per_page']);
    }
}
