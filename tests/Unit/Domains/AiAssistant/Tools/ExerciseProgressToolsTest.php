<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Actions\GetCaseProgressSummaryAction;
use App\Domains\AiAssistant\Actions\GetSessionSummaryForTherapistAction;
use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Support\ResolveOwnedCase;
use App\Domains\AiAssistant\Tools\Exercises\GetAssignedExercisesTool;
use App\Domains\AiAssistant\Tools\Exercises\GetExerciseTool;
use App\Domains\AiAssistant\Tools\Exercises\SearchExercisesTool;
use App\Domains\AiAssistant\Tools\Reports\GetProgressSummaryTool;
use App\Domains\AiAssistant\Tools\Sessions\GetSessionSummaryTool;
use App\Domains\AiAssistant\Tools\Statistics\CommonBodyAreasTool;
use App\Domains\Analytics\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Interface\Services\IAnalyticsService;
use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Policies\ExercisePolicy;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Interface\Services\ISessionExerciseService;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

function exerciseProgressPhysio(): User
{
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $user->refresh();

    return $user;
}

it('searches exercises in the physio library', function (): void {
    $user = exerciseProgressPhysio();
    $this->actingAs($user);

    $exercise = new Exercise([
        'name' => 'Straight leg raise',
        'body_area' => 'knee',
        'difficulety_klevel' => 'easy',
        'is_default' => true,
    ]);
    $exercise->id = 12;

    $repo = Mockery::mock(IExerciseRepository::class);
    $repo->shouldReceive('paginateForPhysioTherapist')
        ->once()
        ->withArgs(function (int $therapistId, ExerciseLibraryQueryData $query) use ($user): bool {
            return $therapistId === (int) $user->id
                && $query->search === 'knee'
                && $query->bodyArea === 'knee'
                && $query->perPage === 10;
        })
        ->andReturn(new LengthAwarePaginator([$exercise], 1, 10));

    $tool = new SearchExercisesTool($repo);
    $result = $tool->execute(
        ['query' => 'knee', 'body_area' => 'knee'],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe([
        'exercises' => [
            [
                'id' => 12,
                'name' => 'Straight leg raise',
                'body_area' => 'knee',
                'difficulty' => 'easy',
                'is_default' => true,
            ],
        ],
        'total' => 1,
        'returned' => 1,
    ]);
});

it('returns not_found_or_forbidden for getExercise when policy denies', function (): void {
    $user = exerciseProgressPhysio();
    $this->actingAs($user);

    $exercise = new Exercise([
        'name' => 'Private custom',
        'is_default' => false,
        'user_id' => $user->id + 99,
        'is_active' => true,
    ]);
    $exercise->id = 99;

    $repo = Mockery::mock(IExerciseRepository::class);
    $repo->shouldReceive('findById')->once()->with(99)->andReturn($exercise);

    $tool = new GetExerciseTool($repo, new ExercisePolicy);
    $result = $tool->execute(
        ['exercise_id' => 99],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe(['error' => 'not_found_or_forbidden']);
});

it('lists assigned exercises for an owned session', function (): void {
    $user = exerciseProgressPhysio();
    $this->actingAs($user);

    $case = Injury::factory()->create([
        'therapist_id' => $user->id,
        'status' => 'active',
    ]);

    $session = new WorkoutSession(['injury_id' => $case->id]);
    $session->id = 55;

    $exercise = new Exercise(['name' => 'Straight leg raise']);
    $exercise->id = 12;

    $row = new SessionExercise([
        'session_id' => 55,
        'exercise_id' => 12,
        'sets' => 3,
        'reps' => 10,
    ]);
    $row->setRelation('exercise', $exercise);

    $sessionService = Mockery::mock(ISessionService::class);
    $sessionService->shouldReceive('findById')->once()->with(55)->andReturn($session);

    $exerciseService = Mockery::mock(ISessionExerciseService::class);
    $exerciseService->shouldReceive('listForSession')
        ->once()
        ->with(55)
        ->andReturn(new Collection([$row]));

    $tool = new GetAssignedExercisesTool(
        new ResolveOwnedCase,
        $sessionService,
        $exerciseService,
    );

    $result = $tool->execute(
        ['session_id' => 55],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe([
        'exercises' => [
            [
                'session_id' => 55,
                'exercise_id' => 12,
                'name' => 'Straight leg raise',
                'sets' => 3,
                'reps' => 10,
            ],
        ],
    ]);
});

it('returns session summary for an owned session', function (): void {
    $user = exerciseProgressPhysio();
    $this->actingAs($user);

    $case = Injury::factory()->create([
        'therapist_id' => $user->id,
        'status' => 'active',
    ]);

    $session = new WorkoutSession([
        'injury_id' => $case->id,
        'pain_level_before' => 6,
        'pain_level_after' => 4,
        'progression_evaluation' => 'Improved ROM',
        'notes' => 'Tolerated well',
        'session_date' => Carbon::parse('2026-07-28'),
    ]);
    $session->id = 55;

    $sessionService = Mockery::mock(ISessionService::class);
    $sessionService->shouldReceive('findById')->once()->with(55)->andReturn($session);

    $exerciseService = Mockery::mock(ISessionExerciseService::class);
    $exerciseService->shouldReceive('listForSession')
        ->once()
        ->with(55)
        ->andReturn(new Collection(array_fill(0, 4, new stdClass)));

    $tool = new GetSessionSummaryTool(
        new GetSessionSummaryForTherapistAction(
            $sessionService,
            $exerciseService,
            new ResolveOwnedCase,
        ),
    );

    $result = $tool->execute(
        ['session_id' => 55],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toMatchArray([
        'session_id' => 55,
        'case_id' => (int) $case->id,
        'date' => '2026-07-28',
        'exercises_count' => 4,
    ]);
});

it('returns not_found_or_forbidden for getSessionSummary when case is foreign', function (): void {
    $user = exerciseProgressPhysio();
    $this->actingAs($user);

    $otherTherapist = User::factory()->therapist()->create();
    $case = Injury::factory()->create([
        'therapist_id' => $otherTherapist->id,
        'status' => 'active',
    ]);

    $session = new WorkoutSession(['injury_id' => $case->id]);
    $session->id = 55;

    $sessionService = Mockery::mock(ISessionService::class);
    $sessionService->shouldReceive('findById')->once()->andReturn($session);

    $exerciseService = Mockery::mock(ISessionExerciseService::class);
    $exerciseService->shouldNotReceive('listForSession');

    $tool = new GetSessionSummaryTool(
        new GetSessionSummaryForTherapistAction(
            $sessionService,
            $exerciseService,
            new ResolveOwnedCase,
        ),
    );

    $result = $tool->execute(
        ['session_id' => 55],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe(['error' => 'not_found_or_forbidden']);
});

it('returns progress summary for an owned case', function (): void {
    $user = exerciseProgressPhysio();
    $this->actingAs($user);

    $case = Injury::factory()->create([
        'therapist_id' => $user->id,
        'title' => 'Left knee ACL',
        'status' => 'active',
        'discharge_summary' => null,
    ]);

    $latest = new WorkoutSession([
        'pain_level_before' => 4,
        'pain_level_after' => 3,
        'session_date' => Carbon::parse('2026-07-28'),
    ]);
    $latest->id = 2;

    $first = new WorkoutSession([
        'pain_level_before' => 7,
        'pain_level_after' => 6,
        'session_date' => Carbon::parse('2026-06-01'),
    ]);
    $first->id = 1;

    $sessionService = Mockery::mock(ISessionService::class);
    $sessionService->shouldReceive('listForCase')
        ->once()
        ->with((int) $case->id)
        ->andReturn(new Collection([$latest, $first]));

    $tool = new GetProgressSummaryTool(
        new GetCaseProgressSummaryAction(new ResolveOwnedCase, $sessionService),
    );

    $result = $tool->execute(
        ['case_id' => (int) $case->id],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toMatchArray([
        'case_id' => (int) $case->id,
        'title' => 'Left knee ACL',
        'status' => 'active',
        'sessions_count' => 2,
        'pain_trend' => [
            'first_before' => 7,
            'latest_before' => 4,
            'latest_after' => 3,
        ],
    ]);
});

it('returns common body areas for the therapist period', function (): void {
    $user = exerciseProgressPhysio();
    $this->actingAs($user);

    $analytics = Mockery::mock(IAnalyticsService::class);
    $analytics->shouldReceive('getBodyAreas')
        ->once()
        ->withArgs(function (AnalyticsFilterData $filter) use ($user): bool {
            return $filter->therapistId === (int) $user->id
                && $filter->from->toDateString() === '2026-08-01'
                && $filter->to->toDateString() === '2026-08-02';
        })
        ->andReturn([
            'has_data' => true,
            'labels' => ['knee', 'shoulder'],
            'counts' => [14, 9],
        ]);

    $tool = new CommonBodyAreasTool($analytics);
    $result = $tool->execute(
        [
            'start_date' => '2026-08-01',
            'end_date' => '2026-08-02',
            'limit' => 10,
        ],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe([
        'body_areas' => [
            ['body_area' => 'knee', 'count' => 14],
            ['body_area' => 'shoulder', 'count' => 9],
        ],
        'start_date' => '2026-08-01',
        'end_date' => '2026-08-02',
    ]);
});

it('returns not_found_or_forbidden for commonBodyAreas when caller is not the therapist', function (): void {
    $user = exerciseProgressPhysio();
    $this->actingAs($user);

    $analytics = Mockery::mock(IAnalyticsService::class);
    $analytics->shouldNotReceive('getBodyAreas');

    $tool = new CommonBodyAreasTool($analytics);
    $result = $tool->execute(
        [],
        new ToolExecutionContext(therapistId: (int) $user->id + 99),
    );

    expect($result)->toBe(['error' => 'not_found_or_forbidden']);
});
