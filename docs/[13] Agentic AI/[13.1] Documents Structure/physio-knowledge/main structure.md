# Physio Knowledge Document Structure

A structured knowledge base enables your AI to efficiently organize, retrieve, and apply physiotherapy expertise for clinical reasoning and care planning. Keep documents inside this folder tree. Use the templates below so each file stays complete and easy to retrieve.

**Use now:** the simplified tree at `physio-knowledge/` (12 general folders only). Exact starter files: `simplified-architecture.md`. Split into the full tree later, when you have enough detail.

---

## Simplified tree (use now)

```
physio-knowledge/
├── 01_conditions/
├── 02_assessments/
├── 03_treatment_approaches/
├── 04_rehabilitation/
├── 05_exercises/
├── 06_clinical_guidelines/
├── 07_red_flags_and_precautions/
├── 08_anatomy_and_biomechanics/
├── 09_patient_education/
├── 10_clinical_reasoning/
├── 11_outcome_measures/
└── 12_theralink_knowledge/
```

Put general notes in the matching top-level folder. Do not create body-region or specialty subfolders yet.

---

## Target folder tree (later)

```
physio-knowledge/
│
├── 01_conditions/
│   ├── musculoskeletal/
│   │   ├── spine/
│   │   ├── shoulder/
│   │   ├── elbow/
│   │   ├── wrist-hand/
│   │   ├── hip/
│   │   ├── knee/
│   │   ├── ankle-foot/
│   │   └── other/
│   │
│   ├── neurological/
│   ├── cardiopulmonary/
│   ├── pediatric/
│   ├── geriatric/
│   ├── sports/
│   ├── post-operative/
│   ├── rheumatological/
│   ├── vestibular/
│   ├── pelvic-health/
│   └── chronic-pain/
│
├── 02_assessments/
│   ├── general/
│   ├── musculoskeletal/
│   │   ├── spine/
│   │   ├── shoulder/
│   │   ├── elbow/
│   │   ├── wrist-hand/
│   │   ├── hip/
│   │   ├── knee/
│   │   └── ankle-foot/
│   ├── neurological/
│   ├── cardiopulmonary/
│   ├── pediatric/
│   ├── vestibular/
│   └── functional/
│
├── 03_treatment_approaches/
│   ├── exercise-therapy/
│   ├── manual-therapy/
│   ├── mobility/
│   ├── strengthening/
│   ├── motor-control/
│   ├── balance/
│   ├── pain-management/
│   ├── neurological-rehabilitation/
│   └── other/
│
├── 04_rehabilitation/
│   ├── musculoskeletal/
│   ├── neurological/
│   ├── sports/
│   ├── post-operative/
│   ├── cardiopulmonary/
│   └── other/
│
├── 05_exercises/
│   ├── strengthening/
│   ├── mobility/
│   ├── stretching/
│   ├── balance/
│   ├── motor-control/
│   ├── aerobic/
│   ├── neurological/
│   └── functional/
│
├── 06_clinical_guidelines/
│   ├── musculoskeletal/
│   ├── neurological/
│   ├── cardiopulmonary/
│   ├── pediatric/
│   ├── sports/
│   └── post-operative/
│
├── 07_red_flags_and_precautions/
│   ├── general/
│   ├── musculoskeletal/
│   ├── neurological/
│   ├── cardiopulmonary/
│   └── post-operative/
│
├── 08_anatomy_and_biomechanics/
│   ├── anatomy/
│   │   ├── spine/
│   │   ├── upper-limb/
│   │   ├── lower-limb/
│   │   └── other/
│   └── biomechanics/
│
├── 09_patient_education/
│   ├── pain/
│   ├── exercise/
│   ├── activity/
│   ├── self-management/
│   └── condition-specific/
│
├── 10_clinical_reasoning/
│   ├── assessment-reasoning.md
│   ├── differential-considerations.md
│   ├── treatment-selection.md
│   ├── progression.md
│   └── reassessment.md
│
├── 11_outcome_measures/
│   ├── pain/
│   ├── function/
│   ├── disability/
│   ├── mobility/
│   ├── strength/
│   └── quality-of-life/
│
└── 12_theralink_knowledge/
    ├── treatment-planning/
    ├── clinical-rules/
    ├── protocols/
    └── ai-rules/
```

