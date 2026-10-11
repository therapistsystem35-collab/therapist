<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Templates\EditTemplate;
use App\Filament\Physio\Templates\TemplateManagementHold;
use Livewire\Livewire;

beforeEach(function (): void {
    if (TemplateManagementHold::active()) {
        test()->markTestSkipped('Physio template management is temporarily unavailable.');
    }
});

it('opens a grid field template on the EditTemplate questions canvas', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Preview grid template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Range of Motion',
        'field_key' => 'rom',
        'type' => 'grid',
        'required' => false,
        'option_json' => [
            'rows' => [
                ['key' => 'neck', 'label' => 'Neck'],
                ['key' => 'shoulder', 'label' => 'Shoulder'],
            ],
            'columns' => [
                ['key' => 'left', 'label' => 'Left'],
                ['key' => 'right', 'label' => 'Right'],
            ],
            'input' => ['type' => 'number', 'min' => 0, 'max' => 360, 'suffix' => '°'],
        ],
        'order_indx' => 1,
    ]);

    $component = Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->assertSuccessful()
        ->assertSee('Questions')
        ->assertSee('Responses')
        ->assertSee('Range of Motion');

    expect($component->get('newTemplate_fields.0.type'))->toBe('grid')
        ->and($component->get('newTemplate_fields.0.label'))->toBe('Range of Motion')
        ->and($component->get('newTemplate_fields.0.grid_rows.0.label'))->toBe('Neck')
        ->and($component->get('newTemplate_fields.0.grid_columns.1.label'))->toBe('Right');

    $component
        ->assertSee('Neck')
        ->assertSee('Shoulder')
        ->assertSee('Left')
        ->assertSee('Right');
});

it('shows flat and choice-shaped select options on the EditTemplate questions canvas', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => null,
        'name' => 'Seeded option shapes',
        'desc' => 'System template with alternate option_json',
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Home exercise compliance',
        'field_key' => 'compliance',
        'type' => 'select',
        'required' => false,
        'option_json' => ['Daily', 'Rarely', 'None'],
        'order_indx' => 1,
    ]);

    TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Affected side',
        'field_key' => 'side',
        'type' => 'select',
        'required' => false,
        'option_json' => ['choices' => [
            ['text' => 'Left', 'value' => 'left'],
            ['text' => 'Right', 'value' => 'right'],
        ]],
        'order_indx' => 2,
    ]);

    TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Worst pain level',
        'field_key' => 'pain_level',
        'type' => 'scale',
        'required' => false,
        'option_json' => ['min' => 0, 'max' => 10, 'step' => 1],
        'order_indx' => 3,
    ]);

    $component = Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->assertSuccessful()
        ->assertSee('Home exercise compliance')
        ->assertSee('Daily')
        ->assertSee('Rarely')
        ->assertSee('Affected side')
        ->assertSee('Left')
        ->assertSee('Right')
        ->assertSee('Worst pain level');

    expect($component->get('newTemplate_fields.0.options'))->toBe(['Daily', 'Rarely', 'None'])
        ->and($component->get('newTemplate_fields.1.options'))->toBe(['Left', 'Right'])
        ->and($component->get('newTemplate_fields.2.scale_min'))->toBe(0)
        ->and($component->get('newTemplate_fields.2.scale_max'))->toBe(10);
});

it('opens shared system templates on EditTemplate without mutate chrome', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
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
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->assertSuccessful()
        ->assertSet('questionsReadOnly', true)
        ->assertSee('Questions')
        ->assertSee('Responses')
        ->assertSee('Shared system template')
        ->assertDontSeeHtml('id="template-name"');
});
