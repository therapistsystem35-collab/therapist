<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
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

it('opens the Responses tab on a published template and keeps the questions canvas', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Published responses template',
        'desc' => null,
        'type' => 'custom',
        'status' => 'published',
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
        ->assertDontSeeHtml('tpl-builder-tabs__tab--disabled')
        ->call('setBuilderTab', 'responses')
        ->assertSet('builderTab', 'responses')
        ->assertSet('responseEntryId', null)
        ->assertSee('View scope')
        ->assertSee('Overview')
        ->assertSee('All questions')
        ->assertDontSee('Submissions')
        ->call('setBuilderTab', 'questions')
        ->assertSet('builderTab', 'questions');
});

it('shows an empty Responses tab on drafts and does not list submissions', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $patient = makePatient((int) $therapist->user_id);
    $patient->user->update(['first_name' => 'Draft', 'last_name' => 'Only']);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Draft responses template',
        'desc' => null,
        'type' => 'custom',
        'status' => 'draft',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->call('setBuilderTab', 'responses')
        ->assertSet('builderTab', 'responses')
        ->assertSee('Publish this template before it can be assigned')
        ->assertDontSee('Draft Only')
        ->assertDontSee('View scope');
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
        ->assertDontSeeHtml('tpl-builder-tabs__tab--disabled')
        ->assertSee('System template')
        ->assertDontSeeHtml('tpl-forms-header__save')
        ->call('setBuilderTab', 'responses')
        ->assertSet('builderTab', 'responses')
        ->assertSet('responseEntryId', null)
        ->assertSee('View scope')
        ->assertSee('Overview')
        ->call('saveTemplate')
        ->assertNotified();
});

it('defaults to overview, pages submissions with arrows, and filters the body by question', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $nora = makePatient((int) $therapist->user_id);
    $omar = makePatient((int) $therapist->user_id);
    $nora->user->update(['first_name' => 'Nora', 'middle_name' => null, 'last_name' => 'Adey']);
    $omar->user->update(['first_name' => 'Omar', 'middle_name' => null, 'last_name' => 'Haddad']);

    $template = Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Response review',
        'desc' => null,
        'type' => 'custom',
        'status' => 'published',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $goal = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Next goal',
        'field_key' => 'next_goal',
        'type' => 'text',
        'required' => false,
        'order_indx' => 1,
        'archived_at' => now(),
    ]);
    $side = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Affected side',
        'field_key' => 'affected_side',
        'type' => 'select',
        'required' => false,
        'option_json' => ['Left', 'Right'],
        'order_indx' => 2,
    ]);
    $comment = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Comment',
        'field_key' => 'comment',
        'type' => 'text',
        'required' => false,
        'order_indx' => 3,
    ]);

    $noraEntry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $nora->user_id,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now()->subHour(),
        'filled_at' => now(),
    ]);
    FormAnswer::query()->create([
        'form_entry_id' => $noraEntry->id,
        'template_field_id' => $goal->id,
        'value' => 'Keep this goal',
    ]);
    FormAnswer::query()->create([
        'form_entry_id' => $noraEntry->id,
        'template_field_id' => $side->id,
        'value' => 'Left',
    ]);

    $omarEntry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $omar->user_id,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now()->subHours(2),
        'filled_at' => now()->subHour(),
    ]);
    FormAnswer::query()->create([
        'form_entry_id' => $omarEntry->id,
        'template_field_id' => $comment->id,
        'value' => 'Other note only',
    ]);

    $component = Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->call('setBuilderTab', 'responses')
        ->assertSet('responseEntryId', null)
        ->assertSee('View scope')
        ->assertSee('All questions')
        ->assertSee('Next goal')
        ->assertSee('Keep this goal')
        ->assertSee('Left')
        ->assertSee('100%')
        ->assertSee('Other note only');

    $loadedAnswers = $component->instance()->responseSubmissionChoices()->contains(
        static fn (FormEntry $entry): bool => $entry->relationLoaded('answers'),
    );
    expect($loadedAnswers)->toBeFalse();

    $component
        ->call('openAdjacentResponse', 'next')
        ->assertSet('responseEntryId', (int) $noraEntry->id)
        ->assertSee('Nora Adey')
        ->assertSee('Keep this goal')
        ->assertSee('Deactivated')
        ->assertSee('1 of 2')
        ->assertDontSee('Other note only')
        ->call('openAdjacentResponse', 'next')
        ->assertSet('responseEntryId', (int) $omarEntry->id)
        ->assertSee('Omar Haddad')
        ->assertSee('Other note only')
        ->assertDontSee('Keep this goal')
        ->call('selectResponseSubject', (string) $noraEntry->id)
        ->assertSet('responseEntryId', (int) $noraEntry->id)
        ->assertSee('Nora Adey')
        ->call('setResponseQuestionFilter', (string) $goal->id)
        ->assertSee('Keep this goal');

    $noraLines = $component->instance()->responseLines(
        $component->instance()->selectedSubmission(),
    );
    expect($noraLines)->toHaveCount(1)
        ->and($noraLines[0]['value'])->toBe('Keep this goal');

    $component
        ->call('openAdjacentResponse', 'previous')
        ->assertSet('responseEntryId', null)
        ->assertSee('Keep this goal')
        ->assertDontSee('Other note only')
        ->call('setResponseQuestionFilter', '')
        ->assertSee('Affected side')
        ->assertSee('100%')
        ->assertSee('Other note only');
});
