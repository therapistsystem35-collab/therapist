<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Models;

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Database\Factories\AppointmentScheduleFactory;
use Illuminate\Database\Eloquent\Builder;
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
        'source',
        'notes',
        'workout_session_id',
    ];

    // ─── Casts ────────────────────────────────────────────────────────────────

    protected function casts(): array
    {
        return [
            'status' => AppointmentStatus::class,
            'source' => AppointmentSource::class,
            'type' => AppointmentType::class,
            'location_type' => AppointmentLocationType::class,
            'date' => 'date',
            'duration' => 'integer',
            'reminder_sent_at' => 'datetime',
        ];
    }

    // ─── Status display ───────────────────────────────────────────────────────

    public function displayStatusValue(): string
    {
        return $this->status->value;
    }

    public function displayStatusLabel(): string
    {
        return $this->status->label();
    }

    // ─── Relationships ────────────────────────────────────────────────────────

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    /** @return BelongsTo<Injury, $this> */
    public function injury(): BelongsTo
    {
        return $this->belongsTo(Injury::class, 'injury_id');
    }

    /** @return BelongsTo<WorkoutSession, $this> */
    public function workoutSession(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class, 'workout_session_id');
    }

    /** @return BelongsTo<TherapistLocation, $this> */
    public function therapistLocation(): BelongsTo
    {
        return $this->belongsTo(TherapistLocation::class, 'therapist_location_id');
    }

    // ─── Scopes ───────────────────────────────────────────────────────────────

    /**
     * Scheduled visits that have not started yet, soonest first: what every "next appointment" means.
     *
     * @param  Builder<AppointmentSchedule>  $query
     * @return Builder<AppointmentSchedule>
     */
    public function scopeUpcoming(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $now ??= now();
        $date = $query->qualifyColumn('date');
        $time = $query->qualifyColumn('time');

        return $query
            ->where($query->qualifyColumn('status'), AppointmentStatus::Scheduled->value)
            ->where(static fn (Builder $from) => $from
                ->where($date, '>', $now->toDateString())
                ->orWhere(static fn (Builder $today) => $today
                    ->where($date, $now->toDateString())
                    ->where($time, '>=', $now->format('H:i:s'))))
            ->orderBy($date)
            ->orderBy($time);
    }

    // ─── Helper methods ───────────────────────────────────────────────────────

    /**
     * The instant this appointment ends: date + time in the therapist's
     * practice zone, plus duration. Delegates to AppointmentClock.
     * Used by: status resolution on create/update, revert guard, UI display.
     */
    public function endTime(): Carbon
    {
        return Carbon::instance(app(AppointmentClock::class)->endAt($this));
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
