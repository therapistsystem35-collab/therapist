<?php

declare(strict_types=1);

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Tools\Statistics\PatientCountTool;
use App\Domains\Patients\Interface\Services\IPhysioPatientListService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('counts active patients for the authenticated therapist', function (): void {
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $user->refresh();
    $this->actingAs($user);

    $list = Mockery::mock(IPhysioPatientListService::class);
    $list->shouldReceive('countOpenCasesForTherapist')
        ->once()
        ->with((int) $user->id)
        ->andReturn(7);

    $tool = new PatientCountTool($list);
    $result = $tool->execute(
        ['status' => 'active'],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe(['count' => 7, 'status' => 'active']);
});

it('returns not_found_or_forbidden when caller is not the therapist', function (): void {
    $user = User::factory()->therapist()->create(['is_active' => true]);
    $this->actingAs($user);

    $list = Mockery::mock(IPhysioPatientListService::class);
    $list->shouldNotReceive('countCaseloadForTherapist');

    $tool = new PatientCountTool($list);
    $result = $tool->execute(
        [],
        new ToolExecutionContext(therapistId: (int) $user->id + 99),
    );

    expect($result)->toBe(['error' => 'not_found_or_forbidden']);
});
