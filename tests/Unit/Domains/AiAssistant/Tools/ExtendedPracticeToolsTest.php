<?php

declare(strict_types=1);

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Tools\Exercises\ExerciseCountTool;
use App\Domains\AiAssistant\Tools\Exercises\SearchExercisesTool;
use App\Domains\AiAssistant\Tools\Finance\GetIncomeSummaryTool;
use App\Domains\AiAssistant\Tools\Statistics\CaseCountTool;
use App\Domains\AiAssistant\Tools\Subscriptions\GetSubscriptionTool;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Finance\Interface\Services\ITransactionService;
use App\Domains\Patients\Interface\Services\IPhysioPatientListService;
use App\Domains\Subscriptions\Interface\Services\ITherapistSubscriptionAccountService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

function aiAssistantTherapistContext(): array
{
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $user->refresh();
    test()->actingAs($user);

    return [
        'user' => $user,
        'ctx' => new ToolExecutionContext(therapistId: (int) $user->id),
    ];
}

it('exerciseCount returns library stats for the therapist', function (): void {
    ['user' => $user, 'ctx' => $ctx] = aiAssistantTherapistContext();

    $repo = Mockery::mock(IExerciseRepository::class);
    $repo->shouldReceive('physioLibraryStats')
        ->once()
        ->with((int) $user->id)
        ->andReturn([
            'total' => 42,
            'defaultLibrary' => 30,
            'myCustom' => 12,
            'myActive' => 10,
            'myInactive' => 2,
        ]);

    $result = (new ExerciseCountTool($repo))->execute([], $ctx);

    expect($result)->toBe([
        'total' => 42,
        'default_library' => 30,
        'my_custom' => 12,
        'my_active' => 10,
        'my_inactive' => 2,
    ]);
});

it('searchExercises browses the library when query is omitted', function (): void {
    ['user' => $user, 'ctx' => $ctx] = aiAssistantTherapistContext();

    $exercise = new \App\Domains\Exercises\Models\Exercise([
        'name' => 'Squat',
        'body_area' => 'knee',
        'difficulety_klevel' => 'easy',
        'is_default' => true,
    ]);
    $exercise->id = 9;

    $repo = Mockery::mock(IExerciseRepository::class);
    $repo->shouldReceive('paginateForPhysioTherapist')
        ->once()
        ->andReturn(new LengthAwarePaginator([$exercise], 1, 10));

    $result = (new SearchExercisesTool($repo))->execute([], $ctx);

    expect($result['returned'])->toBe(1)
        ->and($result['total'])->toBe(1)
        ->and($result['exercises'][0]['name'])->toBe('Squat');
});

it('getSubscription returns the therapist plan summary', function (): void {
    ['user' => $user, 'ctx' => $ctx] = aiAssistantTherapistContext();

    $account = Mockery::mock(ITherapistSubscriptionAccountService::class);
    $account->shouldReceive('buildAccountContext')
        ->once()
        ->with(Mockery::on(fn ($u): bool => $u instanceof User && (int) $u->id === (int) $user->id))
        ->andReturn([
            'has_active_subscription' => true,
            'current_plan_name' => 'Pro',
            'subscription_ends_at_label' => 'Sep 1, 2026',
            'days_remaining' => 30,
            'is_cancelled_grace_period' => false,
            'current_plan' => [
                'plan_name' => 'Pro',
                'status_label' => 'Active',
                'duration_label' => '1 month',
                'total_price_label' => '$49',
                'max_patients' => 100,
                'max_storage_label' => '5 GB',
            ],
        ]);

    $result = (new GetSubscriptionTool($account))->execute([], $ctx);

    expect($result['plan_name'])->toBe('Pro')
        ->and($result['status'])->toBe('Active')
        ->and($result['has_active_subscription'])->toBeTrue();
});

it('getIncomeSummary returns revenue totals', function (): void {
    ['user' => $user, 'ctx' => $ctx] = aiAssistantTherapistContext();

    $finance = Mockery::mock(ITransactionService::class);
    $finance->shouldReceive('getCachedStatCardTotals')
        ->once()
        ->andReturn([
            'totalRevenue' => 1000.0,
            'totalExpenses' => 200.0,
            'netProfit' => 800.0,
            'marginPercent' => 80.0,
        ]);

    $result = (new GetIncomeSummaryTool($finance))->execute([
        'start_date' => '2026-08-01',
        'end_date' => '2026-08-31',
    ], $ctx);

    expect($result['total_revenue'])->toBe(1000.0)
        ->and($result['net_profit'])->toBe(800.0)
        ->and($result['start_date'])->toBe('2026-08-01');
});

it('caseCount returns open and closed counts', function (): void {
    ['user' => $user, 'ctx' => $ctx] = aiAssistantTherapistContext();

    $list = Mockery::mock(IPhysioPatientListService::class);
    $list->shouldReceive('countOpenCasesForTherapist')->once()->with((int) $user->id)->andReturn(5);
    $list->shouldReceive('countClosedCasesForTherapist')->once()->with((int) $user->id)->andReturn(2);

    $result = (new CaseCountTool($list))->execute(['status' => 'all'], $ctx);

    expect($result)->toBe([
        'open_count' => 5,
        'closed_count' => 2,
        'status' => 'all',
    ]);
});
