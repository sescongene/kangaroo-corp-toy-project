<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerReportRequest;
use App\Models\Customer;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerReportController extends Controller
{
    public function index(CustomerReportRequest $request): View
    {
        $filters = $request->filters();
        $selectedPageSize = $request->validated('per_page');
        $perPage = (int) ($selectedPageSize ?? Customer::DEFAULT_PAGE_SIZE);
        $customers = $request->boolean('run')
            ? $this->matchingCustomers($filters)->orderBy('id')->paginate($perPage)
                ->appends([...$filters, 'run' => 1, 'per_page' => $selectedPageSize])
            : null;

        return view('customers.report', [
            'filters' => $filters,
            'customers' => $customers,
            'perPage' => $perPage,
            'statuses' => Customer::STATUSES,
        ]);
    }

    public function export(CustomerReportRequest $request): StreamedResponse
    {
        $query = $this->matchingCustomers($request->filters())
            ->select(['id', 'name', 'email', 'phone', 'company', 'status']);

        return response()->streamDownload(function () use ($query): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new RuntimeException('Could not open the CSV download stream.');
            }

            try {
                fputcsv($stream, ['Customer ID', 'Name', 'Email', 'Phone', 'Company', 'Status'], escape: '');

                foreach ($query->lazyById() as $customer) {
                    fputcsv($stream, [
                        $customer->id,
                        $customer->name,
                        $customer->email,
                        $customer->phone,
                        $customer->company,
                        $customer->status,
                    ], escape: '');
                }
            } finally {
                fclose($stream);
            }
        }, 'customer-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  array{name?: ?string, email?: ?string, phone?: ?string, company?: ?string, status?: ?string}  $filters
     * @return Builder<Customer>
     */
    private function matchingCustomers(array $filters): Builder
    {
        $query = Customer::query()->matchingCompanyAndStatus($filters['company'] ?? null, $filters['status'] ?? null);

        foreach (['name', 'email'] as $column) {
            $value = $filters[$column] ?? null;

            if (filled($value)) {
                $literal = strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']);
                $query->whereRaw("{$column} LIKE ? ESCAPE '!'", ["%{$literal}%"]);
            }
        }

        $phone = $filters['phone'] ?? null;

        if (filled($phone)) {
            $digits = preg_replace('/[^0-9]/', '', $phone);
            $phoneColumn = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', ''), '.', '')";
            $query->whereRaw("{$phoneColumn} LIKE ?", ["%{$digits}%"]);
        }

        return $query;
    }
}
