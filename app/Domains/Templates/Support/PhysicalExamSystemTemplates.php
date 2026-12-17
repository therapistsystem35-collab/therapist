<?php

declare(strict_types=1);

namespace App\Domains\Templates\Support;

use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Services\FormEntryService;
use Illuminate\Support\Collection;

/**
 * Single source of truth for the seeded physical-exam system templates that replaced
 * the hardcoded Physical Examination card. Case consumers (completion
 * indicators, PDF exports) key off these names rather than a dedicated
 * physical-assessment table/model.
 */
final class PhysicalExamSystemTemplates
{
    public const ROM_NAME = 'ROM Assessment';

    public const STRENGTH_NAME = 'Muscle Strength Assessment';

    /**
     * The retired combined template. `templates:split-rom-strength` converts its forms into ROM_NAME and
     * STRENGTH_NAME forms and deactivates it; nothing else reads it.
     */
    public const LEGACY_ROM_STRENGTH_NAME = 'ROM & Strength Assessment';

    public const ROM_FIELD_KEY = 'range_of_motion';

    public const STRENGTH_FIELD_KEY = 'muscle_strength';

    public const PAIN_ASSESSMENT_NAME = 'Pain Assessment';

    public const INSPECTION_PALPATION_NAME = 'Inspection & Palpation';

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return [
            self::ROM_NAME,
            self::STRENGTH_NAME,
            self::PAIN_ASSESSMENT_NAME,
            self::INSPECTION_PALPATION_NAME,
        ];
    }

    /**
     * @param  iterable<int, FormEntry>  $formEntries
     */
    public static function isCompleted(iterable $formEntries): bool
    {
        return collect($formEntries)
            ->filter(static fn (FormEntry $entry): bool => $entry->isActive()
                && in_array($entry->template?->name, self::names(), true))
            ->contains(static fn (FormEntry $entry): bool => $entry->filled_at !== null);
    }

    /**
     * Collapse the case's form entries for these templates into the
     * same field shape the retired InjuryPhysicalAssessment row exposed, so
     * export views need only rename their data source, not their markup.
     *
     * @param  iterable<int, FormEntry>  $formEntries
     * @return array{
     *     pain_level: string|null,
     *     inspection: string|null,
     *     palpation: string|null,
     *     medications_for_problem: string|null,
     *     functional_limitations: string|null,
     *     sensory_motor_reflexes: string|null,
     *     ergo_gait: string|null,
     *     rom_strength_recorded: bool,
     *     has_any_data: bool,
     * }
     */
    public static function summarize(iterable $formEntries): array
    {
        $result = [
            'pain_level' => null,
            'inspection' => null,
            'palpation' => null,
            'medications_for_problem' => null,
            'functional_limitations' => null,
            'sensory_motor_reflexes' => null,
            'ergo_gait' => null,
            'rom_strength_recorded' => false,
            'has_any_data' => false,
        ];

        /** @var Collection<int, FormEntry> $entries */
        $entries = collect($formEntries)
            ->filter(static fn (FormEntry $entry): bool => $entry->isActive()
                && in_array($entry->template?->name, self::names(), true));

        $painAnswerKeys = [
            'pain_level' => 'pain_level',
            'medications_for_problem' => 'medications_for_problem',
            'functional_limitations' => 'functional_limitations',
            'sensory_motor_reflexes' => 'sensory_motor_reflexes',
            'ergo_gait' => 'ergo_gait',
        ];

        $service = app(FormEntryService::class);

        foreach ($entries as $entry) {
            $templateName = $entry->template?->name;

            if ($templateName === self::PAIN_ASSESSMENT_NAME) {
                foreach ($entry->answers as $answer) {
                    $fieldKey = $answer->templateField?->field_key;
                    $value = trim((string) $answer->value);

                    if ($fieldKey !== null && isset($painAnswerKeys[$fieldKey]) && $value !== '') {
                        $result[$painAnswerKeys[$fieldKey]] = $value;
                    }
                }
            }

            if ($templateName === self::INSPECTION_PALPATION_NAME) {
                foreach ($entry->answers as $answer) {
                    $fieldKey = $answer->templateField?->field_key;
                    $value = trim((string) $answer->value);

                    if ($value === '') {
                        continue;
                    }

                    if ($fieldKey === 'inspection') {
                        $result['inspection'] = $value;
                    } elseif ($fieldKey === 'palpation') {
                        $result['palpation'] = $value;
                    }
                }
            }

            if ($templateName === self::ROM_NAME || $templateName === self::STRENGTH_NAME) {
                foreach ($entry->answers as $answer) {
                    if ($answer->templateField?->type !== 'grid') {
                        continue;
                    }

                    if ($service->decodeGridValue((string) $answer->value) !== []) {
                        $result['rom_strength_recorded'] = true;
                    }
                }
            }
        }

        $result['has_any_data'] = $result['pain_level'] !== null
            || $result['inspection'] !== null
            || $result['palpation'] !== null
            || $result['medications_for_problem'] !== null
            || $result['functional_limitations'] !== null
            || $result['sensory_motor_reflexes'] !== null
            || $result['ergo_gait'] !== null
            || $result['rom_strength_recorded'];

        return $result;
    }
}
