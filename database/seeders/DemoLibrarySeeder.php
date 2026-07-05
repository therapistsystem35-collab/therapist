<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Domains\Templates\Enums\TemplateLevel;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;

class DemoLibrarySeeder extends Seeder
{
    /** @var list<array{name: string, desc: string, instructions: string, target_munscle: string, body_area: string, difficulety_klevel: string, equipment_needed: string|null}> */
    private const DEFAULT_EXERCISES = [
        [
            'name' => 'Cat-Cow Stretch',
            'desc' => 'Spinal mobility warm-up for lumbar and thoracic regions.',
            'instructions' => "Start on hands and knees.\nAlternate arching and rounding the spine for 10 reps.",
            'target_munscle' => 'erector_spinae',
            'body_area' => 'lower_back',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => null,
        ],
        [
            'name' => 'Bird Dog',
            'desc' => 'Core stability exercise for lumbar control.',
            'instructions' => "From quadruped, extend opposite arm and leg.\nHold 5 seconds, repeat 8 times each side.",
            'target_munscle' => 'transverse_abdominis',
            'body_area' => 'core',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => null,
        ],
        [
            'name' => 'Glute Bridge',
            'desc' => 'Hip extension strengthening for posterior chain activation.',
            'instructions' => "Lie supine, knees bent.\nLift hips until shoulders-hips-knees align.\nHold 3 seconds, 12 reps.",
            'target_munscle' => 'gluteus_maximus',
            'body_area' => 'hip',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => null,
        ],
        [
            'name' => 'Clamshell',
            'desc' => 'Hip abductor activation with side-lying control.',
            'instructions' => "Side-lying with knees bent.\nOpen top knee without rolling pelvis.\n15 reps each side.",
            'target_munscle' => 'gluteus_medius',
            'body_area' => 'hip',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => 'Resistance band',
        ],
        [
            'name' => 'Shoulder External Rotation',
            'desc' => 'Rotator cuff strengthening with controlled range.',
            'instructions' => "Elbow at 90°, forearm against body.\nRotate outward against band resistance.\n12 reps each arm.",
            'target_munscle' => 'rotator_cuff',
            'body_area' => 'shoulder',
            'difficulety_klevel' => 'intermediate',
            'equipment_needed' => 'Resistance band',
        ],
        [
            'name' => 'Wall Angels',
            'desc' => 'Scapular mobility and thoracic extension drill.',
            'instructions' => "Stand with back against wall.\nSlide arms up and down maintaining contact.\n10 slow reps.",
            'target_munscle' => 'rhomboids',
            'body_area' => 'shoulder',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => null,
        ],
        [
            'name' => 'Hamstring Stretch',
            'desc' => 'Supine static stretch for posterior thigh flexibility.',
            'instructions' => "Supine, raise one leg with strap.\nHold 30 seconds, 3 sets each leg.",
            'target_munscle' => 'hamstrings',
            'body_area' => 'lower_back',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => 'Strap',
        ],
        [
            'name' => 'Side Plank',
            'desc' => 'Lateral core endurance for trunk stability.',
            'instructions' => "Support on forearm and feet.\nHold 20–30 seconds, 3 sets each side.",
            'target_munscle' => 'obliques',
            'body_area' => 'core',
            'difficulety_klevel' => 'intermediate',
            'equipment_needed' => null,
        ],
    ];

    /** @var list<array{name: string, desc: string, level: string, fields: list<array{label: string, field_key: string, type: string, required: bool, options?: list<string>}>}> */
    private const SYSTEM_TEMPLATES = [
        [
            'name' => 'Patient Intake Form',
            'desc' => 'Initial patient assessment and history capture.',
            'level' => 'patient',
            'fields' => [
                ['label' => 'Chief complaint', 'field_key' => 'chief_complaint', 'type' => 'text', 'required' => true],
                ['label' => 'Pain onset', 'field_key' => 'pain_onset', 'type' => 'text', 'required' => false],
                ['label' => 'Previous treatment', 'field_key' => 'previous_treatment', 'type' => 'textarea', 'required' => false],
            ],
        ],
        [
            'name' => 'Case Assessment',
            'desc' => 'Structured evaluation at case opening.',
            'level' => 'case',
            'fields' => [
                ['label' => 'Primary diagnosis', 'field_key' => 'diagnosis', 'type' => 'text', 'required' => true],
                ['label' => 'Pain level (0–10)', 'field_key' => 'pain_level', 'type' => 'number', 'required' => true],
                ['label' => 'Functional goals', 'field_key' => 'goals', 'type' => 'textarea', 'required' => false],
            ],
        ],
        [
            'name' => 'Session Progress Note',
            'desc' => 'Post-session documentation template.',
            'level' => 'session',
            'fields' => [
                ['label' => 'Exercises performed', 'field_key' => 'exercises', 'type' => 'textarea', 'required' => true],
                ['label' => 'Patient response', 'field_key' => 'response', 'type' => 'select', 'required' => true, 'options' => ['Improved', 'Same', 'Worse']],
                ['label' => 'Next session plan', 'field_key' => 'next_plan', 'type' => 'textarea', 'required' => false],
            ],
        ],
    ];

