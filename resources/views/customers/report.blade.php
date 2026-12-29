@extends('layouts.app')

@section('title', 'Customer report')

@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold text-gray-900">Customer report</h1>
        <a href="{{ route('customers.index', \Illuminate\Support\Arr::only($filters, ['status'])) }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-900">Back to customers</a>
    </div>

    <form method="GET" action="{{ route('customers.report.index') }}" class="mb-6 rounded-lg bg-white p-4 shadow">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
            <div>
                <label for="report-name" class="block text-sm font-medium text-gray-700">Customer name</label>
                <input id="report-name" type="text" name="name" value="{{ $filters['name'] ?? '' }}" placeholder="Name contains" maxlength="255"
                    class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                @error('name')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="report-email" class="block text-sm font-medium text-gray-700">Email</label>
                <input id="report-email" type="text" inputmode="email" name="email" value="{{ $filters['email'] ?? '' }}" placeholder="Email contains" maxlength="255"
                    class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                @error('email')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="report-phone" class="block text-sm font-medium text-gray-700">Phone</label>
                <input id="report-phone" type="tel" name="phone" value="{{ $filters['phone'] ?? '' }}" placeholder="Full number or digits" maxlength="50"
                    class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                @error('phone')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="report-company" class="block text-sm font-medium text-gray-700">Company</label>
                <input id="report-company" type="text" name="company" value="{{ $filters['company'] ?? '' }}" placeholder="Exact company name" maxlength="255"
                    class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                @error('company')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="report-status" class="block text-sm font-medium text-gray-700">Status</label>
                <select id="report-status" name="status" class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? null) === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
                @error('status')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            @include('customers._per-page', ['perPage' => $perPage])
        </div>
        <input type="hidden" name="run" value="1">
        <button type="submit" class="mt-4 rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Run report</button>
    </form>

    @isset($customers)
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm font-medium text-gray-700">{{ number_format($customers->total()) }} {{ Str::plural('customer', $customers->total()) }}</p>
            @if ($customers->total() > 0)
                <a href="{{ route('customers.report.export', $filters) }}" class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Download CSV</a>
            @endif
        </div>

        <div class="overflow-x-auto rounded-lg bg-white shadow">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50 text-left text-xs font-medium uppercase text-gray-500">
                    <tr>
                        <th scope="col" class="whitespace-nowrap px-4 py-3">Customer ID</th>
                        <th scope="col" class="px-4 py-3">Name</th>
                        <th scope="col" class="px-4 py-3">Email</th>
                        <th scope="col" class="px-4 py-3">Phone</th>
                        <th scope="col" class="px-4 py-3">Company</th>
                        <th scope="col" class="px-4 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 text-sm text-gray-700">
                    @forelse ($customers as $customer)
                        <tr>
                            <td class="px-4 py-3">{{ $customer->id }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $customer->name }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $customer->email ?? '-' }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $customer->phone ?? '-' }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $customer->company ?? '-' }}</td>
                            <td class="px-4 py-3">{{ ucfirst($customer->status) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-gray-500">{{ $customers->total() ? 'No customers on this page.' : 'No customers match the report filters.' }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($customers->hasPages())
            <div class="mt-4">
                {{ $customers->links() }}
            </div>
        @endif
    @endisset
@endsection
