<?php

declare(strict_types=1);

use App\Domains\Templates\Interface\Repositories\IFormEntryRepository;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;

it('does not list case entries when listing for a different case', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case1 = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $case2 = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = Template::query()->create([
        'therapist_id' => $therapist->user_id,
        'name' => 'Case form',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
    ]);

    FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patient->user_id,
        'injury_id' => $case1->id,
        'session_id' => null,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);

    $results = app(IFormEntryRepository::class)->listForCase((int) $case2->id);

    expect($results)->toBeEmpty();
});

it('returns null when form entry id does not exist', function () {
    expect(app(IFormEntryRepository::class)->findWithAnswers(999999))->toBeNull();
});

it('lists case usages for a template scoped to the acting therapist only', function () {
    $therapist = makeTherapistProfile();
    $otherTherapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->user_id,
    ]);
    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Case usage template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $ownEntry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patient->user_id,
        'injury_id' => $case->id,
        'session_id' => null,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now(),
        'filled_at' => null,
    ]);

    // Session entry on the same template must not show up as a case usage.
    FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patient->user_id,
        'injury_id' => null,
        'session_id' => $session->id,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now(),
        'filled_at' => null,
    ]);

    $results = app(IFormEntryRepository::class)->listCaseUsagesForTemplate(
        (int) $template->id,
        (int) $otherTherapist->user_id,
    );

    expect($results)->toBeEmpty();

    $results = app(IFormEntryRepository::class)->listCaseUsagesForTemplate(
        (int) $template->id,
        (int) $therapist->user_id,
    );

    expect($results->pluck('id'))->toContain($ownEntry->id)
        ->and($results)->toHaveCount(1);
});

it('does not find a case usage owned by a different therapist', function () {
    $therapist = makeTherapistProfile();
    $otherTherapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();
    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Scoped case usage template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patient->user_id,
        'injury_id' => $case->id,
        'session_id' => null,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now(),
        'filled_at' => null,
    ]);

    $repository = app(IFormEntryRepository::class);

    expect($repository->findCaseUsageForTemplate((int) $entry->id, (int) $template->id, (int) $otherTherapist->user_id))->toBeNull()
        ->and($repository->findCaseUsageForTemplate((int) $entry->id, (int) $template->id, (int) $therapist->user_id)?->id)->toBe($entry->id);
});

it('toggles the active flag for a case usage via setActive', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();
    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Toggle template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patient->user_id,
        'injury_id' => $case->id,
        'session_id' => null,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now(),
        'filled_at' => null,
    ]);

    expect($entry->isActive())->toBeTrue();

    $updated = app(IFormEntryRepository::class)->setActive($entry, false);

    expect($updated->isActive())->toBeFalse()
        ->and($entry->fresh()->isActive())->toBeFalse();
});
