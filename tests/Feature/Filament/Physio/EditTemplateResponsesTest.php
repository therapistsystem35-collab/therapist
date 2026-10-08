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

it('shows the Responses tab disabled and keeps the Questions canvas', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Disabled responses template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->assertSee('Questions')
        ->assertSee('Responses')
        ->assertSee('Deactivated')
        ->assertSee('Restore')
        ->assertSeeHtml('restoreField')
        ->assertSeeHtml('tpl-builder-tabs__tab--disabled')
        ->assertSeeHtml('aria-disabled="true"')
        ->call('setBuilderTab', 'responses')
        ->assertSet('builderTab', 'questions')
        ->assertDontSee('No responses yet');
});

it('opens system templates on EditTemplate in read-only questions mode with a disabled Responses tab', function (): void {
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

    TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Pain score',
        'field_key' => 'pain_score',
        'type' => 'number',
        'required' => false,
        'order_indx' => 1,
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->assertSuccessful()
        ->assertSet('questionsReadOnly', true)
        ->assertSee('Pain Assessment')
        ->assertSee('Questions')
        ->assertSee('Responses')
        ->assertDontSeeHtml('formPane = \'deactivated\'')
        ->assertSeeHtml('tpl-builder-tabs__tab--disabled')
        ->assertSee('System template')
        ->assertDontSeeHtml('tpl-forms-header__save')
        ->call('setBuilderTab', 'responses')
        ->assertSet('builderTab', 'questions')
        ->call('saveTemplate')
        ->assertNotified();
});
