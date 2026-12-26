<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Models;

use App\Domains\Subscriptions\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AddonPayment extends Model
{
    protected $fillable = [
        'therapist_addon_id',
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

    /** @return BelongsTo<TherapistAddon, $this> */
    public function therapistAddon(): BelongsTo
    {
        return $this->belongsTo(TherapistAddon::class, 'therapist_addon_id');
    }
}
