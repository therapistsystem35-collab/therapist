<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Models;

use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Users\Models\User;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    use HasFactory;

    protected static function newFactory(): SubscriptionFactory
    {
        return SubscriptionFactory::new();
    }

    protected $fillable = [
        'therapist_id',
        'plan_id',
        'duration',
        'plan_json',
        'discount_json',
        'discount_id',
        'total_price',
        'status',
        'cancelled_at',
        'is_grace',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'plan_json' => 'array',
            'discount_json' => 'array',
            'discount_id' => 'integer',
            'duration' => 'integer',
            'total_price' => 'decimal:2',
            'status' => SubscriptionStatus::class,
            'cancelled_at' => 'datetime',
            'is_grace' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    /** @return BelongsTo<DiscountSubscriptionPlan, $this> */
    public function discount(): BelongsTo
    {
        return $this->belongsTo(DiscountSubscriptionPlan::class, 'discount_id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
