<?php

namespace App\Http\Requests;

use App\Models\Customer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerReportRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50', 'regex:/[0-9]/'],
            'company' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(Customer::STATUSES)],
            'run' => ['sometimes', 'boolean'],
            'per_page' => [Rule::excludeIf($this->routeIs('customers.report.export')), 'nullable', 'integer', Rule::in(Customer::PAGE_SIZES)],
        ];
    }

    /**
     * @return array{name?: ?string, email?: ?string, phone?: ?string, company?: ?string, status?: ?string}
     */
    public function filters(): array
    {
        return $this->safe()->only(['name', 'email', 'phone', 'company', 'status']);
    }
}
