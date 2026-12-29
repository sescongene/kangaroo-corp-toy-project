<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Laravel\Scout\Searchable;

class Customer extends Model
{
    use HasFactory;
    use Searchable;

    public const STATUSES = ['active', 'inactive'];

    public const PAGE_SIZES = [10, 25, 50, 100];

    public const DEFAULT_PAGE_SIZE = 25;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'company',
        'status',
    ];

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    #[Scope]
    protected function matchingCompanyAndStatus(Builder $query, ?string $company, ?string $status): Builder
    {
        return $query
            ->when(filled($company), fn (Builder $query): Builder => $query->where('company', $company))
            ->when(filled($status), fn (Builder $query): Builder => $query->where('status', $status));
    }

    /**
     * @return array{id: int, name: string, email: ?string, phone: ?string, phone_digits: ?string, phone_last_four: ?string, company: ?string, status: string, created_at: int}
     */
    public function toSearchableArray(): array
    {
        $phoneDigits = preg_replace('/[^0-9]/', '', $this->phone ?? '') ?? '';

        return [
            'id' => (int) $this->getKey(),
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'phone_digits' => $phoneDigits !== '' ? $phoneDigits : null,
            'phone_last_four' => strlen($phoneDigits) >= 4 ? substr($phoneDigits, -4) : null,
            'company' => $this->company,
            'status' => $this->status,
            'created_at' => $this->created_at?->getTimestamp() ?? PHP_INT_MIN,
        ];
    }
}
