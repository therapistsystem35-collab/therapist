<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\DTO;

use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/** What the patient home shows (PatientPortalService::home()). Maps are keyed by patient id. */
final readonly class PatientHomeData
{
    /**
     * @param  EloquentCollection<int, Patient>  $visible  own and guardian-linked rows, with user and therapist profile
     * @param  list<int>  $activeIds  rows with an open case
     * @param  array<int, WorkoutSession|null>  $latestExercises
     * @param  array<int, int>  $caseCounts
     * @param  array<int, string|null>  $countdowns  pending rows only
     * @param  Collection<int, array{notice: Notification, patient: Patient}>  $notices
     */
    public function __construct(
        public EloquentCollection $visible,
        public array $activeIds,
        public array $caseCounts,
        public array $countdowns,
        public Collection $notices,
        public int $files,
        public array $latestExercises = [],
    ) {}
}
