<?php

declare(strict_types=1);

use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Services\TemplateResponseService;

it('counts a select distribution without treating a deactivated unanswered question as active', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $other = makePatient((int) $therapist->user_id);

    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Distribution form',
        'desc' => null,
        'type' => 'custom',
        'status' => 'published',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $side = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Affected side',
        'field_key' => 'affected_side',
        'type' => 'select',
        'required' => false,
        'option_json' => ['Left', 'Right'],
        'order_indx' => 1,
    ]);
    $dropped = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Old note',
        'field_key' => 'old_note',
        'type' => 'text',
        'required' => false,
        'order_indx' => 2,
        'archived_at' => now(),
    ]);

    foreach ([['patient' => $patient, 'value' => 'Left'], ['patient' => $other, 'value' => 'Left']] as $row) {
        $entry = FormEntry::query()->create([
            'template_id' => $template->id,
            'patient_user_id' => $row['patient']->user_id,
            'therapist_id' => $therapist->user_id,
            'assigned_at' => now(),
            'filled_at' => now(),
        ]);
        FormAnswer::query()->create([
            'form_entry_id' => $entry->id,
            'template_field_id' => $side->id,
            'value' => $row['value'],
        ]);
    }

    $overview = app(TemplateResponseService::class)->overview((int) $template->id, (int) $therapist->user_id);

    expect($overview->questions)->toHaveCount(1)
        ->and($overview->questions[0]->label)->toBe('Affected side')
        ->and($overview->questions[0]->chartType)->toBe('doughnut')
        ->and($overview->questions[0]->buckets[0]['label'])->toBe('Left')
        ->and($overview->questions[0]->buckets[0]['count'])->toBe(2)
        ->and($overview->questions[0]->buckets[0]['percent'])->toBe(100)
        ->and($overview->questions[0]->buckets[1]['count'])->toBe(0);

    expect(TemplateField::query()->find($dropped->id))->not->toBeNull();
});

it('places the newest submission first and does not load answers for the list', function (): void {
    $therapist = makeTherapistProfile();
    $olderPatient = makePatient((int) $therapist->user_id);
    $newerPatient = makePatient((int) $therapist->user_id);
    $olderPatient->user->update(['first_name' => 'Older', 'last_name' => 'Case']);
    $newerPatient->user->update(['first_name' => 'Newer', 'last_name' => 'Case']);

    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Paged form',
        'desc' => null,
        'type' => 'custom',
        'status' => 'published',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Note',
        'field_key' => 'note',
        'type' => 'text',
        'required' => false,
        'order_indx' => 1,
    ]);

    $older = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $olderPatient->user_id,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now()->subDay(),
        'filled_at' => now()->subDay(),
    ]);
    $newer = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $newerPatient->user_id,
        'therapist_id' => $therapist->user_id,
        'assigned_at' => now()->subHour(),
        'filled_at' => now(),
    ]);
    FormAnswer::query()->create([
        'form_entry_id' => $older->id,
        'template_field_id' => $field->id,
        'value' => 'older secret',
    ]);
    FormAnswer::query()->create([
        'form_entry_id' => $newer->id,
        'template_field_id' => $field->id,
        'value' => 'newer secret',
    ]);

    $service = app(TemplateResponseService::class);
    $page = $service->submissions((int) $template->id, (int) $therapist->user_id, '', 1);

    expect($page->first()->id)->toBe($newer->id)
        ->and($page->getCollection()->every(
            static fn (FormEntry $entry): bool => ! $entry->relationLoaded('answers'),
        ))->toBeTrue();

    $cursor = $service->submissionCursor((int) $newer->id, (int) $template->id, (int) $therapist->user_id, '');

    expect($cursor)->not->toBeNull()
        ->and($cursor->index)->toBe(1)
        ->and($cursor->total)->toBe(2)
        ->and($cursor->previousId)->toBeNull()
        ->and($cursor->nextId)->toBe((int) $older->id);

    $lines = $service->submissionLines($service->findSubmission((int) $newer->id, (int) $template->id, (int) $therapist->user_id));

    expect($lines)->toHaveCount(1)
        ->and($lines[0]['value'])->toBe('newer secret');
});
