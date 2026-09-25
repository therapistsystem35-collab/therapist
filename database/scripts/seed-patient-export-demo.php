<?php

declare(strict_types=1);

/**
 * Seed demo sessions + case export data for Sarah Demo (patient1@example.com).
 *
 * Run:
 *   docker compose exec app php artisan tinker database/scripts/seed-patient-export-demo.php
 *
 * Idempotent — skips cases that already have sessions.
 */

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

$therapist = User::query()->where('email', 'physio@example.com')->first();
$patientUser = User::query()->where('email', 'patient1@example.com')->first();

if ($therapist === null || $patientUser === null) {
    echo "Demo therapist or patient not found. Run DatabaseSeeder first.\n";

    return;
}

$therapistId = (int) $therapist->id;

$exerciseIds = Exercise::query()
    ->where(function ($query) use ($therapistId): void {
        $query->where('is_default', true)
            ->orWhere('user_id', $therapistId);
    })
    ->where('is_active', true)
    ->limit(5)
    ->pluck('id')
    ->map(static fn ($id): int => (int) $id)
    ->all();

if ($exerciseIds === []) {
    $exerciseIds = collect([
        [
            'name' => 'Cat-Cow Stretch',
            'desc' => 'Spinal mobility warm-up for lumbar and thoracic regions.',
            'instructions' => "Start on hands and knees.\nAlternate arching and rounding the spine for 10 reps.",
            'target_munscle' => 'erector_spinae',
            'body_area' => 'lower_back',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => null,
        ],
        [
            'name' => 'Bird Dog',
            'desc' => 'Core stability exercise for lumbar control.',
            'instructions' => "From quadruped, extend opposite arm and leg.\nHold 5 seconds, repeat 8 times each side.",
            'target_munscle' => 'transverse_abdominis',
            'body_area' => 'core',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => null,
        ],
        [
            'name' => 'Pendulum Swing',
            'desc' => 'Gentle shoulder mobility drill.',
            'instructions' => "Lean forward, let arm hang and swing in small circles.\n30 seconds each direction.",
            'target_munscle' => 'deltoid',
            'body_area' => 'shoulder',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => null,
        ],
    ])->map(static function (array $data) use ($therapistId): int {
        return (int) Exercise::query()->create(array_merge($data, [
            'user_id' => $therapistId,
            'is_active' => true,
            'is_default' => false,
        ]))->id;
    })->all();

    echo 'Created '.count($exerciseIds)." demo exercises.\n";
}

/**
 * @param  list<array{date: string, before: int, after: int, notes: string}>  $rows
 */
$seedSessions = static function (Injury $injury, int $therapistUserId, array $rows, array $exerciseIds): array {
    if (WorkoutSession::query()->where('injury_id', $injury->id)->exists()) {
        echo "Case \"{$injury->title}\" already has sessions — skipping.\n";

        return WorkoutSession::query()
            ->where('injury_id', $injury->id)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    $sessionIds = [];

    foreach ($rows as $index => $row) {
        $session = WorkoutSession::query()->create([
            'injury_id' => $injury->id,
            'therapist_id' => $therapistUserId,
            'session_date' => $row['date'],
            'pain_level_before' => $row['before'],
            'pain_level_after' => $row['after'],
            'progression_evaluation' => 'Steady improvement noted during assessment.',
            'duration_minutes' => 45,
            'notes' => $row['notes'],
        ]);

        $sessionIds[] = (int) $session->id;

        foreach (array_slice($exerciseIds, 0, 2) as $exerciseId) {
            SessionExercise::query()->create([
                'session_id' => $session->id,
                'exercise_id' => $exerciseId,
                'sets' => 3,
                'reps' => 12,
                'duration_seconds' => null,
                'eequipment' => null,
                'notes' => 'Completed with good form.',
            ]);
        }
    }

    echo "Seeded ".count($sessionIds)." sessions for \"{$injury->title}\".\n";

    return $sessionIds;
};

$activeCase = Injury::query()
    ->where('user_id', $patientUser->id)
    ->where('status', 'active')
    ->first();

$closedCase = Injury::query()
    ->where('user_id', $patientUser->id)
    ->where('status', 'closed')
    ->first();

if ($activeCase !== null) {
    $seedSessions($activeCase, $therapistId, [
        ['date' => now()->subWeeks(5)->toDateString(), 'before' => 7, 'after' => 6, 'notes' => 'Session 1 — initial assessment and core activation.'],
        ['date' => now()->subWeeks(4)->toDateString(), 'before' => 6, 'after' => 5, 'notes' => 'Session 2 — lumbar mobility and glute activation.'],
        ['date' => now()->subWeeks(2)->toDateString(), 'before' => 5, 'after' => 4, 'notes' => 'Session 3 — progressed to bird dog and bridges.'],
        ['date' => now()->subDays(5)->toDateString(), 'before' => 4, 'after' => 3, 'notes' => 'Session 4 — functional movement review.'],
    ], $exerciseIds);
}

if ($closedCase !== null) {
    $seedSessions($closedCase, $therapistId, [
        ['date' => now()->subMonths(3)->toDateString(), 'before' => 6, 'after' => 5, 'notes' => 'Session 1 — shoulder ROM baseline.'],
        ['date' => now()->subMonths(2)->subWeeks(2)->toDateString(), 'before' => 5, 'after' => 3, 'notes' => 'Session 2 — rotator cuff strengthening.'],
        ['date' => now()->subWeeks(3)->toDateString(), 'before' => 3, 'after' => 2, 'notes' => 'Session 3 — discharge assessment, full ROM restored.'],
    ], array_slice($exerciseIds, -1) ?: $exerciseIds);

    if ($closedCase->report_generated_at === null) {
        $closedCase->forceFill([
            'report_generated_at' => now()->subWeeks(2),
        ])->save();

        echo "Set report_generated_at on \"{$closedCase->title}\".\n";
    }
}

$sessionCount = WorkoutSession::query()
    ->whereIn('injury_id', Injury::query()->where('user_id', $patientUser->id)->pluck('id'))
    ->count();

echo "\nDone. Sarah Demo now has {$sessionCount} sessions across both cases.\n";
echo "Test exports at /patient-dashboard (login: patient1@example.com / password)\n";
echo "  • Active case sessions → case detail → session download\n";
echo "  • Closed case report   → Right Shoulder Recovery → Download\n";
