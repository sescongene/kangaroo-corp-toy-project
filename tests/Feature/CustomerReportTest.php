<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.customer_reports_demo' => true]);
        $this->withoutVite();
    }

    public function test_lookup_carries_only_explicit_filters_to_the_report_review(): void
    {
        $filters = ['status' => 'active'];
        $reportUrl = route('customers.report.index', $filters);

        $lookup = $this->get(route('customers.index', ['search' => 'Ella Torres', 'field' => 'name', 'company' => 'North Cooling', 'per_page' => 50, ...$filters]));

        $lookup->assertOk()->assertSee($reportUrl)->assertSeeText('Create report')->assertDontSee('name="company"', false);
        $this->get($reportUrl)->assertOk()
            ->assertViewHas('filters', $filters)
            ->assertViewHas('customers', null)
            ->assertSee('value="25" selected', false)
            ->assertDontSeeText('Download CSV');
    }

    public function test_report_filters_count_all_rows_and_keep_the_criteria_when_paging(): void
    {
        $matches = Customer::factory()->count(26)->create([
            'name' => 'Ella_20% Torres',
            'email' => 'ella+work@example.test',
            'phone' => '(02) 9555-7643',
            'company' => 'North Cooling',
            'status' => 'active',
        ]);
        Customer::factory()->create([
            'name' => 'EllaX201 Torres',
            'email' => 'ella+work@example.test',
            'phone' => '(02) 9555-7643',
            'company' => 'North Cooling',
            'status' => 'active',
        ]);
        $filters = ['name' => 'Ella_20%', 'email' => 'ella+work', 'phone' => '95557643', 'company' => 'North Cooling', 'status' => 'active'];

        $report = $this->get(route('customers.report.index', ['run' => 1, 'page' => 2, ...$filters]));

        $report->assertOk()->assertSeeText('26 customers')
            ->assertSee(route('customers.report.export', $filters));
        $page = $report->viewData('customers');
        $this->assertSame([$matches->last()->id], $page->getCollection()->modelKeys());
        parse_str(parse_url($page->previousPageUrl(), PHP_URL_QUERY), $previousQuery);
        $this->assertSame($filters, array_intersect_key($previousQuery, $filters));
        $this->assertSame('1', $previousQuery['run']);
    }

    public function test_report_pagination_keeps_the_selected_page_size_and_filters(): void
    {
        $filters = ['company' => 'North Cooling'];
        $matches = Customer::factory()->count(11)->create($filters);

        $response = $this->get(route('customers.report.index', [...$filters, 'run' => 1, 'per_page' => 10, 'page' => 2]));

        $response->assertOk()->assertSee('value="10" selected', false)
            ->assertSee(route('customers.report.index', [...$filters, 'run' => 1, 'per_page' => 10, 'page' => 1]))
            ->assertSee(route('customers.report.export', $filters))
            ->assertViewHas('customers', fn ($customers): bool => $customers->getCollection()->modelKeys() === [$matches->last()->id]);
    }

    public function test_csv_exports_every_filtered_customer_across_batches_in_id_order(): void
    {
        $attributes = [
            'name' => 'Ella "Elle", Torres',
            'email' => 'ella@example.test',
            'phone' => '0456 007 643',
            'company' => 'North Cooling',
            'status' => 'active',
        ];
        $matches = Customer::factory()->count(1001)->create($attributes);
        Customer::factory()->create([...$attributes, 'name' => 'Ella North']);
        Customer::factory()->create([...$attributes, 'email' => 'ella@other.test']);
        Customer::factory()->create([...$attributes, 'phone' => '0456 007 649']);
        Customer::factory()->create([...$attributes, 'status' => 'inactive']);
        Customer::factory()->create([...$attributes, 'company' => 'South Cooling']);
        $filters = [
            'name' => 'Torres',
            'email' => '@example.test',
            'phone' => '007-643',
            'company' => 'North Cooling',
            'status' => 'active',
        ];

        $response = $this->get(route('customers.report.export', [...$filters, 'per_page' => 10, 'page' => 2]));

        $response->assertOk()->assertStreamed()->assertDownload('customer-report.csv')
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = fopen('php://memory', 'w+');
        fwrite($csv, $response->streamedContent());
        rewind($csv);
        $header = fgetcsv($csv, escape: '');
        $rows = [];
        while (($row = fgetcsv($csv, escape: '')) !== false) {
            $rows[] = $row;
        }
        fclose($csv);

        $report = $this->get(route('customers.report.index', ['run' => 1, ...$filters]));
        $report->assertOk()->assertSeeText('1,001 customers');
        $this->assertCount($report->viewData('customers')->total(), $rows);
        $this->assertSame(['Customer ID', 'Name', 'Email', 'Phone', 'Company', 'Status'], $header);
        $this->assertSame($matches->modelKeys(), array_map('intval', array_column($rows, 0)));
        $this->assertSame([(string) $matches->first()->id, ...array_values($attributes)], $rows[0]);
    }

    public function test_report_and_export_are_unavailable_when_the_demo_is_disabled(): void
    {
        config(['app.customer_reports_demo' => false]);

        $this->get(route('customers.report.index'))->assertForbidden();
        $this->get(route('customers.report.export'))->assertForbidden();
        $this->get(route('customers.index'))->assertOk()->assertDontSeeText('Create report');
    }

    public function test_invalid_report_filters_return_to_the_review_form(): void
    {
        $reportUrl = route('customers.report.index');

        $response = $this->from($reportUrl)->get(route('customers.report.index', [
            'email' => ['ella@example.test'],
            'phone' => 'no digits',
            'company' => ['North Cooling'],
            'status' => 'unknown',
            'per_page' => [25],
            'run' => 1,
        ]));

        $response->assertRedirect($reportUrl)->assertSessionHasErrors(['email', 'phone', 'company', 'status', 'per_page']);
        $this->get($reportUrl)->assertOk()->assertViewHas('customers', null);
    }

    public function test_report_and_export_cannot_be_enabled_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get(route('customers.report.index'))->assertForbidden();
        $this->get(route('customers.report.export'))->assertForbidden();
    }
}
