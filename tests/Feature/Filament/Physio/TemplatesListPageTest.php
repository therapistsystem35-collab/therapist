<?php

declare(strict_types=1);

use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\TemplatesList;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('renders the physio templates list with real visible templates and no dummy catalog entries', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    Template::query()->create([
        'user_id' => null,
        'name' => 'Shared Session Intake',
        'desc' => 'Shared system template',
        'type' => 'system',
        'applies_to_case' => false,
        'applies_to_session' => true,
        'is_default' => true,
        'is_active' => true,
    ]);

    Template::query()->create([
        'user_id' => $user->id,
        'name' => 'My Knee Follow-up',
        'desc' => 'Custom therapist template',
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    Livewire::test(TemplatesList::class)
        ->assertSuccessful()
        ->assertSee('Search templates')
        ->assertSee('x-model="search"', false)
        ->assertSee('Shared Session Intake')
        ->assertSee('My Knee Follow-up')
        ->assertSee('View')
        ->assertSee('Edit')
        ->assertSee('template-card-icon-btn', false)
        ->assertSee('wire:click="confirmTemplateAction', false)
        ->assertDontSee('Patient intake')
        ->assertDontSee('Pain assessment (VAS)')
        ->assertDontSee('Discharge summary');
});

it('returns physio templates over HTTP', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    $this->actingAs($user)
        ->get('/physio-dashboard/templates')
        ->assertOk()
        ->assertSee('Templates', false)
        ->assertSee('Create template', false);
});

it('exposes create, view, edit, and compact delete on unused custom templates', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Custom intake',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    Livewire::actingAs($user)
        ->test(TemplatesList::class)
        ->assertSee('Create template')
        ->assertSee('View')
        ->assertSee('Edit')
        ->assertSee('aria-label="Delete"', false)
        ->assertSee('template-card-icon-btn--danger', false)
        ->assertSee('templates/create', false)
        ->assertSee('templates/details', false);

    expect($template->fresh())->not->toBeNull();
});

it('hard deletes an unused custom template from the consolidated list action', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Delete me',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    Livewire::actingAs($user)
        ->test(TemplatesList::class)
        ->call('confirmTemplateAction', $template->id)
        ->call('performTemplateAction');

    expect(Template::query()->whereKey($template->id)->exists())->toBeFalse();
});

it('deactivates a used custom template from the consolidated list action', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Used template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Pain note',
        'field_key' => 'pain_note',
        'type' => 'text',
        'required' => true,
        'order_indx' => 1,
    ]);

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
        'value' => 'Filled value',
    ]);

    Livewire::actingAs($user)
        ->test(TemplatesList::class)
        ->call('confirmTemplateAction', $template->id)
        ->call('performTemplateAction');

    expect($template->fresh()->is_active)->toBeFalse()
        ->and(FormAnswer::query()->where('template_field_id', $field->id)->exists())->toBeTrue();
});

it('deactivates a shared system template on the list but keeps it visible as inactive', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $system = Template::query()->create([
        'user_id' => null,
        'name' => 'Pain Assessment',
        'desc' => 'Shared system template',
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => true,
        'is_default' => true,
        'is_active' => true,
    ]);

    Livewire::actingAs($user)
        ->test(TemplatesList::class)
        ->assertSee('Pain Assessment')
        ->call('confirmTemplateAction', $system->id)
        ->call('performTemplateAction')
        ->assertSee('Pain Assessment')
        ->assertSee('aria-label="Activate"', false);

    expect(Template::query()->whereKey($system->id)->exists())->toBeTrue()
        ->and($system->fresh()->is_active)->toBeTrue()
        ->and(app(\App\Domains\Templates\Interface\Services\ITemplateService::class)
            ->isActiveForTherapist($system, (int) $therapist->user_id))
        ->toBeFalse();
});

it('reactivates a deactivated shared system template from the list', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $system = Template::query()->create([
        'user_id' => null,
        'name' => 'ROM & Strength Assessment',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    app(\App\Domains\Templates\Interface\Repositories\ITemplateRepository::class)
        ->hideSystemTemplateForTherapist((int) $system->id, (int) $therapist->user_id);

    Livewire::actingAs($user)
        ->test(TemplatesList::class)
        ->assertSee('ROM & Strength Assessment')
        ->assertSee('aria-label="Activate"', false)
        ->call('confirmTemplateAction', $system->id)
        ->call('performTemplateAction')
        ->assertSee('aria-label="Deactivate"', false);

    expect(app(\App\Domains\Templates\Interface\Services\ITemplateService::class)
        ->isActiveForTherapist($system, (int) $therapist->user_id))
        ->toBeTrue();
});

it('cannot delete a shared system template from the list action', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $system = Template::query()->create([
        'user_id' => null,
        'name' => 'Inspection & Palpation',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    expect(app(\App\Domains\Templates\Interface\Services\ITemplateService::class)->canHardDelete($system))->toBeFalse();
});

it('issues no per-row hidden or answered-data queries when rendering the templates list', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);

    for ($i = 1; $i <= 5; $i++) {
        $system = Template::query()->create([
            'user_id' => null,
            'name' => "System template {$i}",
            'desc' => null,
            'type' => 'system',
            'applies_to_case' => true,
            'applies_to_session' => false,
            'is_default' => true,
            'is_active' => true,
        ]);

        if ($i <= 2) {
            app(\App\Domains\Templates\Interface\Repositories\ITemplateRepository::class)
                ->hideSystemTemplateForTherapist((int) $system->id, (int) $therapist->user_id);
        }
    }

    for ($i = 1; $i <= 8; $i++) {
        $custom = Template::query()->create([
            'user_id' => $user->id,
            'name' => "Custom template {$i}",
            'desc' => null,
            'type' => 'custom',
            'applies_to_case' => true,
            'applies_to_session' => false,
            'is_default' => false,
            'is_active' => true,
        ]);

        if ($i <= 3) {
            $field = TemplateField::query()->create([
                'template_id' => $custom->id,
                'label' => "Field {$i}",
                'field_key' => "field_{$i}",
                'type' => 'text',
                'required' => true,
                'order_indx' => 1,
            ]);

            $entry = FormEntry::query()->create([
                'template_id' => $custom->id,
                'therapist_id' => $therapist->user_id,
                'patient_user_id' => $patient->user_id,
                'assigned_at' => now(),
                'filled_at' => now(),
            ]);

            FormAnswer::query()->create([
                'form_entry_id' => $entry->id,
                'template_field_id' => $field->id,
                'value' => 'Filled value',
            ]);
        }
    }

    $this->actingAs($user);

    DB::flushQueryLog();
    DB::enableQueryLog();

    Livewire::test(TemplatesList::class);

    $queries = collect(DB::getQueryLog())->pluck('query');

    $hiddenExistsQueries = $queries->filter(
        fn (string $sql): bool => str_contains(strtolower($sql), 'therapist_hidden_templates')
            && str_contains(strtolower($sql), 'exists')
    )->count();

    $answeredExistsQueries = $queries->filter(
        fn (string $sql): bool => str_contains(strtolower($sql), 'form_answers')
            && str_contains(strtolower($sql), 'exists')
    )->count();

    expect($hiddenExistsQueries)->toBe(0)
        ->and($answeredExistsQueries)->toBe(0);
});
