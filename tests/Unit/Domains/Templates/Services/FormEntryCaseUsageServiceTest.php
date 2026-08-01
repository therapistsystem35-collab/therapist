<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Exceptions\FormEntryCannotBeUpdatedException;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;

function makeCaseUsageEntry(int $therapistUserId, int $patientUserId, int $templateId, int $injuryId): FormEntry
{
    return FormEntry::query()->create([
        'template_id' => $templateId,
        'patient_user_id' => $patientUserId,
        'injury_id' => $injuryId,
        'session_id' => null,
        'therapist_id' => $therapistUserId,
        'assigned_at' => now(),
        'filled_at' => null,
    ]);
}

it('activates and deactivates a case usage owned by the acting therapist', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();
    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Service toggle template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $entry = makeCaseUsageEntry((int) $therapist->user_id, (int) $patient->user_id, (int) $template->id, (int) $case->id);

    $updated = app(IFormEntryService::class)->setCaseUsageActive(
        (int) $entry->id,
        (int) $template->id,
        (int) $therapist->user_id,
        false,
    );

    expect($updated->isActive())->toBeFalse();

    $updated = app(IFormEntryService::class)->setCaseUsageActive(
        (int) $entry->id,
        (int) $template->id,
        (int) $therapist->user_id,
        true,
    );

    expect($updated->isActive())->toBeTrue();
});

it('throws when toggling a case usage owned by a different therapist and leaves it unchanged', function () {
    $therapist = makeTherapistProfile();
    $intruder = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();
    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Protected toggle template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $entry = makeCaseUsageEntry((int) $therapist->user_id, (int) $patient->user_id, (int) $template->id, (int) $case->id);

    expect(fn () => app(IFormEntryService::class)->setCaseUsageActive(
        (int) $entry->id,
        (int) $template->id,
        (int) $intruder->user_id,
        false,
    ))->toThrow(FormEntryCannotBeUpdatedException::class, 'You cannot update a template assignment you do not own.');

    expect($entry->fresh()->isActive())->toBeTrue();
});

it('deactivates a session assignment owned by the acting therapist through the generic assignment toggle', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Session toggle template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => false,
        'applies_to_session' => true,
        'is_default' => false,
        'is_active' => true,
    ]);

    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patient->user_id,
        'injury_id' => null,
        'session_id' => $session->id,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now(),
        'filled_at' => null,
    ]);

    $updated = app(IFormEntryService::class)->setAssignmentActive(
        (int) $entry->id,
        (int) $therapist->user_id,
        false,
    );

    expect($updated->isActive())->toBeFalse();
});
