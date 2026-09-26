# Simplified Physio Knowledge — Required Files

Use this now. One layer of folders only. Create **exactly these files**. Do not add body-region or specialty subfolders yet.

Path: `docs/[13] Agentic AI/[13.1] Documents Structure/physio-knowledge/`

When a folder is ready to grow, add more `kebab-case.md` files in the **same** folder. Move them into the full tree later.

---

## Tree with required files

```
physio-knowledge/
├── 01_conditions/
│   └── general.md
├── 02_assessments/
│   └── general.md
├── 03_treatment_approaches/
│   └── general.md
├── 04_rehabilitation/
│   └── general.md
├── 05_exercises/
│   └── general.md
├── 06_clinical_guidelines/
│   └── general.md
├── 07_red_flags_and_precautions/
│   └── general.md
├── 08_anatomy_and_biomechanics/
│   └── general.md
├── 09_patient_education/
│   └── general.md
├── 10_clinical_reasoning/
│   ├── assessment-reasoning.md
│   ├── differential-considerations.md
│   ├── treatment-selection.md
│   ├── progression.md
│   └── reassessment.md
├── 11_outcome_measures/
│   └── general.md
└── 12_theralink_knowledge/
    ├── treatment-planning.md
    ├── clinical-rules.md
    ├── protocols.md
    └── ai-rules.md
```

**19 files total.** That is the starter set.

---

## 01_conditions/

| File | What to put in it |
|---|---|
| `general.md` | Broad condition notes you already know. Several conditions can live in this one file for now. |

**Headings in the file:**

- Definition
- Common causes
- Symptoms and signs
- Typical presentation
- Assessment
- Treatment principles
- Red flags
- References

**Later extras (optional):** `acl-reconstruction.md`, `stroke.md` — still in this folder, not in `knee/` yet.

---

## 02_assessments/

| File | What to put in it |
|---|---|
| `general.md` | The tests and measures you use most. Several tests in one file is fine. |

**Headings in the file:**

- Assessment name
- Purpose
- Indications
- Procedure
- What it measures
- How to read the result
- Limitations
- Related conditions
- References

---

## 03_treatment_approaches/

| File | What to put in it |
|---|---|
| `general.md` | How you treat in general (exercise, manual therapy, pain, etc.). |

**Headings in the file:**

- Treatment name
- Purpose
- Indications
- Contraindications / cautions
- Principles
- How to apply
- Progression
- Expected outcomes
- References

---

## 04_rehabilitation/

| File | What to put in it |
|---|---|
| `general.md` | Simple phased rehab (early / mid / late). Not a full protocol library yet. |

**Headings in the file:**

- Condition / injury
- Goals
- Phase 1
- Phase 2
- Phase 3
- When to progress
- When to regress
- Reassessment
- References

---

## 05_exercises/

| File | What to put in it |
|---|---|
| `general.md` | Core exercises you prescribe often. |

**Headings in the file:**

- Exercise name
- Purpose
- Indications
- Contraindications / cautions
- Setup
- Execution
- Dosage
- Easier / harder
- Common errors
- References

---

## 06_clinical_guidelines/

| File | What to put in it |
|---|---|
| `general.md` | Short summaries of guidelines you trust. One section per guideline is enough. |

**Headings in the file:**

- Topic
- Issuing organization
- Key recommendations
- Recommended assessments
- Recommended treatments
- What to avoid
- Date / source

---

## 07_red_flags_and_precautions/

| File | What to put in it |
|---|---|
| `general.md` | Must-not-miss signs and what the therapist / AI should do. |

**Headings in the file:**

- Red flag name
- Why it matters
- Associated conditions
- What to do
- How urgent
- References

---

## 08_anatomy_and_biomechanics/

| File | What to put in it |
|---|---|
| `general.md` | Only the anatomy/movement points you need for clinical decisions. |

**Headings in the file:**

- Region / topic
- Key structures
- Function
- Biomechanics
- Clinical relevance
- References

---

## 09_patient_education/

| File | What to put in it |
|---|---|
| `general.md` | Plain-language points you repeat to patients. |

**Headings in the file:**

- Topic
- Key messages
- Why it matters
- What to do / avoid
- When to contact the therapist
- References

---

## 10_clinical_reasoning/

Create **all five**. These are how the AI thinks, not clinical content dumps.

| File | What to put in it |
|---|---|
| `assessment-reasoning.md` | What to collect first and how to choose tests. |
| `differential-considerations.md` | How to weigh likely vs must-not-miss problems. |
| `treatment-selection.md` | How to pick an approach from the findings. |
| `progression.md` | How to make a plan harder or easier. |
| `reassessment.md` | When and how to check if the plan is working. |

**Headings in each file:**

- Purpose
- Required inputs
- Decision points
- Common pitfalls
- Output (what to conclude or do next)

---

## 11_outcome_measures/

| File | What to put in it |
|---|---|
| `general.md` | The scores/scales you actually use (pain, function, disability, etc.). |

**Headings in the file:**

- Measure name
- Domain
- Purpose
- Scoring
- Meaningful change / cut-offs
- Limitations
- Related conditions
- References

---

## 12_theralink_knowledge/

Create **all four**. These are your product rules, not textbook physio.

| File | What to put in it |
|---|---|
| `treatment-planning.md` | How TheraLink should build or suggest a plan. |
| `clinical-rules.md` | Hard rules (never do X if Y). |
| `protocols.md` | Your clinic / product workflows. |
| `ai-rules.md` | How the AI must speak, cite, escalate, and stay in scope. |

**Headings in each file:**

- Rule / principle
- Clinical context
- Required patient information
- Recommended action
- Exceptions
- Approval / source
- Version / date

---

## Checklist

Create these 19 files, then stop:

- [ ] `01_conditions/general.md`
- [ ] `02_assessments/general.md`
- [ ] `03_treatment_approaches/general.md`
- [ ] `04_rehabilitation/general.md`
- [ ] `05_exercises/general.md`
- [ ] `06_clinical_guidelines/general.md`
- [ ] `07_red_flags_and_precautions/general.md`
- [ ] `08_anatomy_and_biomechanics/general.md`
- [ ] `09_patient_education/general.md`
- [ ] `10_clinical_reasoning/assessment-reasoning.md`
- [ ] `10_clinical_reasoning/differential-considerations.md`
- [ ] `10_clinical_reasoning/treatment-selection.md`
- [ ] `10_clinical_reasoning/progression.md`
- [ ] `10_clinical_reasoning/reassessment.md`
- [ ] `11_outcome_measures/general.md`
- [ ] `12_theralink_knowledge/treatment-planning.md`
- [ ] `12_theralink_knowledge/clinical-rules.md`
- [ ] `12_theralink_knowledge/protocols.md`
- [ ] `12_theralink_knowledge/ai-rules.md`

Empty sections are fine. Fill what you know; leave the rest blank until later.

Full target tree and long templates: `main structure.md`.
