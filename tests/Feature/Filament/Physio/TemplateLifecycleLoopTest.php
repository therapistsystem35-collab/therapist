<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Templates\EditTemplate;
use App\Filament\Physio\Templates\TemplateManagementHold;
use Livewire\Livewire;

beforeEach(function (): void {
    if (TemplateManagementHold::active()) {
        test()->markTestSkipped('Physio template management is temporarily unavailable.');
    }
});

it('walks draft, publish, fill, deactivate, old fill, delete answer, delete response, and the submissions pager', function (): void {
    $therapist = makeTherapistProfile();
    $user = User::query()->findOrFail($therapist->user_id);
    $nora = makePatient((int) $therapist->user_id);
    $omar = makePatient((int) $therapist->user_id);
    $nora->user->update(['first_name' => 'Nora', 'last_name' => 'Loop']);
    $omar->user->update(['first_name' => 'Omar', 'last_name' => 'Loop']);
    $noraCase = Injury::factory()->create([
        'user_id' => $nora->user_id,
        'therapist_id' => $therapist->user_id,
        'title' => 'Nora loop case',
    ]);
    $omarCase = Injury::factory()->create([
        'user_id' => $omar->user_id,
        'therapist_id' => $therapist->user_id,
        'title' => 'Omar loop case',
    ]);

    $fieldRow = static fn (string $label): array => [
        'id' => null,
        'label' => $label,
        'type' => TemplateFieldType::Text->value,
        'required' => false,
        'options' => [],
        'scale_min' => 0,
        'scale_max' => 10,
        'scale_step' => 1,
    ];

    Livewire::actingAs($user)
        ->test(EditTemplate::class)
        ->set('newTemplate_name', 'Lifecycle loop')
        ->set('newTemplate_appliesToCase', true)
        ->set('newTemplate_fields', [$fieldRow('Pain note'), $fieldRow('Next goal')])
        ->call('saveTemplate')
        ->assertSet('templateStatus', TemplatePublicationStatus::Draft->value)
        ->call('saveTemplate', null, 'published')
        ->assertSet('templateStatus', TemplatePublicationStatus::Published->value);

    $template = Template::query()->where('user_id', $user->id)->where('name', 'Lifecycle Loop')->firstOrFail();
    $pain = $template->fields()->where('label', 'Pain note')->firstOrFail();
    $goal = $template->fields()->where('label', 'Next goal')->firstOrFail();

    $noraPage = Livewire::actingAs($user)->withQueryParams([
        'patient_id' => EncryptedId::encode((int) $nora->id),
        'case_id' => EncryptedId::encode((int) $noraCase->id),
    ])->test(PatientCaseDetail::class);
    $noraPage->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $noraEntry = FormEntry::query()->where('injury_id', $noraCase->id)->sole();
    $noraPage->call('openFillTemplateModal', (int) $noraEntry->id)
        ->call('persistFillAnswer', (int) $pain->id, 'Still sore');

    $omarPage = Livewire::actingAs($user)->withQueryParams([
        'patient_id' => EncryptedId::encode((int) $omar->id),
        'case_id' => EncryptedId::encode((int) $omarCase->id),
    ])->test(PatientCaseDetail::class);
    $omarPage->set('assignPickerTemplateId', $template->id)->call('assignSelectedTemplate');
    $omarEntry = FormEntry::query()->where('injury_id', $omarCase->id)->sole();
    $omarPage->call('openFillTemplateModal', (int) $omarEntry->id)
        ->call('persistFillAnswer', (int) $goal->id, 'Later goal');

    $editor = Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class);
    $fields = $editor->get('newTemplate_fields');
    foreach ($fields as $index => $field) {
        if (($field['label'] ?? '') === 'Pain note') {
            $fields[$index]['archived'] = true;
        }
    }
    $editor->set('newTemplate_fields', $fields)
        ->call('saveTemplate', null, 'published')
        ->assertHasNoErrors();

    expect($pain->fresh()->archived_at)->not->toBeNull();

    $noraPage->call('openFillTemplateModal', (int) $noraEntry->id)
        ->assertSee('Pain note')
        ->assertSee('Next goal');
    expect($noraPage->get('fillAnswers')[(int) $pain->id])->toBe('Still sore')
        ->and($noraPage->html())->toMatch('/id="tpl-field-'.$pain->id.'"[^>]*disabled/');

    $omarPage->call('openFillTemplateModal', (int) $omarEntry->id)
        ->assertDontSee('Pain note')
        ->assertSee('Next goal');
    expect($omarPage->get('fillAnswers')[(int) $goal->id])->toBe('Later goal');

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->call('setBuilderTab', 'responses')
        ->call('openResponse', (int) $omarEntry->id)
        ->assertSee('Later goal')
        ->assertSee('1 of 2')
        ->assertDontSee('Still sore')
        ->call('openAdjacentResponse', 'next')
        ->assertSee('Still sore')
        ->assertSee('2 of 2')
        ->assertDontSee('Later goal');

    $noraPage->call('deleteFillAnswer', (int) $pain->id);
    expect(FormAnswer::query()->where('form_entry_id', $noraEntry->id)->where('template_field_id', $pain->id)->exists())->toBeFalse()
        ->and(FormAnswer::query()->where('form_entry_id', $omarEntry->id)->where('template_field_id', $goal->id)->exists())->toBeTrue();

    $noraPage->call('deleteFillResponse');
    expect(FormEntry::query()->whereKey($noraEntry->id)->exists())->toBeFalse();

    Livewire::actingAs($user)
        ->withQueryParams(['template_id' => EncryptedId::encode((int) $template->id)])
        ->test(EditTemplate::class)
        ->call('setBuilderTab', 'responses')
        ->call('openResponse', (int) $omarEntry->id)
        ->assertSee('1 of 1')
        ->assertSee('Later goal')
        ->assertDontSee('Still sore');
});
