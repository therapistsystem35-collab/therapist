<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Templates\TemplateDetails;
use Livewire\Livewire;

it('renders grid row and column labels in the details page preview panel', function (): void {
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

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(TemplateDetails::class)
        ->assertDontSeeHtml('role="tablist"')
        ->assertSeeHtml('template-details-shell')
        ->assertSee('Questions')
        ->assertSee('Neck')
        ->assertSee('Shoulder')
        ->assertSee('Left')
        ->assertSee('Right')
        ->assertSee('Read-only preview — answers are not collected here.')
        ->assertSeeHtml('template-preview-q')
        ->assertSeeHtml('tpl-fillout-grid-table')
        ->assertDontSee('template-survey-details-host', false);
});

it('shows overview and the form preview for shared system templates without an edit action', function (): void {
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

    $component = Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(TemplateDetails::class)
        ->assertSuccessful()
        ->assertDontSeeHtml('role="tablist"')
        ->assertSeeHtml('template-details-sidebar')
        ->assertSee('Questions')
        ->assertSee('Shared template')
        ->assertDontSeeHtml('>Edit</a>');

    expect($component->instance()->canEdit())->toBeFalse();
});
