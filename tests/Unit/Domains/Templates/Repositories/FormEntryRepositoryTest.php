<?php

declare(strict_types=1);

use App\Domains\Templates\Interface\Repositories\IFormEntryRepository;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Injuries\Models\Injury;

it('does not return patient form entries belonging to another patient', function () {
    $therapist = makeTherapistProfile();
    $patient1 = makePatient((int) $therapist->user_id);
    $patient2 = makePatient((int) $therapist->user_id);
    $template = Template::query()->create([
        'therapist_id' => $therapist->user_id,
        'name' => 'Patient level',
        'desc' => null,
        'type' => 'custom',
        'level' => 'patient',
        'is_default' => false,
    ]);

    FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patient1->user_id,
        'injury_id' => null,
        'session_id' => null,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);

    $results = app(IFormEntryRepository::class)->listForPatient((int) $patient2->user_id);

    expect($results)->toBeEmpty();
});

it('returns patient-level entries without injury or session', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $template = Template::query()->create([
        'therapist_id' => $therapist->user_id,
        'name' => 'Scoped',
        'desc' => null,
        'type' => 'custom',
        'level' => 'patient',
        'is_default' => false,
    ]);

    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patient->user_id,
        'injury_id' => null,
        'session_id' => null,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);

    $results = app(IFormEntryRepository::class)->listForPatient((int) $patient->user_id);

    expect($results->pluck('id'))->toContain($entry->id);
});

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
        'level' => 'case',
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
