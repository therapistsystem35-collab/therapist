<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Models;

use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Therapists\Models\TherapistLocation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A map or contact button code from a WhatsApp appointment message. Only the hash is stored.
 *
 * @property int $appointment_schedule_id
 * @property int|null $therapist_location_id
 * @property AppointmentLinkPurpose $purpose
 */
class AppointmentLinkCode extends Model
{
    protected $table = 'appointment_link_codes';

    protected $fillable = [
        'appointment_schedule_id',
        'therapist_location_id',
        'purpose',
        'code_hash',
        'expires_at',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'purpose' => AppointmentLinkPurpose::class,
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AppointmentSchedule, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(AppointmentSchedule::class, 'appointment_schedule_id');
    }

    /**
     * withTrashed: a location soft deleted after the message went out still has the address and
     * phone the patient was sent.
     *
     * @return BelongsTo<TherapistLocation, $this>
     */
    public function therapistLocation(): BelongsTo
    {
        return $this->belongsTo(TherapistLocation::class, 'therapist_location_id')->withTrashed();
    }
}
