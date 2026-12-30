<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Support;

use App\Domains\Injuries\Enums\CaseSeverity;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryLifestyle;
use App\Domains\Injuries\Models\InjuryPsychological;
use App\Domains\Injuries\Models\PainPoint;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Enums\Gender;
use Carbon\Carbon;

/**
 * What the ICF chart can prefill from the case and its patient: every field that already holds a value, under the
 * box it fits. The chart only copies these values when the therapist ticks them; nothing links back to the field.
 *
 * Values are as stored. A few are not free text, and the page words them in the viewer's language:
 * - `pain_map`: the highest severity of the case's pain points (mild / moderate / severe), `count` the points;
 * - `age`: years; `gender`: male / female (Gender);
 * - `marital_status`, `educational_level`: the stored choice (single, University…).
 */
final class IcfPrefillSources
{
    /** The box of every source, in the order the page lists them. */
    public const BOX_OF = [
        'diagnose' => 'health_condition',
        'referral_diagnosis' => 'health_condition',
        'injury_type' => 'health_condition',
        'body_area' => 'health_condition',
        'cause' => 'health_condition',
        'past_medical_history' => 'health_condition',
        'chief_complaint' => 'body',
        'pain_map' => 'body',
        'activities_personal' => 'activities',
        'activities_work' => 'participation',
        'activities_leisure' => 'participation',
        'profession' => 'participation',
        'workplace' => 'participation',
        'activities_devices' => 'environmental',
        'marital_status' => 'environmental',
        'nb_children' => 'environmental',
        'insurance_provider' => 'environmental',
        'age' => 'personal',
        'gender' => 'personal',
        'educational_level' => 'personal',
        'physical_activities_level' => 'personal',
        'work_type' => 'personal',
        'sleep_quality' => 'personal',
        'diet_quality' => 'personal',
        'smoking' => 'personal',
        'alcohol' => 'personal',
        'stress_level' => 'personal',
        'motivation_level' => 'personal',
        'mental_barriers' => 'personal',
        'compliance_level' => 'personal',
    ];

    public static function known(mixed $key): bool
    {
        return is_string($key) && array_key_exists($key, self::BOX_OF);
    }

    /**
     * The filled sources of a case, in BOX_OF order. The case's latest lifestyle and psychological records are read.
     *
     * @return list<array{key: string, box: string, value: string, count: int|null}>
     */
    public static function forCase(Injury $case): array
    {
        $case->loadMissing(['painPoints', 'lifestyles', 'psychologicalRecords']);
        $patient = $case->patient;
        if ($patient instanceof Patient) {
            $patient->loadMissing('user');
        }
        $user = $patient?->user;
        /** @var InjuryLifestyle|null $lifestyle */
        $lifestyle = $case->lifestyles->sortByDesc('id')->first();
        /** @var InjuryPsychological|null $psychological */
        $psychological = $case->psychologicalRecords->sortByDesc('id')->first();
        $points = $case->painPoints;
        $children = $patient?->nb_children;

        $values = [
            'diagnose' => $case->diagnose,
            'referral_diagnosis' => $case->referral_diagnosis,
            'injury_type' => $case->injury_type,
            'body_area' => $case->body_area,
            'cause' => $case->cause,
            'past_medical_history' => $case->past_medical_history,
            'chief_complaint' => $case->chief_complaint,
            'pain_map' => self::highestSeverity($points->all()),
            'activities_personal' => $case->activities_personal,
            'activities_work' => $case->activities_work,
            'activities_leisure' => $case->activities_leisure,
            'profession' => $patient?->profession,
            'workplace' => $patient?->workplace,
            'activities_devices' => $case->activities_devices,
            'marital_status' => $patient?->marital_status,
            'nb_children' => $children !== null && (int) $children > 0 ? (string) $children : null,
            'insurance_provider' => $patient?->insurance_provider,
            'age' => $user?->date_of_birth ? (string) Carbon::parse($user->date_of_birth)->age : null,
            'gender' => Gender::tryFromLoose($user?->gender)?->value,
            'educational_level' => $patient?->educational_level,
            'physical_activities_level' => $lifestyle?->physical_activities_level,
            'work_type' => $lifestyle?->work_type,
            'sleep_quality' => $lifestyle?->sleep_quality,
            'diet_quality' => $lifestyle?->diet_quality,
            'smoking' => $lifestyle?->smoking,
            'alcohol' => $lifestyle?->alcohol,
            'stress_level' => $psychological?->stress_level,
            'motivation_level' => $psychological?->motivation_level,
            'mental_barriers' => $psychological?->mental_barriers,
            'compliance_level' => $psychological?->compliance_level,
        ];

        $sources = [];
        foreach (self::BOX_OF as $key => $box) {
            $value = $values[$key] ?? null;
            $value = is_scalar($value) ? trim((string) $value) : '';
            if ($value === '') {
                continue;
            }
            $sources[] = [
                'key' => $key,
                'box' => $box,
                'value' => $value,
                'count' => $key === 'pain_map' ? $points->count() : null,
            ];
        }

        return $sources;
    }

    /**
     * The worst severity among pain points, or null for none (an unknown severity counts as none).
     *
     * @param  array<array-key, PainPoint>  $points
     */
    public static function highestSeverity(array $points): ?string
    {
        $order = CaseSeverity::values(); // mild, moderate, severe
        $highest = -1;
        foreach ($points as $point) {
            $severity = CaseSeverity::tryFromLoose((string) $point->severity);
            if ($severity !== null) {
                $highest = max($highest, (int) array_search($severity->value, $order, true));
            }
        }

        return $highest >= 0 ? $order[$highest] : null;
    }
}