---

## 01. Conditions

*Comprehensive profiles of specific physiotherapy conditions.*

- **Definition:** Concise explanation of the condition.
- **Common Causes:** Main etiologies and risk factors.
- **Symptoms & Signs:** Typical findings on history and exam.
- **Typical Patient Presentation:** Demographics, onset, and context.
- **Assessment:** Key tests and measures used for diagnosis and monitoring.
- **Differential Considerations:** Alternative diagnoses to consider or rule out.
- **Treatment Principles:** Foundational management concepts.
- **Rehabilitation / Progression:** Staged recovery guidance; milestones.
- **Red Flags:** Warning signs requiring caution or referral.
- **References:** High-quality sources (cite guideline, review, etc).

---

## 02. Assessments

*Details on specific assessment tools and tests.*

- **Assessment Name:** Standard test or measure title.
- **Purpose:** What the assessment evaluates.
- **Indications:** When and why to use it.
- **Procedure:** Step-by-step instructions; key nuances.
- **Measured Parameters:** What data or signs are captured.
- **Result Interpretation:** How to understand findings.
- **Limitations:** Common pitfalls, contraindications, or scenarios of poor reliability.
- **Related Conditions:** Pathologies or symptoms commonly identified.
- **References:** Guidelines, systematic reviews, evidence base.

---

## 03. Treatment Approaches

*Rationale, methods, and application criteria for therapy techniques.*

- **Treatment Name:** Technique or intervention name.
- **Purpose:** Intended therapeutic outcome.
- **Indications:** Patient profiles/scenarios where beneficial.
- **Contraindications / Cautions:** Situations where it’s unsafe or unhelpful.
- **Principles:** Core concepts for safe/effective application.
- **Application:** Practical steps / clinical workflow.
- **Progression:** Adapting or intensifying intervention over time.
- **Expected Outcomes:** Typical benefits, timelines, or benchmarks.
- **References:** Evidence, consensus, or clinical standards.

---

## 04. Rehabilitation

*Structured, condition-specific phased recovery protocols.*

- **Condition / Injury:** What protocol targets.
- **Rehabilitation Goals:** Overarching aims per episode or stage.
- **Phase 1~4:** Defined stages (with objectives, interventions, and transition criteria for each).
- **Progression Criteria:** What triggers lifting restrictions or advancing rehab.
- **Regression / Modification Criteria:** When to slow, adapt, or return to prior stages.
- **Reassessment:** Timing/method for periodic evaluation.
- **References:** Protocol sources, best-practice guidelines.

---

## 05. Exercises

*Individual exercise entries used in programs and home plans.*

- **Exercise Name:** Standard title.
- **Purpose:** Intended effect (strength, mobility, control, etc).
- **Indications:** When to prescribe it.
- **Contraindications / Cautions:** When to avoid or modify.
- **Setup / Position:** Starting posture and equipment.
- **Execution:** Step-by-step movement cues.
- **Dosage:** Sets, reps, hold time, frequency.
- **Progression / Regression:** How to make it harder or easier.
- **Common Errors:** Faults to watch for.
- **References:** Source or evidence if applicable.

---

## 06. Clinical Guidelines

*Evidence-based care standards and consensus statements.*

- **Condition / Topic:** Clinical focus area.
- **Organization Issuing Guideline:** Source body (e.g., APTA, NICE).
- **Recommendations:** Summary of advised practices.
- **Recommended Assessments:** Endorsed evaluation methods.
- **Recommended Treatments:** Core management techniques.
- **Recommendations Against:** Explicitly discouraged practices.
- **Evidence Strength / Quality:** GRADE, etc., if provided.
- **Publication / Review Date:** Currency of guidance.
- **Reference:** Link or citation.

