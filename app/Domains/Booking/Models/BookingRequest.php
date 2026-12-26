<?php

declare(strict_types=1);

namespace App\Domains\Booking\Models;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingForWhom;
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
 * Identity is encrypted at rest. Because the casts are `encrypted`,
 * every write must go through Eloquent — a query builder `update()` would store
 * plaintext into a column that is read back through the decrypter, corrupting it
 * irreversibly (spec rule 15.5.1, 11.1.6).
 *
 * `phone_e164` stays encrypted, is nulled by the purge job and is never queried; lookups use `phone_hash`,
 * which is indexed. Patient matching is a separate concern and goes through
 * `users.phone_normalized` (decision 8).
 *
 * `holder_changed_at` is set while the clinic has moved the appointment to another patient; the limits
 * and strikes then key by `holder_phone_hash` (that patient's phone, null when they have none) instead
 * of `phone_hash`. Written by SyncBookingHolderAction only.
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
        'confirmed_directly',
        'phone_verified',
        'date',
        'start_time',
        'duration_min',
        'timezone_snapshot',
        'status',
        'phone_e164',
        'phone_hash',
        'holder_phone_hash',
        'holder_changed_at',
        'locale',
        'full_name',
        'booking_for',
        'booker_name',
        'utm',
        'src',
        'visitor_hash',
        'reject_reason',
        'manage_token_hash',
        'idempotency_key',
        'expires_at',
        'decided_by',
        'decided_at',
        'appointment_schedule_id',
        'purged_at',
        'ip_hash',
        'nudged_at',
        'patient_known_state',
        'patient_notice_token',
        'therapist_known_state',
        'therapist_notice_token',
        'patient_change_count',
        'proposed_date',
        'proposed_start_time',
        'proposed_at',
        'proposed_by',
        'proposal_sent_at',
        'proposal_dispatch_at',
        'proposal_version',
        'proposals_sent',
        'sent_proposed_date',
        'sent_proposed_start_time',
        'original_slot_lost',
    ];

    protected function casts(): array
    {
        return [
            'status' => BookingRequestStatus::class,
            'source' => BookingRequestSource::class,
            'patient_type' => BookingPatientType::class,
            'date' => 'date',
            'proposed_date' => 'date',
            'proposed_at' => 'datetime',
            'proposal_sent_at' => 'datetime',
            'proposal_dispatch_at' => 'datetime',
            'proposal_version' => 'integer',
            'proposals_sent' => 'integer',
            'sent_proposed_date' => 'date',
            'original_slot_lost' => 'boolean',
            'duration_min' => 'integer',
            'confirmed_directly' => 'boolean',
            'phone_verified' => 'boolean',
            'expires_at' => 'datetime',
            'decided_at' => 'datetime',
            'holder_changed_at' => 'datetime',
            'nudged_at' => 'datetime',
            'purged_at' => 'datetime',
            'whatsapp_blocked_at' => 'datetime',
            // Encrypted at rest (spec 15.4.4). Eloquent-only writes.
            'phone_e164' => 'encrypted',
            'booking_for' => BookingForWhom::class,
            'booker_name' => 'encrypted',
            'full_name' => 'encrypted',
            'utm' => 'array',
        ];
    }

    // ─── Relationships ───────────────────────────────────────────────────────

    /** @return BelongsTo<User, $this> */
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
     *
     * @return BelongsTo<TherapistLocation, $this>
     */
    public function therapistLocation(): BelongsTo
    {
        return $this->belongsTo(TherapistLocation::class, 'therapist_location_id')->withTrashed();
    }

    /**
     * withTrashed: edge case 35 — a patient soft-deleted between request and
     * accept must be visible so accept can be blocked with an explanation
     * instead of a blank row.
     *
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id')->withTrashed();
    }

    /**
     * The user who already owns this phone, if any. A hint for the accept modal
     * (spec 16.5), never an authorisation input.
     *
     * @return BelongsTo<User, $this>
     */
    public function phoneOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'phone_owner_user_id');
    }

    /** @return BelongsTo<AppointmentSchedule, $this> */
    public function appointmentSchedule(): BelongsTo
    {
        return $this->belongsTo(AppointmentSchedule::class, 'appointment_schedule_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    // ─── Scopes ──────────────────────────────────────────────────────────────

    /**
     * @param  Builder<self>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', BookingRequestStatus::Pending->value);
    }

    /**
     * Still waiting for someone: the therapist (pending) or the patient (time proposed).
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', BookingRequestStatus::openValues());
    }

    // ─── Derived state ───────────────────────────────────────────────────────

    /** The day this request holds: the proposed one while a proposal waits, else the one asked for. */
    public function heldDate(): string
    {
        return ($this->status === BookingRequestStatus::TimeProposed ? $this->proposed_date : $this->date)->toDateString();
    }

    /** The start time (H:i) this request holds. */
    public function heldTime(): string
    {
        return substr((string) ($this->status === BookingRequestStatus::TimeProposed ? $this->proposed_start_time : $this->start_time), 0, 5);
    }

    /** A new patient request booked for a child, a parent or someone else. */
    public function isForSomeoneElse(): bool
    {
        return $this->patient_type === BookingPatientType::New
            && $this->booking_for !== null
            && $this->booking_for !== BookingForWhom::Me;
    }

    /** The same on every read, unlike the encrypted id: matches the calendar's entry to its card. */
    public function cardKey(): string
    {
        return substr(hash('sha256', 'booking-card:'.$this->uuid), 0, 16);
    }

    public function isFinal(): bool
    {
        return $this->status->isFinal();
    }

    /**
     * Name and phone already stripped by the purge job (spec 15.4.6).
     */
    public function isPurged(): bool
    {
        return $this->purged_at !== null;
    }
}
