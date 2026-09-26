<?php

declare(strict_types=1);

use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Policies\CaseAgentBriefLimitPolicy;
use App\Core\AgenticAi\Policies\CaseAgentBriefPolicy;
use App\Core\AgenticAi\Policies\CaseAgentBriefRequestPolicy;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function caseAgentBriefPhysio(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

it('allows the owning physio to view update and delete a brief', function (): void {
    $owner = caseAgentBriefPhysio();
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create();
    $brief = CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $owner->id,
        'status' => CaseAgentBriefStatus::Ready,
        'brief_sections' => ['en' => [], 'ar' => []],
    ]);
    $policy = app(CaseAgentBriefPolicy::class);

    expect($policy->create($owner))->toBeTrue()
        ->and($policy->view($owner, $brief))->toBeTrue()
        ->and($policy->update($owner, $brief))->toBeTrue()
        ->and($policy->delete($owner, $brief))->toBeTrue();
});

it('denies a physio who is named on the brief but does not own the injury', function (): void {
    $owner = caseAgentBriefPhysio();
    $intruder = caseAgentBriefPhysio();
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create();
    $brief = CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $intruder->id,
        'status' => CaseAgentBriefStatus::Ready,
        'brief_sections' => ['en' => [], 'ar' => []],
    ]);
    $policy = app(CaseAgentBriefPolicy::class);

    expect($policy->view($intruder, $brief))->toBeFalse()
        ->and($policy->update($intruder, $brief))->toBeFalse()
        ->and($policy->delete($intruder, $brief))->toBeFalse()
        ->and($policy->view($owner, $brief))->toBeFalse();
});

it('denies the author after the injury moves to another therapist', function (): void {
    $author = caseAgentBriefPhysio();
    $newOwner = caseAgentBriefPhysio();
    $patient = makePatient((int) $author->id);
    $case = Injury::factory()->forPatient($patient)->create();
    $brief = CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $author->id,
        'status' => CaseAgentBriefStatus::Ready,
        'brief_sections' => ['en' => [], 'ar' => []],
    ]);

    $case->update(['therapist_id' => $newOwner->id]);

    $policy = app(CaseAgentBriefPolicy::class);

    expect($policy->view($author, $brief->fresh()))->toBeFalse()
        ->and($policy->view($newOwner, $brief->fresh()))->toBeFalse();
});

it('allows admins to manage brief limits and denies therapists', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = caseAgentBriefPhysio();
    $limit = grantCaseAgentBriefAccess((int) $therapist->id);
    $policy = app(CaseAgentBriefLimitPolicy::class);

    expect($policy->viewAny($admin))->toBeTrue()
        ->and($policy->create($admin))->toBeTrue()
        ->and($policy->update($admin, $limit))->toBeTrue()
        ->and($policy->viewAny($therapist))->toBeFalse()
        ->and($policy->create($therapist))->toBeFalse()
        ->and($policy->update($therapist, $limit))->toBeFalse();
});

it('allows admins to view AI usage and denies therapists', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = caseAgentBriefPhysio();
    $policy = app(CaseAgentBriefRequestPolicy::class);

    expect($policy->viewAny($admin))->toBeTrue()
        ->and($policy->viewAny($therapist))->toBeFalse();
});
