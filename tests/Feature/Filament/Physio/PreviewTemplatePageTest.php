<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Templates\EditTemplate;
use Livewire\Livewire;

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
        ->and($component->get('newTemplate_fields.0.label'))->toBe('Range of Motion');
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
