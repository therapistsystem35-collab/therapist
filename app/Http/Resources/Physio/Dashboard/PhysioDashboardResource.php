<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Dashboard;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The physio home: greeting, today's counts, today's schedule with the next visit, pending
 * follow-ups and recent patients. Patient and case ids are EncryptedIds.
 */
final class PhysioDashboardResource extends JsonResource
{
    private const ROWS = 5;

    /**
     * @param  array{today: int, remaining_week: int, open_cases: int}  $stats
     * @param  Collection<int, AppointmentSchedule>  $schedule  today's appointments, by time
     * @param  Collection<int, object>  $followUps  AnalyticsService pending follow-ups
     * @param  Collection<int, Patient>  $recent
     */
    public function __construct(
        private readonly ?User $therapist,
        private readonly array $stats,
        private readonly Collection $schedule,
        private readonly Collection $followUps,
        private readonly Collection $recent,
    ) {
        parent::__construct($schedule);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $now = Carbon::now()->format('H:i:s');
        $next = $this->schedule->first(
            static fn (AppointmentSchedule $appointment): bool => $appointment->status === AppointmentStatus::Scheduled
                && (string) $appointment->time >= $now,
        );

        return [
            'greeting' => $this->greeting(),
            'stats' => $this->stats,
            'schedule' => [
                'has_more' => $this->schedule->count() > self::ROWS,
                'next' => $next instanceof AppointmentSchedule ? [
                    'time' => TherapistTimezone::formatClock24($next),
                    'name' => $this->displayName($next),
                ] : null,
                'done_for_today' => $next === null && $this->schedule->isNotEmpty(),
                'rows' => $this->schedule->take(self::ROWS)->map(fn (AppointmentSchedule $appointment): array => [
                    'id' => EncryptedId::encode((int) $appointment->id),
                    'time' => TherapistTimezone::formatClock24($appointment),
                    'name' => $this->scheduleName($appointment),
                    'type_label' => $appointment->type->label(),
                    'status' => $appointment->displayStatusValue(),
                    'status_label' => $appointment->displayStatusLabel(),
                ])->values()->all(),
            ],
            'follow_ups' => $this->followUps->take(self::ROWS)->map(static fn ($followUp): array => [
                'patient_id' => EncryptedId::encode((int) $followUp->patientId),
                'case_id' => EncryptedId::encode((int) $followUp->caseId),
                'patient_name' => $followUp->patientName,
                'initials' => $followUp->patientInitials,
                'case_title' => $followUp->caseTitle !== '' ? $followUp->caseTitle : 'Untitled case',
                'last_session_date' => $followUp->lastSessionDate?->format(DisplayDate::FORMAT),
                'days_since_last_session' => $followUp->daysSinceLastSession,
            ])->values()->all(),
            'recent_patients' => [
                'has_more' => $this->recent->isNotEmpty(),
                'rows' => $this->recent->map(static fn (Patient $patient): array => [
                    'id' => EncryptedId::encode((int) $patient->id),
                    'name' => $patient->fullName(),
                    'initials' => $patient->user?->initials() ?? '',
                ])->values()->all(),
            ],
        ];
    }

    private function greeting(): string
    {
        $lastName = trim((string) ($this->therapist?->last_name ?? ''));

        if ($lastName !== '') {
            return "Welcome back, Dr. {$lastName}";
        }

        $fullName = trim($this->therapist?->fullName() ?? '');

        return $fullName !== '' ? "Welcome back, {$fullName}" : 'Welcome back';
    }

    private function displayName(AppointmentSchedule $appointment): string
    {
        $name = $appointment->patient?->fullName() ?? '';

        return $name !== '' ? $name : ($appointment->guest_patient_name ?? 'Guest patient');
    }

    private function scheduleName(AppointmentSchedule $appointment): string
    {
        $name = $appointment->patient?->fullName() ?? '';

        return $name !== '' ? $name : '—';
    }
}
