<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Models;

use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SubscriptionExpiryWhatsAppDelivery extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    protected $table = 'subscription_expiry_whatsapp_deliveries';

    protected $fillable = [
        'therapist_profile_id',
        'captured_subscription_ends_at',
        'status',
        'sent_at',
        'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'captured_subscription_ends_at' => 'datetime',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<TherapistProfile, $this> */
    public function therapistProfile(): BelongsTo
    {
        return $this->belongsTo(TherapistProfile::class);
    }
}
