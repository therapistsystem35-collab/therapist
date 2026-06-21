<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Models;

use App\Domains\Subscriptions\Enums\DiscountType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscountSubscriptionPlan extends Model
{
    protected $fillable = [
        'subscription_plan_id',
        'has_1_month',
        'has_3_month',
        'has_6_month',
        'has_12_month',
        'is_active',
        'expiry_date',
        'discount_type',
        'discount_value',
    ];

    protected function casts(): array
    {
        return [
            'subscription_plan_id' => 'integer',
            'has_1_month' => 'boolean',
            'has_3_month' => 'boolean',
            'has_6_month' => 'boolean',
            'has_12_month' => 'boolean',
            'is_active' => 'boolean',
            'expiry_date' => 'date',
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:2',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }
}
