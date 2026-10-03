<?php

declare(strict_types=1);

/**
 * Agentic AI knowledge-document catalog.
 * Secrets and API endpoints stay in config/services.php.
 */
return [
    'documents' => [
        'structure_root' => 'docs/[13] Agentic AI/[13.1] Documents Structure',

        'tools' => [
            [
                'name' => 'get_doc_01_conditions_general',
                'id' => '01_conditions.general',
                'path' => 'physio-knowledge/01_conditions/general.md',
                'folder' => '01_conditions',
                'always' => false,
            ],
            [
                'name' => 'get_doc_02_assessments_general',
                'id' => '02_assessments.general',
                'path' => 'physio-knowledge/02_assessments/general.md',
                'folder' => '02_assessments',
                'always' => false,
            ],
            [
                'name' => 'get_doc_03_treatment_approaches_general',
                'id' => '03_treatment_approaches.general',
                'path' => 'physio-knowledge/03_treatment_approaches/general.md',
                'folder' => '03_treatment_approaches',
                'always' => false,
            ],
            [
                'name' => 'get_doc_04_rehabilitation_general',
                'id' => '04_rehabilitation.general',
                'path' => 'physio-knowledge/04_rehabilitation/general.md',
                'folder' => '04_rehabilitation',
                'always' => false,
            ],
            [
                'name' => 'get_doc_05_exercises_general',
                'id' => '05_exercises.general',
                'path' => 'physio-knowledge/05_exercises/general.md',
                'folder' => '05_exercises',
                'always' => false,
            ],
            [
                'name' => 'get_doc_06_clinical_guidelines_general',
                'id' => '06_clinical_guidelines.general',
                'path' => 'physio-knowledge/06_clinical_guidelines/general.md',
                'folder' => '06_clinical_guidelines',
                'always' => false,
            ],
            [
                'name' => 'get_doc_07_red_flags_and_precautions_general',
                'id' => '07_red_flags_and_precautions.general',
                'path' => 'physio-knowledge/07_red_flags_and_precautions/general.md',
                'folder' => '07_red_flags_and_precautions',
                'always' => true,
            ],
            [
                'name' => 'get_doc_08_anatomy_and_biomechanics_general',
                'id' => '08_anatomy_and_biomechanics.general',
                'path' => 'physio-knowledge/08_anatomy_and_biomechanics/general.md',
                'folder' => '08_anatomy_and_biomechanics',
                'always' => false,
            ],
            [
                'name' => 'get_doc_09_patient_education_general',
                'id' => '09_patient_education.general',
                'path' => 'physio-knowledge/09_patient_education/general.md',
                'folder' => '09_patient_education',
                'always' => false,
            ],
            [
                'name' => 'get_doc_10_assessment_reasoning',
                'id' => '10_clinical_reasoning.assessment_reasoning',
                'path' => 'physio-knowledge/10_clinical_reasoning/assessment-reasoning.md',
                'folder' => '10_clinical_reasoning',
                'always' => true,
            ],
            [
                'name' => 'get_doc_10_differential_considerations',
                'id' => '10_clinical_reasoning.differential_considerations',
                'path' => 'physio-knowledge/10_clinical_reasoning/differential-considerations.md',
                'folder' => '10_clinical_reasoning',
                'always' => false,
            ],
            [
                'name' => 'get_doc_10_treatment_selection',
                'id' => '10_clinical_reasoning.treatment_selection',
                'path' => 'physio-knowledge/10_clinical_reasoning/treatment-selection.md',
                'folder' => '10_clinical_reasoning',
                'always' => false,
            ],
            [
                'name' => 'get_doc_10_progression',
                'id' => '10_clinical_reasoning.progression',
                'path' => 'physio-knowledge/10_clinical_reasoning/progression.md',
                'folder' => '10_clinical_reasoning',
                'always' => false,
            ],
            [
                'name' => 'get_doc_10_reassessment',
                'id' => '10_clinical_reasoning.reassessment',
                'path' => 'physio-knowledge/10_clinical_reasoning/reassessment.md',
                'folder' => '10_clinical_reasoning',
                'always' => false,
            ],
            [
                'name' => 'get_doc_11_outcome_measures_general',
                'id' => '11_outcome_measures.general',
                'path' => 'physio-knowledge/11_outcome_measures/general.md',
                'folder' => '11_outcome_measures',
                'always' => false,
            ],
            [
                'name' => 'get_doc_12_treatment_planning',
                'id' => '12_theralink_knowledge.treatment_planning',
                'path' => 'physio-knowledge/12_theralink_knowledge/treatment-planning.md',
                'folder' => '12_theralink_knowledge',
                'always' => false,
            ],
            [
                'name' => 'get_doc_12_clinical_rules',
                'id' => '12_theralink_knowledge.clinical_rules',
                'path' => 'physio-knowledge/12_theralink_knowledge/clinical-rules.md',
                'folder' => '12_theralink_knowledge',
                'always' => true,
            ],
            [
                'name' => 'get_doc_12_protocols',
                'id' => '12_theralink_knowledge.protocols',
                'path' => 'physio-knowledge/12_theralink_knowledge/protocols.md',
                'folder' => '12_theralink_knowledge',
                'always' => false,
            ],
            [
                'name' => 'get_doc_12_ai_rules',
                'id' => '12_theralink_knowledge.ai_rules',
                'path' => 'physio-knowledge/12_theralink_knowledge/ai-rules.md',
                'folder' => '12_theralink_knowledge',
                'always' => true,
            ],
        ],
    ],
];
