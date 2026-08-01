<?php

declare(strict_types=1);

use App\Domains\Templates\Actions\DeleteCustomTemplateAction;
use App\Domains\Templates\Exceptions\TemplateHasAnsweredDataException;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use Illuminate\Support\Facades\DB;

it('removes a custom template from the database', function () {
    $therapist = makeTherapistProfile();
    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Delete me',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
    ]);

    app(DeleteCustomTemplateAction::class)->execute($template);

    expect(DB::table('templates')->where('id', $template->id)->exists())->toBeFalse();
});

it('throws when attempting to delete a system template', function () {
    $template = Template::query()->create([
        'user_id' => null,
        'name' => 'System ROM',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
    ]);

    expect(fn () => app(DeleteCustomTemplateAction::class)->execute($template))
        ->toThrow(Exception::class, 'Cannot delete system templates.');
});

it('does not delete the template row when deletion is rejected', function () {
    $template = Template::query()->create([
        'user_id' => null,
        'name' => 'Locked system',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
    ]);

    try {
        app(DeleteCustomTemplateAction::class)->execute($template);
    } catch (Exception) {
        // expected
    }

    expect(DB::table('templates')->where('id', $template->id)->exists())->toBeTrue();
});

it('throws when attempting to delete a custom template that has answered data', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Answered custom',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
    ]);

    $field = $template->fields()->create([
        'label' => 'Pain',
        'field_key' => 'pain',
        'type' => 'number',
        'required' => true,
        'order_indx' => 1,
    ]);

    FormAnswer::query()->create([
        'form_entry_id' => FormEntry::query()->create([
            'template_id' => $template->id,
            'patient_user_id' => $patient->user_id,
            'injury_id' => null,
            'session_id' => null,
            'therapist_id' => $therapist->user_id,
            'assigned_at' => now(),
            'filled_at' => now(),
        ])->id,
        'template_field_id' => $field->id,
        'value' => '6',
    ]);

    expect(fn () => app(DeleteCustomTemplateAction::class)->execute($template))
        ->toThrow(TemplateHasAnsweredDataException::class);

    expect(DB::table('templates')->where('id', $template->id)->exists())->toBeTrue();
});
