<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\Models;

use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhishPaymentIntent extends Model
{
    /** The newest event_log entries kept on the row. */
    public const int EVENT_LOG_MAX = 50;

    protected $fillable = [
        'external_id',
        'purpose',
        'amount',
        'currency',
        'status',
        'collect_url',
        'subscription_id',
        'payment_id',
        'initiated_by_user_id',
        'context',
        'event_log',
        'last_error',
        'provider_response',
        'payer_phone',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'purpose' => WhishPaymentPurpose::class,
            'status' => WhishPaymentIntentStatus::class,
            'context' => 'array',
            'event_log' => 'array',
            'provider_response' => 'array',
        ];
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function initiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by_user_id');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function appendEvent(string $type, array $payload = []): void
    {
        $log = $this->event_log ?? [];
        $log[] = [
            'at' => now()->toIso8601String(),
            'type' => $type,
            'payload' => $payload,
        ];

        // Public callbacks can append again and again: keep the newest entries, never an ever-growing row.
        if (count($log) > self::EVENT_LOG_MAX) {
            $log = array_slice($log, -self::EVENT_LOG_MAX);
        }

        $this->forceFill(['event_log' => $log])->save();
    }
}
