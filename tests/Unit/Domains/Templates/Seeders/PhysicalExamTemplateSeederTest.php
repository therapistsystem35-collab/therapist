<?php

declare(strict_types=1);

use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use Database\Seeders\PhysicalExamTemplateSeeder;

it('seeds the four system physical exam templates with their fields', function (): void {
    $this->seed(PhysicalExamTemplateSeeder::class);

    foreach (PhysicalExamSystemTemplates::names() as $name) {
        $template = Template::query()->where('name', $name)->where('type', 'system')->firstOrFail();

        expect($template->user_id)->toBeNull()
            ->and($template->is_active)->toBeTrue()
            ->and($template->applies_to_case)->toBeTrue()
            ->and($template->applies_to_session)->toBe($template->name === 'Pain Assessment');
    }

    $romTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::ROM_NAME)->firstOrFail();
    $romFields = TemplateField::query()->where('template_id', $romTemplate->id)->orderBy('order_indx')->get();

    expect($romFields)->toHaveCount(1)
        ->and($romFields[0]->field_key)->toBe('range_of_motion')
        ->and($romFields[0]->type)->toBe(TemplateFieldType::Grid->value)
        ->and($romFields[0]->option_json['input'])->toBe(['type' => 'number', 'min' => 0, 'max' => 360, 'suffix' => '°']);

    $strengthTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::STRENGTH_NAME)->firstOrFail();
    $strengthFields = TemplateField::query()->where('template_id', $strengthTemplate->id)->orderBy('order_indx')->get();

    expect($strengthFields)->toHaveCount(1)
        ->and($strengthFields[0]->field_key)->toBe('muscle_strength')
        ->and($strengthFields[0]->type)->toBe(TemplateFieldType::Grid->value)
        ->and($strengthFields[0]->option_json['input'])->toBe(['type' => 'number', 'min' => 0, 'max' => 5, 'suffix' => '/5']);

    $painTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::PAIN_ASSESSMENT_NAME)->firstOrFail();
    $painFields = TemplateField::query()->where('template_id', $painTemplate->id)->orderBy('order_indx')->get();

    expect($painFields)->toHaveCount(5)
        ->and($painFields[0]->type)->toBe(TemplateFieldType::Scale->value)
        ->and($painFields[0]->option_json)->toBe(['min' => 0, 'max' => 10, 'step' => 1]);

    $inspectionTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::INSPECTION_PALPATION_NAME)->firstOrFail();

    expect(TemplateField::query()->where('template_id', $inspectionTemplate->id)->count())->toBe(2);
});

it('is idempotent — re-running the seeder does not duplicate templates or fields', function (): void {
    $this->seed(PhysicalExamTemplateSeeder::class);
    $this->seed(PhysicalExamTemplateSeeder::class);

    expect(Template::query()->whereIn('name', PhysicalExamSystemTemplates::names())->count())->toBe(4);

    $romTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::ROM_NAME)->firstOrFail();
    $strengthTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::STRENGTH_NAME)->firstOrFail();
    $painTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::PAIN_ASSESSMENT_NAME)->firstOrFail();
    $inspectionTemplate = Template::query()->where('name', PhysicalExamSystemTemplates::INSPECTION_PALPATION_NAME)->firstOrFail();

    expect(TemplateField::query()->where('template_id', $romTemplate->id)->count())->toBe(1)
        ->and(TemplateField::query()->where('template_id', $strengthTemplate->id)->count())->toBe(1)
        ->and(TemplateField::query()->where('template_id', $painTemplate->id)->count())->toBe(5)
        ->and(TemplateField::query()->where('template_id', $inspectionTemplate->id)->count())->toBe(2);
});