    public function run(): void
    {
        $this->seedDefaultExercises();
        $this->seedPhysioExercises();
        $this->seedSystemTemplates();
        $this->seedPhysioCustomTemplate();
    }

    private function seedDefaultExercises(): void
    {
        if (Exercise::query()->where('is_default', true)->exists()) {
            return;
        }

        $bodyAreas = ExerciseBodyAreas::values();
        $targetMuscles = ExerciseTargetMuscles::values();
        $difficulties = ExerciseDifficultyLevels::values();

        foreach (self::DEFAULT_EXERCISES as $exercise) {
            Exercise::query()->create([
                'user_id' => null,
                'name' => $exercise['name'],
                'desc' => $exercise['desc'],
                'instructions' => $exercise['instructions'],
                'target_munscle' => in_array($exercise['target_munscle'], $targetMuscles, true)
                    ? $exercise['target_munscle']
                    : $targetMuscles[0],
                'body_area' => in_array($exercise['body_area'], $bodyAreas, true)
                    ? $exercise['body_area']
                    : $bodyAreas[0],
                'difficulety_klevel' => in_array($exercise['difficulety_klevel'], $difficulties, true)
                    ? $exercise['difficulety_klevel']
                    : $difficulties[0],
                'equipment_needed' => $exercise['equipment_needed'],
                'is_active' => true,
                'is_default' => true,
            ]);
        }
    }

    private function seedPhysioExercises(): void
    {
        $therapist = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->first();

        if ($therapist === null) {
            return;
        }

        if (Exercise::query()->where('user_id', $therapist->id)->where('is_default', false)->exists()) {
            return;
        }

        $custom = [
            ['name' => 'Demo Pelvic Tilt', 'body_area' => 'lower_back', 'target_munscle' => 'transverse_abdominis'],
            ['name' => 'Demo Terminal Knee Extension', 'body_area' => 'knee', 'target_munscle' => 'quadriceps'],
            ['name' => 'Demo Pendulum Swing', 'body_area' => 'shoulder', 'target_munscle' => 'rotator_cuff'],
        ];

        foreach ($custom as $row) {
            Exercise::query()->create([
                'user_id' => $therapist->id,
                'name' => $row['name'],
                'desc' => 'Custom exercise in the physio library.',
                'instructions' => 'Perform as directed by your therapist.',
                'target_munscle' => $row['target_munscle'],
                'body_area' => $row['body_area'],
                'difficulety_klevel' => 'intermediate',
                'equipment_needed' => null,
                'is_active' => true,
                'is_default' => false,
            ]);
        }
    }

    private function seedSystemTemplates(): void
    {
        if (Template::query()->where('type', TemplateType::System->value)->exists()) {
            return;
        }

        $admin = User::query()->where('email', 'admin@example.com')->first();

        foreach (self::SYSTEM_TEMPLATES as $templateData) {
            $template = Template::query()->create([
                'user_id' => $admin?->id,
                'name' => $templateData['name'],
                'desc' => $templateData['desc'],
                'is_default' => true,
                'type' => TemplateType::System->value,
                'level' => $templateData['level'],
            ]);

            foreach ($templateData['fields'] as $index => $field) {
                TemplateField::query()->create([
                    'template_id' => $template->id,
                    'label' => $field['label'],
                    'field_key' => $field['field_key'],
                    'type' => $field['type'],
                    'required' => $field['required'],
                    'option_json' => isset($field['options']) ? ['options' => $field['options']] : null,
                    'order_indx' => $index + 1,
                ]);
            }
        }
    }

    private function seedPhysioCustomTemplate(): void
    {
        $therapist = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->first();

        if ($therapist === null) {
            return;
        }

        if (Template::query()
            ->where('user_id', $therapist->id)
            ->where('type', TemplateType::Custom->value)
            ->exists()) {
            return;
        }

        $template = Template::query()->create([
            'user_id' => $therapist->id,
            'name' => 'Lower Back Follow-Up',
            'desc' => 'Custom follow-up checklist for lumbar cases.',
            'is_default' => false,
            'type' => TemplateType::Custom->value,
            'level' => TemplateLevel::Case->value,
        ]);

        TemplateField::query()->create([
            'template_id' => $template->id,
            'label' => 'Pain today (0–10)',
            'field_key' => 'pain_today',
            'type' => 'number',
            'required' => true,
            'order_indx' => 1,
        ]);

        TemplateField::query()->create([
            'template_id' => $template->id,
            'label' => 'Home exercise compliance',
            'field_key' => 'compliance',
            'type' => 'select',
            'required' => true,
            'option_json' => ['options' => ['Daily', 'Most days', 'Rarely', 'None']],
            'order_indx' => 2,
        ]);
    }
}
