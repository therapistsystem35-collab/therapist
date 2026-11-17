<?php

declare(strict_types=1);

namespace App\Http\Resources\Shared\Patients;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Injuries\Enums\CaseStatus;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Users\Enums\Gender;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The patient header of the admin patient detail, the physio profile and subjective info: full name
 * (middle name included), initials, age ("36 yrs") and gender. Physio pages pass the cases and the next
 * visit for the case count and the next appointment: subjective info passes
 * {@see AppointmentRepository::nextForPatient()}, the profile
 * {@see AppointmentRepository::nextNonCancelledForPatient()} (and overrides `age`).
 * Spread its `resolve()` into the page payload.
 *
 * @mixin User
 */
final class PatientHeaderResource extends JsonResource
{
    /**
     * @param  Collection<int, Injury>|null  $cases
     */
    public function __construct(
        ?User $user,
        private readonly ?Collection $cases = null,
        private readonly ?AppointmentSchedule $next = null,
    ) {
        parent::__construct($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User|null $user */
        $user = $this->resource;
        $next = $this->next;

        return [
            'name' => $user?->fullName() ?? '',
            'initials' => $user?->initials() ?? '',
            'age' => $user?->date_of_birth !== null ? $user->date_of_birth->age.' yrs' : null,
            'gender' => Gender::tryFromLoose($user?->gender)?->label(),
            $this->mergeWhen($this->cases !== null, fn (): array => [
                'active_cases' => $this->cases->where('status', CaseStatus::Active->value)->count(),
                'total_cases' => $this->cases->count(),
                'next_appointment' => $next === null ? null : [
                    'date' => $next->date?->toDateString(),
                    'time' => $next->time ? TherapistTimezone::formatTime($next) : null,
                ],
            ]),
        ];
    }
}
