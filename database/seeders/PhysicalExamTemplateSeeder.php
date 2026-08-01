<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use Illuminate\Database\Seeder;

/**
 * Seeds the three system, case-level templates that replaced the hardcoded
 * Physical Examination card: ROM & Strength Assessment (grid fields),
 * Pain Assessment, and Inspection & Palpation.
 *
 * Idempotent: re-running updates the templates/fields by name without
 * duplicating rows. These are code-defined fixtures — the grid field type
 * itself is never creatable through the admin/physio template builders.
 */
class PhysicalExamTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedRomStrengthTemplate();
        $this->seedPainAssessmentTemplate();
        $this->seedInspectionPalpationTemplate();
    }

    private function seedRomStrengthTemplate(): void
    {
        $template = $this->upsertTemplate(
            PhysicalExamSystemTemplates::ROM_STRENGTH_NAME,
            false,
            'Range of motion and muscle strength, recorded left/right per joint and muscle group.');

        $this->upsertField($template, [
            'label' => 'Range of Motion',
            'field_key' => 'range_of_motion',
            'type' => TemplateFieldType::Grid->value,
            'required' => false,
            'option_json' => [
                'rows' => [
                    ['key' => 'neck', 'label' => 'Neck'],
                    ['key' => 'shoulder', 'label' => 'Shoulder'],
                    ['key' => 'elbow', 'label' => 'Elbow'],
                    ['key' => 'wrist', 'label' => 'Wrist'],
                    ['key' => 'hip', 'label' => 'Hip'],
                    ['key' => 'knee', 'label' => 'Knee'],
                    ['key' => 'ankle', 'label' => 'Ankle'],
                ],
                'columns' => [
                    ['key' => 'left', 'label' => 'Left'],
                    ['key' => 'right', 'label' => 'Right'],
                ],
                'input' => ['type' => 'number', 'min' => 0, 'max' => 360, 'suffix' => '°'],
            ],
            'order_indx' => 1,
        ]);

        $this->upsertField($template, [
            'label' => 'Muscle Strength',
            'field_key' => 'muscle_strength',
            'type' => TemplateFieldType::Grid->value,
            'required' => false,
            'option_json' => [
                'rows' => [
                    ['key' => 'deltoid', 'label' => 'Deltoid'],
                    ['key' => 'bicep', 'label' => 'Bicep'],
                    ['key' => 'tricep', 'label' => 'Tricep'],
                    ['key' => 'hamstring', 'label' => 'Hamstring'],
                    ['key' => 'quadricep', 'label' => 'Quadricep'],
                    ['key' => 'gastroc', 'label' => 'Gastroc.'],
                    ['key' => 'abd', 'label' => 'ABD'],
                ],
                'columns' => [
                    ['key' => 'left', 'label' => 'Left'],
                    ['key' => 'right', 'label' => 'Right'],
                ],
                'input' => ['type' => 'number', 'min' => 0, 'max' => 5, 'suffix' => '/5'],
            ],
            'order_indx' => 2,
        ]);
    }

    private function seedPainAssessmentTemplate(): void
    {
        $template = $this->upsertTemplate(
            PhysicalExamSystemTemplates::PAIN_ASSESSMENT_NAME,
            true,
            'Pain level, medications, functional limitations, and neuro/gait observations for this case.');

        $this->upsertField($template, [
            'label' => 'Worst pain level — past couple of days',
            'field_key' => 'pain_level',
            'type' => TemplateFieldType::Scale->value,
            'required' => false,
            'option_json' => ['min' => 0, 'max' => 10, 'step' => 1],
            'order_indx' => 1,
        ]);

        $this->upsertField($template, [
            'label' => 'Medications for this problem?',
            'field_key' => 'medications_for_problem',
            'type' => TemplateFieldType::Textarea->value,
            'required' => false,
            'order_indx' => 2,
        ]);

        $this->upsertField($template, [
            'label' => 'Unable to perform any function?',
            'field_key' => 'functional_limitations',
            'type' => TemplateFieldType::Textarea->value,
            'required' => false,
            'order_indx' => 3,
        ]);

        $this->upsertField($template, [
            'label' => 'Sensory & motor reflexes',
            'field_key' => 'sensory_motor_reflexes',
            'type' => TemplateFieldType::Textarea->value,
            'required' => false,
            'order_indx' => 4,
        ]);

        $this->upsertField($template, [
            'label' => 'Ergo & gait',
            'field_key' => 'ergo_gait',
            'type' => TemplateFieldType::Textarea->value,
            'required' => false,
            'order_indx' => 5,
        ]);
    }

    private function seedInspectionPalpationTemplate(): void
    {
        $template = $this->upsertTemplate(
            PhysicalExamSystemTemplates::INSPECTION_PALPATION_NAME,
            false,
            'Visual inspection and palpation findings for this case.');

        $this->upsertField($template, [
            'label' => 'Inspection',
            'field_key' => 'inspection',
            'type' => TemplateFieldType::Textarea->value,
            'required' => false,
            'order_indx' => 1,
        ]);

        $this->upsertField($template, [
            'label' => 'Palpation',
            'field_key' => 'palpation',
            'type' => TemplateFieldType::Textarea->value,
            'required' => false,
            'order_indx' => 2,
        ]);
    }

    private function upsertTemplate(string $name, bool $appliesToSession, string $description): Template
    {
        return Template::query()->updateOrCreate(
            ['name' => $name, 'type' => TemplateType::System->value],
            [
                'user_id' => null,
                'desc' => $description,
                'is_default' => true,
                'applies_to_case' => true,
                'applies_to_session' => $appliesToSession,
                'is_active' => true,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function upsertField(Template $template, array $attributes): TemplateField
    {
        return TemplateField::query()->updateOrCreate(
            ['template_id' => $template->id, 'field_key' => $attributes['field_key']],
            $attributes,
        );
    }
}
