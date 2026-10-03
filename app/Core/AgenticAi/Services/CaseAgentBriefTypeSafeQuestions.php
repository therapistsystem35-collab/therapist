<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

/**
 * Question wording and thresholds for case-brief TypeSafe (Jev) calls.
 * Keep these in one place for review and tuning.
 */
final class CaseAgentBriefTypeSafeQuestions
{
    public const DOC_NEED_THRESHOLD = 0.55;

    public const QUALITY_GATE_THRESHOLD = 0.55;

    public const MAX_TOTAL_DOCUMENTS = 6;

    /**
     * Optional knowledge tools and when they are justified for the clinic card.
     *
     * @return array<string, string>
     */
    public static function optionalToolCriteria(): array
    {
        return [
            'get_doc_01_conditions_general' => 'Named or suspected condition, injury type, diagnosis, or body area that REQUEST 2 must explain.',
            'get_doc_02_assessments_general' => 'Findings exist, or REQUEST 2 must say what to assess next.',
            'get_doc_03_treatment_approaches_general' => 'Therapist needs a plan, options, or what to do in clinic.',
            'get_doc_04_rehabilitation_general' => 'Onset date, post-op, phases, or return to work/sport/daily life.',
            'get_doc_05_exercises_general' => 'REQUEST 2 will recommend exercises or a HEP.',
            'get_doc_06_clinical_guidelines_general' => 'REQUEST 2 will make guideline-style recommendations.',
            'get_doc_08_anatomy_and_biomechanics_general' => 'Body area is known and load/chain/exercise mechanics matter.',
            'get_doc_09_patient_education_general' => 'REQUEST 2 must include what to tell the patient (folded into Plan, not a Say card).',
            'get_doc_10_differential_considerations' => 'Mixed or unclear picture; must-not-miss vs likely needs weighing.',
            'get_doc_10_treatment_selection' => 'REQUEST 2 must choose interventions from findings and goals.',
            'get_doc_10_progression' => 'Existing plan/phase/dose or return-to-activity to progress or regress.',
            'get_doc_10_reassessment' => 'Follow-up, session history, or scores exist; or what to recheck is needed.',
            'get_doc_11_outcome_measures_general' => 'Pick, baseline, or interpret a score, or previous scores exist.',
            'get_doc_12_treatment_planning' => 'REQUEST 2 drafts a TheraLink-shaped proposed plan.',
            'get_doc_12_protocols' => 'A signed clinic pathway likely applies. Do not invent protocols.',
        ];
    }

    /**
     * @return array{type: string, instructions: string, criteria: array{true: string, false: string}}
     */
    public static function optionalToolNoul(string $toolName, string $when): array
    {
        return [
            'type' => 'noul',
            'instructions' => 'Is knowledge document '.$toolName.' needed for this physiotherapy clinic card? When to attach: '.$when,
            'criteria' => [
                'true' => 'This case clearly justifies attaching that document for REQUEST 2.',
                'false' => 'The document is not justified by this case; skip it.',
            ],
        ];
    }

    /**
     * @return array{type: string, instructions: string, criteria: array{true: string, false: string}}
     */
    public static function seriousPathologyNoul(): array
    {
        return [
            'type' => 'noul',
            'instructions' => 'Do the case facts suggest serious or urgent pathology (bladder/bowel/saddle, progressive major weakness, systemic illness with spinal pain, or similar red flags)?',
            'criteria' => [
                'true' => 'Serious or urgent pathology is suggested by the recorded facts.',
                'false' => 'No serious pathology signal in the recorded facts.',
            ],
        ];
    }

    /**
     * @return array{type: string, instructions: string, criteria: array{true: string, false: string}}
     */
    public static function qualityGateNoul(): array
    {
        return [
            'type' => 'noul',
            'instructions' => 'Is this a usable bilingual physiotherapy clinic card with EN and AR sections covering Do now, Picture, Plan, Gaps, and Call (or Arabic equivalents), without a patient-script Say card?',
            'criteria' => [
                'true' => 'Therapist can use it in clinic; both languages and the five cards are present enough.',
                'false' => 'Empty, missing languages/cards, or not a clinic card.',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function sectionSlotCriteria(): array
    {
        return [
            'en_do_now' => 'English Do now / safety and today actions card',
            'en_picture' => 'English Picture / working idea card',
            'en_plan' => 'English Plan card',
            'en_gaps' => 'English Gaps card',
            'en_call' => 'English Call / decision card',
            'ar_do_now' => 'Arabic افعل الآن card',
            'ar_picture' => 'Arabic الصورة card',
            'ar_plan' => 'Arabic الخطة card',
            'ar_gaps' => 'Arabic النواقص card',
            'ar_call' => 'Arabic القرار card',
            'noise' => 'Locale marker, title, Say/قل للمريض script, or unrelated text',
        ];
    }

    /**
     * @return array{type: string, instructions: string, criteria: array<string, string>}
     */
    public static function sectionSlotChoice(string $blockId): array
    {
        return [
            'type' => 'choice',
            'instructions' => 'Which clinic-card slot does block '.$blockId.' belong to?',
            'criteria' => self::sectionSlotCriteria(),
        ];
    }
}