---

## 07. Red Flags and Precautions

*Critical warning signs for early detection of emergencies or complications.*

- **Red Flag Name:** Specific sign, symptom, or scenario.
- **Significance:** Why it demands caution or action.
- **Associated Conditions:** Diseases/disorders suggested.
- **Recommended Therapist Actions:** Referral, escalation, do-not-treat, etc.
- **Urgency / Escalation Guide:** Timeline and response expectations.
- **References:** Source for identification and action.

---

## 08. Anatomy and Biomechanics

*Region-specific structure and movement knowledge that supports assessment and treatment.*

- **Region / Topic:** Anatomical area or movement pattern.
- **Key Structures:** Bones, joints, muscles, nerves, or tissues involved.
- **Function:** What those structures do in normal movement.
- **Biomechanics:** Typical kinematics/kinetics and load patterns.
- **Clinical Relevance:** How this changes assessment, treatment, or precautions.
- **References:** Anatomy/biomechanics sources.

---

## 09. Patient Education

*Plain-language teaching points for patients.*

- **Topic:** What the patient needs to understand.
- **Key Messages:** Short, clear points to communicate.
- **Why It Matters:** How this supports recovery or safety.
- **What To Do / Avoid:** Practical daily guidance.
- **When To Contact The Therapist:** Warning signs or follow-up cues.
- **References:** Education source if applicable.

---

## 10. Clinical Reasoning

*How the AI should think through assessment, selection, and progression.*

Use the fixed files in this folder:

- `assessment-reasoning.md`
- `differential-considerations.md`
- `treatment-selection.md`
- `progression.md`
- `reassessment.md`

Each file should cover:

- **Purpose:** What this reasoning step decides.
- **Required Inputs:** History, tests, red flags, goals.
- **Decision Points:** What to weigh and in what order.
- **Common Pitfalls:** Errors to avoid.
- **Output:** What the AI should conclude or recommend next.

---

## 11. Outcome Measures

*Standard scores and scales used to track change.*

- **Measure Name:** Official title and abbreviation.
- **Domain:** Pain, function, disability, mobility, strength, or quality of life.
- **Purpose:** What the score captures.
- **Scoring:** How it is calculated and interpreted.
- **MCID / Cut-offs:** Meaningful change or thresholds if known.
- **Limitations:** When the measure is a poor fit.
- **Related Conditions:** Typical use cases.
- **References:** Validation or guideline source.

---

## 12. TheraLink Knowledge

*Proprietary clinical rules, best practices, and workflow optimizations unique to your system.*

- **Rule / Principle:** Defined knowledge point or algorithm.
- **Clinical Context:** When and to whom it applies.
- **Required Patient Information:** Essential inputs.
- **Recommended Action:** What TheraLink should do or suggest.
- **Exceptions:** Cases where the rule does *not* apply.
- **Approval / Source:** Therapist review/endorsement.
- **Version / Date:** Track origin/updates.

Place files under:

- `treatment-planning/`
- `clinical-rules/`
- `protocols/`
- `ai-rules/`

---

**Recommended Sources for Curation:**

- *Physiopedia:* Comprehensive condition, assessment, and treatment descriptions.
- *Physiotutors:* Detailed clinical tests, video demonstrations, applied techniques.
- *PubMed:* Peer-reviewed research, systematic reviews.
- *Official Guidelines:* Professional society and health authority standards.
- *Internal Expert Review:* Knowledge, rules, and protocols validated by your physiotherapist team for TheraLink.

> **Tip:** Always structure documents within each knowledge category according to these templates for maximal clarity, searchability, and reliable AI processing. Update references and protocol details regularly to remain evidence-based and current.
