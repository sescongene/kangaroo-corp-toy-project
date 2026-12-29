<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerLookupRequest;
use App\Models\Customer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(CustomerLookupRequest $request): View
    {
        $search = $request->validated('search');
        $field = $request->validated('field') ?? 'any';
        $status = $request->validated('status');
        $perPage = (int) ($request->validated('per_page') ?? Customer::DEFAULT_PAGE_SIZE);
        $filters = $request->safe()->only(['status']);
        $hasLookup = filled($search) || filled($status);
        $searchTotal = null;
        $searchTotalCapped = false;

        if ($hasLookup && config('scout.driver') === 'meilisearch') {
            $customers = $this->searchMeilisearch($search ?? '', $field, $status, $perPage);
            $customers->appends('query', null);
            $searchTotal = $customers->total();
            $searchTotalCapped = $searchTotal >= config('scout.meilisearch.index-settings.'.Customer::class.'.pagination.maxTotalHits');
        } else {
            $customers = $this->searchDatabase($search, $field, $status, $hasLookup, $perPage);
        }

        return view('customers.index', [
            'customers' => $customers->appends($request->validated()),
            'search' => $search,
            'field' => $field,
            'searchFields' => CustomerLookupRequest::FIELDS,
            'filters' => $filters,
            'perPage' => $perPage,
            'statuses' => Customer::STATUSES,
            'searchTotal' => $searchTotal,
            'searchTotalCapped' => $searchTotalCapped,
        ]);
    }

    private function searchDatabase(?string $search, string $field, ?string $status, bool $hasLookup, int $perPage): Paginator
    {
        $query = Customer::query()->latest();

        if (! $hasLookup) {
            return $query->paginate($perPage);
        }

        if (filled($status)) {
            $query->where('status', $status);
        }

        if (filled($search)) {
            $pattern = "%{$search}%";

            if ($field === 'any') {
                $query->where(function (Builder $query) use ($pattern): void {
                    $query->where('name', 'like', $pattern)
                        ->orWhere('email', 'like', $pattern)
                        ->orWhere('phone', 'like', $pattern)
                        ->orWhere('company', 'like', $pattern);
                });
            } else {
                $query->where($field, 'like', $pattern);
            }
        }

        return $query->orderByDesc('id')->simplePaginate($perPage);
    }

    private function searchMeilisearch(string $search, string $field, ?string $status, int $perPage): LengthAwarePaginator
    {
        $options = ['matchingStrategy' => 'all'];

        if ($field === 'phone') {
            $options['attributesToSearchOn'] = ['phone', 'phone_digits', 'phone_last_four'];
        } elseif ($field !== 'any') {
            $options['attributesToSearchOn'] = [$field];
        }

        if (in_array($field, ['any', 'phone'], true) && preg_match('/\A(?=.*[0-9])[0-9+().\s-]+\z/s', $search) === 1) {
            $search = preg_replace('/[^0-9]/', '', $search) ?? $search;
        }

        $query = Customer::search($search)->options($options);

        if (filled($status)) {
            $query->where('status', $status);
        }

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);
    }

    public function create()
    {
        return view('customers.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:50',
            'company' => 'nullable|string|max:255',
            'status' => 'required|in:active,inactive',
        ]);

        Customer::create($validated);

        return redirect()->route('customers.index')
            ->with('success', 'Customer created successfully.');
    }

    public function edit(Customer $customer)
    {
        return view('customers.edit', compact('customer'));
    }

    public function update(Request $request, Customer $customer)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:50',
            'company' => 'nullable|string|max:255',
            'status' => 'required|in:active,inactive',
        ]);

        $customer->update($validated);

        return redirect()->route('customers.index')
            ->with('success', 'Customer updated successfully.');
    }

    public function destroy(Customer $customer)
    {
        return redirect()->route('customers.index')
            ->with('success', 'Customer deleted successfully.');
    }
}
