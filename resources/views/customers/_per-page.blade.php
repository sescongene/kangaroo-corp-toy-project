<div>
    <label for="per-page" class="block text-sm font-medium text-gray-700">Results per page</label>
    <select id="per-page" name="per_page" class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
        @foreach (\App\Models\Customer::PAGE_SIZES as $pageSize)
            <option value="{{ $pageSize }}" @selected($perPage === $pageSize)>{{ $pageSize }}</option>
        @endforeach
    </select>
    @error('per_page')
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
