<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Models;

use App\Domains\Subscriptions\Enums\PaymentStatus;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use HasFactory;

    protected static function newFactory(): PaymentFactory
    {
        return PaymentFactory::new();
    }

    protected $fillable = [
        'subscription_id',
        'amount',
        'currency',
        'payment_provider',
        'transaction_id',
        'status',
        'paid_at',
        'failed_at',
        'invoice_number',
        'provider_response',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'status' => PaymentStatus::class,
            'paid_at' => 'datetime',
            'failed_at' => 'datetime',
            'provider_response' => 'array',
        ];
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
