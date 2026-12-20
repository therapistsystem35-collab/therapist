<?php

declare(strict_types=1);

use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;

it('stores form answer value encrypted in the database', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Encryption test',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
    ]);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Chief complaint',
        'field_key' => 'chief_complaint',
        'type' => 'text',
        'required' => true,
        'order_indx' => 1,
    ]);

    $plaintext = 'Persistent lower back pain when sitting.';
    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'therapist_id' => $therapist->user_id,
        'patient_user_id' => $patient->user_id,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);
    FormAnswer::query()->create([
        'form_entry_id' => $entry->id,
        'template_field_id' => $field->id,
        'value' => $plaintext,
    ]);

    $answer = FormAnswer::query()->where('form_entry_id', $entry->id)->firstOrFail();

    expect($answer->fresh()->value)->toBe($plaintext);

    assertRawColumnEncrypted('form_answers', (int) $answer->id, 'value', $plaintext);
});

it('stores multiselect json encrypted and decrypts back to the same payload', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Multiselect encryption',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
    ]);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Symptoms',
        'field_key' => 'symptoms',
        'type' => 'multiselect',
        'required' => false,
        'order_indx' => 1,
    ]);

    $plaintext = '["Swelling","Stiffness"]';
    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'therapist_id' => $therapist->user_id,
        'patient_user_id' => $patient->user_id,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);
    FormAnswer::query()->create([
        'form_entry_id' => $entry->id,
        'template_field_id' => $field->id,
        'value' => $plaintext,
    ]);

    $answer = FormAnswer::query()->where('form_entry_id', $entry->id)->firstOrFail();

    expect($answer->fresh()->value)->toBe($plaintext);
    assertRawColumnEncrypted('form_answers', (int) $answer->id, 'value', $plaintext);
});

it('stores grid json encrypted and decrypts back to the same payload', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Grid encryption',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
    ]);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Range of Motion',
        'field_key' => 'rom',
        'type' => 'grid',
        'required' => false,
        'option_json' => [
            'rows' => [['key' => 'neck', 'label' => 'Neck']],
            'columns' => [['key' => 'left', 'label' => 'Left'], ['key' => 'right', 'label' => 'Right']],
            'input' => ['type' => 'number', 'min' => 0, 'max' => 360, 'suffix' => '°'],
        ],
        'order_indx' => 1,
    ]);

    $plaintext = '{"neck":{"left":"90","right":"85"}}';
    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'therapist_id' => $therapist->user_id,
        'patient_user_id' => $patient->user_id,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);
    FormAnswer::query()->create([
        'form_entry_id' => $entry->id,
        'template_field_id' => $field->id,
        'value' => $plaintext,
    ]);

    $answer = FormAnswer::query()->where('form_entry_id', $entry->id)->firstOrFail();

    expect($answer->fresh()->value)->toBe($plaintext);
    assertRawColumnEncrypted('form_answers', (int) $answer->id, 'value', $plaintext);
});
