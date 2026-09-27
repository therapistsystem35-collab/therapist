<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Models;

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Database\Factories\AppointmentScheduleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentSchedule extends Model
{
    /** @use HasFactory<AppointmentScheduleFactory> */
    use HasFactory;

    protected static function newFactory(): AppointmentScheduleFactory
    {
        return AppointmentScheduleFactory::new();
    }

    protected $table = 'appointment_schedules';

    protected $fillable = [
        'therapist_id',
        'patient_id',
        'guest_patient_name',
        'injury_id',
        'date',
        'time',
        'timezone',
        'duration',
        'type',
        'location_type',
        'therapist_location_id',
        'status',
        'status_source',
        'notes',
        'workout_session_id',
    ];

    // ─── Casts ────────────────────────────────────────────────────────────────

    protected function casts(): array
    {
        return [
            'status' => AppointmentStatus::class,
            'status_source' => AppointmentStatusSource::class,
            'type' => AppointmentType::class,
            'location_type' => AppointmentLocationType::class,
            'date' => 'date',
            'duration' => 'integer',
            'reminder_sent_at' => 'datetime',
        ];
    }

    // ─── Status display ───────────────────────────────────────────────────────

    /**
     * Completed by the system (auto-close at end time or past-date
     * re-derivation), not confirmed by the therapist.
     */
    public function isUnconfirmed(): bool
    {
        return $this->status === AppointmentStatus::Completed
            && $this->status_source === AppointmentStatusSource::System;
    }

    /**
     * Status key for therapist-facing styling. Logic must keep using
     * {@see $status}; this only differs for unconfirmed appointments.
     */
    public function displayStatusValue(): string
    {
        return $this->isUnconfirmed() ? 'unconfirmed' : $this->status->value;
    }

    public function displayStatusLabel(): string
    {
        return $this->isUnconfirmed() ? 'Unconfirmed' : $this->status->label();
    }

    // ─── Relationships ────────────────────────────────────────────────────────

    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function injury(): BelongsTo
    {
        return $this->belongsTo(Injury::class, 'injury_id');
    }

    public function workoutSession(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class, 'workout_session_id');
    }

    public function therapistLocation(): BelongsTo
    {
        return $this->belongsTo(TherapistLocation::class, 'therapist_location_id');
    }

    // ─── Helper methods ───────────────────────────────────────────────────────

    /**
     * The instant this appointment ends: date + time in the therapist's
     * practice zone, plus duration. Delegates to IAppointmentClock.
     * Used by: status resolution on create/update, revert guard, UI display.
     */
    public function endTime(): Carbon
    {
        return Carbon::instance(app(IAppointmentClock::class)->endAt($this));
    }

    /**
     * Returns true if the appointment end instant has already passed.
     */
    public function isPast(): bool
    {
        return $this->endTime()->isPast();
    }

    /**
     * Returns true if no further status transitions are possible.
     * Delegates to the enum — single source of truth.
     */
    public function isTerminal(): bool
    {
        return $this->status->isTerminal();
    }
}
