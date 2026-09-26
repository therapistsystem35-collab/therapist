<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseCategory extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<CompanyExpense, $this>
     */
    public function companyExpenses(): HasMany
    {
        return $this->hasMany(CompanyExpense::class);
    }
}
