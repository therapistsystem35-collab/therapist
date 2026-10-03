<?php

declare(strict_types=1);

namespace App\Domains\Booking\Models;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestSource;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Database\Factories\BookingRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A patient's request for a slot (spec 16.5).
 *
 * Identity and intake are encrypted at rest. Because the casts are `encrypted`,
 * every write must go through Eloquent — a query builder `update()` would store
 * plaintext into a column that is read back through the decrypter, corrupting it
 * irreversibly (spec rule 15.5.1, 11.1.6).
 *
 * `phone_e164` stays encrypted and is never queried; lookups use `phone_hash`,
 * which is indexed. Patient matching is a separate concern and goes through
 * `users.phone_normalized` (decision 8).
 */
class BookingRequest extends Model
{
    /** @use HasFactory<BookingRequestFactory> */
    use HasFactory;

    protected static function newFactory(): BookingRequestFactory
    {
        return BookingRequestFactory::new();
    }

    protected $table = 'booking_requests';

    protected $fillable = [
        'uuid',
        'therapist_id',
        'therapist_location_id',
        'patient_id',
        'phone_owner_user_id',
        'source',
        'patient_type',
        'date',
        'start_time',
        'duration_min',
        'timezone_snapshot',
        'status',
        'phone_e164',
        'phone_hash',
        'full_name',
        'dob',
        'gender',
        'email',
        'heard_from',
        'intake',
        'utm',
        'reject_reason',
        'manage_token_hash',
        'idempotency_key',
        'expires_at',
        'decided_by',
        'decided_at',
        'appointment_schedule_id',
        'purged_at',
        'ip_hash',
    ];

    protected function casts(): array
    {
        return [
            'status' => BookingRequestStatus::class,
            'source' => BookingRequestSource::class,
            'patient_type' => BookingPatientType::class,
            'date' => 'date',
            'duration_min' => 'integer',
            'expires_at' => 'datetime',
            'decided_at' => 'datetime',
            'purged_at' => 'datetime',
            // Encrypted at rest (spec 15.4.4). Eloquent-only writes.
            'phone_e164' => 'encrypted',
            'full_name' => 'encrypted',
            'dob' => 'encrypted',
            'email' => 'encrypted',
            'intake' => 'encrypted:array',
            'utm' => 'array',
        ];
    }

    // ─── Relationships ───────────────────────────────────────────────────────

    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    /**
     * withTrashed: a soft-deleted location is "inactive", and a pending request
     * pointing at one must still render so the therapist can reject it
     * (spec 5.4.5, edge case 9).
     *
     * Nullable: the FK is ON DELETE SET NULL so a hard location delete releases the
     * link rather than erasing the request. Every request is created with a
     * location, so null here means "the location was hard deleted", not "never set".
     */
    public function therapistLocation(): BelongsTo
    {
        return $this->belongsTo(TherapistLocation::class, 'therapist_location_id')->withTrashed();
    }

    /**
     * withTrashed: edge case 35 — a patient soft-deleted between request and
     * accept must be visible so accept can be blocked with an explanation
     * instead of a blank row.
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id')->withTrashed();
    }

    /**
     * The user who already owns this phone, if any. A hint for the accept modal
     * (spec 16.5), never an authorisation input.
     */
    public function phoneOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'phone_owner_user_id');
    }

    public function appointmentSchedule(): BelongsTo
    {
        return $this->belongsTo(AppointmentSchedule::class, 'appointment_schedule_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    // ─── Scopes ──────────────────────────────────────────────────────────────

    /**
     * Requests that occupy capacity (spec 6.1.7).
     *
     * @param  Builder<self>  $query
     */
    public function scopeHoldingSlot(Builder $query): void
    {
        $query->whereIn('status', BookingRequestStatus::holdingValues());
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', BookingRequestStatus::Pending->value);
    }

    // ─── Derived state ───────────────────────────────────────────────────────

    public function holdsSlot(): bool
    {
        return $this->status->holdsSlot();
    }

    public function isFinal(): bool
    {
        return $this->status->isFinal();
    }

    /**
     * Identity and intake already stripped by the purge job (spec 15.4.5).
     */
    public function isPurged(): bool
    {
        return $this->purged_at !== null;
    }
}
