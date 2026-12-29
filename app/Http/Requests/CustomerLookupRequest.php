<?php

namespace App\Http\Requests;

use App\Models\Customer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerLookupRequest extends FormRequest
{
    public const FIELDS = [
        'any' => 'Any field',
        'name' => 'Name',
        'email' => 'Email',
        'phone' => 'Phone',
        'company' => 'Company',
    ];

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'field' => ['nullable', Rule::in(array_keys(self::FIELDS))],
            'status' => ['nullable', Rule::in(Customer::STATUSES)],
            'per_page' => ['nullable', 'integer', Rule::in(Customer::PAGE_SIZES)],
        ];
    }

    protected function prepareForValidation(): void
    {
        $search = $this->query('search');
        abort_unless($search === null || is_string($search), 400);
    }
}
