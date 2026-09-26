<?php

declare(strict_types=1);

use App\Core\AgenticAi\Actions\CreateCaseAgentBriefLimitAction;
use App\Core\AgenticAi\Actions\ToggleCaseAgentBriefLimitStatusAction;
use App\Core\AgenticAi\Actions\UpdateCaseAgentBriefLimitAction;
use App\Core\AgenticAi\DTO\CreateCaseAgentBriefLimitData;
use App\Core\AgenticAi\DTO\UpdateCaseAgentBriefLimitData;
use App\Core\AgenticAi\Enums\CaseAgentBriefLimitStatus;
use App\Core\AgenticAi\Events\CaseAgentBriefLimitCreated;
use App\Core\AgenticAi\Events\CaseAgentBriefLimitUpdated;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefLimitBelowUsageException;
use App\Core\AgenticAi\Models\CaseAgentBriefUsage;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Event;

it('creates an active brief limit for a physical therapist', function (): void {
    Event::fake([CaseAgentBriefLimitCreated::class]);

    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $limit = app(CreateCaseAgentBriefLimitAction::class)->execute(new CreateCaseAgentBriefLimitData(
        therapistUserId: (int) $therapist->id,
        requestLimit: 40,
        actorId: (int) $admin->id,
    ));

    expect($limit->therapist_id)->toBe((int) $therapist->id)
        ->and($limit->request_limit)->toBe(40)
        ->and($limit->status)->toBe(CaseAgentBriefLimitStatus::Active);

    Event::assertDispatched(CaseAgentBriefLimitCreated::class, function (CaseAgentBriefLimitCreated $event) use ($limit, $admin): bool {
        return $event->limitId === (int) $limit->id
            && $event->requestLimit === 40
            && $event->actorId === (int) $admin->id;
    });
});

it('rejects a second limit for the same therapist', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    grantCaseAgentBriefAccess((int) $therapist->id, 20);

    expect(fn () => app(CreateCaseAgentBriefLimitAction::class)->execute(new CreateCaseAgentBriefLimitData(
        therapistUserId: (int) $therapist->id,
        requestLimit: 40,
        actorId: (int) $admin->id,
    )))->toThrow(InvalidArgumentException::class);
});

it('cannot lower a limit below used requests', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $limit = grantCaseAgentBriefAccess((int) $therapist->id, 10);

    CaseAgentBriefUsage::query()->create([
        'therapist_id' => $therapist->id,
        'used_count' => 6,
    ]);

    expect(fn () => app(UpdateCaseAgentBriefLimitAction::class)->execute(new UpdateCaseAgentBriefLimitData(
        limitId: (int) $limit->id,
        requestLimit: 5,
        actorId: (int) $admin->id,
    )))->toThrow(CaseAgentBriefLimitBelowUsageException::class);
});

it('increases a limit and toggles status', function (): void {
    Event::fake([CaseAgentBriefLimitUpdated::class]);

    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $limit = grantCaseAgentBriefAccess((int) $therapist->id, 10);

    $updated = app(UpdateCaseAgentBriefLimitAction::class)->execute(new UpdateCaseAgentBriefLimitData(
        limitId: (int) $limit->id,
        requestLimit: 25,
        actorId: (int) $admin->id,
    ));

    expect($updated->request_limit)->toBe(25);

    $toggled = app(ToggleCaseAgentBriefLimitStatusAction::class)->execute((int) $limit->id, (int) $admin->id);

    expect($toggled->status)->toBe(CaseAgentBriefLimitStatus::Inactive);
    Event::assertDispatched(CaseAgentBriefLimitUpdated::class);
});
