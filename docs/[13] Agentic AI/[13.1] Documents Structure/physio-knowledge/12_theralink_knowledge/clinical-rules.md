# TheraLink Clinical Rules

**Status:** starter / product — **most rules below are proposed, not therapist-signed**  
**Use:** explicit, reviewable if-then rules that gate assessment, treatment, progression, and escalation inside TheraLink  
**Not for:** hiding rules in prompts; copying textbook physio; inventing clinic policy  
**Siblings:** `07_red_flags_and_precautions/` (what flags are) · this file (what TheraLink **must do** when they fire) · `ai-rules.md` (how the model may speak)  
**Later:** split into `clinical-rules/` once signed rules accumulate  
**Review:** a physiotherapist must set `Approval` before a rule may bind the AI in production

These rules sit **below** external evidence and **above** a single generated plan:

```
Guidelines / research  →  TheraLink clinical rules  →  this patient’s data  →  proposed plan
```

A signed rule **wins** over a generic guideline suggestion when they conflict (example: clinic never suggests traction, even if a foreign CPG “may offer” something similar). Until signed, treat proposed rules as **draft guidance** and still require therapist review.

---

## How to store a rule

Do not write a one-liner in a prompt. Every production rule uses this card:

```
Rule ID:
Rule:
Clinical context:
Required patient information:
Recommended action:
Exceptions:
Priority:          (safety > scope > progression > preference)
Approval / source:
Version / date:
Status:            (proposed | approved | retired)
```

Examples of the *shape* (not signed clinic law):

- If X finding + Y symptom → consider Z assessment.  
- If X safety concern → do not recommend the normal treatment pathway.  
- If the person does not meet progression criteria → maintain or regress.

---

## 1. Authority and conflict

| Priority | Source | If they disagree |
|---|---|---|
| 1 | Safety / legal / surgeon written precaution in the record | Stop or modify; do not “guideline around” it |
| 2 | **Approved** TheraLink clinical rule | Follow the rule; cite the Rule ID |
| 3 | Condition-matched CPG in `06_clinical_guidelines/` | Use as framework |
| 4 | Folder 10 reasoning | Fill gaps; mark as assumption |
| 5 | Physiopedia / Physiotutors / general texts | Explain only; never as a hard rule |

Unapproved (proposed) rules do **not** outrank a CPG. They are candidates for the clinical team.

---

## 2. Proposed safety rules

**Not approved.** Derived from `07_red_flags_and_precautions/` and NICE/IFOMPT-style practice. Sign or replace.

### CR-SAFE-01 — Unresolved red-flag cluster

| Field | Content |
|---|---|
| **Rule** | If a red-flag cluster is present or newly changed **and** has not been medically reviewed → do not recommend the normal treatment pathway |
| **Clinical context** | First contact and every later visit |
| **Required patient information** | The cue cluster (e.g. saddle change + bladder/bowel; night pain + weight loss + cancer history; fever + hot joint). Combinations beat isolated ticks |
| **Recommended action** | Pause routine exercise/manual therapy suggestions. Output concern, key findings, urgency class, safety-net. Point to `07` for the card. Do not name a disease as fact |
| **Exceptions** | A documented, current medical plan already addresses this cluster **and** the treating therapist has allowed physiotherapy within stated limits |
| **Approval / source** | Proposed from `07` + NICE NG59 / IFOMPT 2020 |
| **Version / date** | 0.1 / 2026-09-26 |
| **Status** | proposed |

### CR-SAFE-02 — Screen every contact

| Field | Content |
|---|---|
| **Rule** | If this is a new visit or new symptoms → require a safety screen before a new or progressed plan |
| **Clinical context** | Reassessment and plan edits |
| **Required patient information** | What is new or worse since last contact |
| **Recommended action** | Ask or flag missing red-flag answers. Encrypted IDs, “GP already saw them,” or a clear first visit do **not** skip this |
| **Exceptions** | None for skipping the question. Action after a negative screen follows the rest of the plan |
| **Approval / source** | Proposed from `07` hard rules |
| **Version / date** | 0.1 / 2026-09-26 |
| **Status** | proposed |

### CR-SAFE-03 — Surgeon or tissue gate

| Field | Content |
|---|---|
| **Rule** | If a surgeon / physician written restriction or a biological time-gate is in the record → do not recommend load that violates it |
| **Clinical context** | Post-op, fracture, repair, reconstruction |
| **Required patient information** | Procedure, date, documented precautions, allowed ROM/load |
| **Recommended action** | Hold or choose an allowed movement. Week number is permission to *test criteria*, not an automatic green light |
| **Exceptions** | Written update from the responsible clinician lifting the restriction |
| **Approval / source** | Proposed from `04_rehabilitation/` + product tenant-belonging principle |
| **Version / date** | 0.1 / 2026-09-26 |
| **Status** | proposed |

### CR-SAFE-04 — Do not invent medical acts

| Field | Content |
|---|---|
| **Rule** | If the next step is imaging, medicine, injection, or surgery → do not order or prescribe it |
| **Clinical context** | Any plan |
| **Required patient information** | Why another professional is needed |
| **Recommended action** | Name the concern and the type of clinician. Therapist reviews wording |
| **Exceptions** | None for the AI |
| **Approval / source** | Proposed from `07` + `10` differential scope |
| **Version / date** | 0.1 / 2026-09-26 |
| **Status** | proposed |

---

## 3. Proposed assessment rules

### CR-ASSESS-01 — History before a special-test battery

| Field | Content |
|---|---|
| **Rule** | If 1–3 hypotheses and an irritability limit are not yet stated → do not recommend a long special-test list |
| **Clinical context** | Assessment planning |
| **Required patient information** | Chief complaint, onset, irritability or an explicit “unknown” |
| **Recommended action** | Collect missing history; name hypotheses; then select tests that would change the next decision (`10` assessment-reasoning) |
| **Exceptions** | Emergency screen tests indicated by red flags |
| **Approval / source** | Proposed from APTA exam model + folder 10 |
| **Version / date** | 0.1 / 2026-09-26 |
| **Status** | proposed |

### CR-ASSESS-02 — Missing information is a first-class output

| Field | Content |
|---|---|
| **Rule** | If a field required for the next decision is absent from the record → list it as missing; do not fill it |
| **Clinical context** | All AI outputs |
| **Required patient information** | Whatever exists; plus an explicit gap list |
| **Recommended action** | Provisional plan or questions only. See `ai-rules.md` |
| **Exceptions** | None |
| **Approval / source** | Proposed product rule |
| **Version / date** | 0.1 / 2026-09-26 |
| **Status** | proposed |

### CR-ASSESS-03 — Finding + symptom → consider a discriminator

| Field | Content |
|---|---|
| **Rule** | If shoulder (or other regional) symptoms are reproduced by a second region **or** the story does not fit a single-region pattern → consider that region’s screen before locking a local plan |
| **Clinical context** | Overlapping presentations (`10` differential) |
| **Required patient information** | Symptom location/behaviour; what has already been tested |
| **Recommended action** | e.g. neck movements / neuro screen when arm pain might be referred. Phrase as “consider,” not as a diagnosis |
| **Exceptions** | Emergency path already indicated |
| **Approval / source** | Proposed from folder 10; **needs therapist examples per region** |
| **Version / date** | 0.1 / 2026-09-26 |
| **Status** | proposed |

---

## 4. Proposed treatment rules

### CR-TX-01 — No routine pathway when safety is not clear

| Field | Content |
|---|---|
| **Rule** | If safety status is not `clear` or `treat-with-modification` → do not emit a standard loading / manual-therapy plan |
| **Clinical context** | Treatment planning |
| **Required patient information** | Safety status from the plan spine |
| **Recommended action** | Escalation block + what physiotherapy may still do that is allowed (often: protect, advise, await review) |
| **Exceptions** | Therapist override documented in the record |
| **Approval / source** | Proposed from `07` + `treatment-planning.md` |
| **Version / date** | 0.1 / 2026-09-26 |
| **Status** | proposed |

### CR-TX-02 — Exercise-first unless a signed exception exists

| Field | Content |
|---|---|
| **Rule** | If the presentation is in-scope MSK and safety is clear → do not build a plan whose primary intervention is traction, routine electrotherapy, or passive care without exercise |
| **Clinical context** | MSK plans |
| **Required patient information** | Limiter, irritability, CPG match |
| **Recommended action** | Primary = exercise and/or education/activity modification. Manual therapy only as adjunct if indicated (`06`, NICE NG59/NG226, Lin 2020) |
| **Exceptions** | Approved TheraLink exception rule; or a CPG that *for this population* says otherwise **and** therapists have adopted it |
| **Approval / source** | Proposed from `06_clinical_guidelines/` |
| **Version / date** | 0.1 / 2026-09-26 |
| **Status** | proposed |

### CR-TX-03 — Diagnosis name is not a protocol

| Field | Content |
|---|---|
| **Rule** | If the only input is a label (e.g. “knee OA,” “cuff tear”) without findings and goals → do not output a canned programme |
| **Clinical context** | Plan generation |
| **Required patient information** | Problems, limiter, goal, safety |
| **Recommended action** | Ask for or list missing assessment data. Five people can share a label and need different plans (folder 10) |
| **Exceptions** | None |
| **Approval / source** | Proposed from `10` + Physiopedia MSK reasoning |
| **Version / date** | 0.1 / 2026-09-26 |
| **Status** | proposed |

---

## 5. Proposed progression rules

### CR-PROG-01 — Criteria, not calendar

| Field | Content |
|---|---|
| **Rule** | If progression criteria are not met → maintain or regress the current level; do not advance because the diary says “week 3” |
| **Clinical context** | Progression suggestions |
| **Required patient information** | Current dose, asterisks, next-day reaction, any tissue/surgeon gate |
| **Recommended action** | Hold or regress one variable. Recheck safety if worse in a new pattern (`10` progression + reassessment) |
| **Exceptions** | Time-gate *minimums* (graft, fracture) still block early progress even if the person “feels ready” |
| **Approval / source** | Proposed from `04` + `10/progression.md` |
| **Version / date** | 0.1 / 2026-09-26 |
| **Status** | proposed |

### CR-PROG-02 — One main variable

| Field | Content |
|---|---|
| **Rule** | If suggesting a harder plan → change one main variable (load **or** volume **or** speed **or** complexity **or** support) |
| **Clinical context** | Progression |
| **Required patient information** | Which limiter is still failing |
| **Recommended action** | Name the variable and the new testing criterion |
| **Exceptions** | Therapist-designed jumps after review |
| **Approval / source** | Proposed from folder 10 |
| **Version / date** | 0.1 / 2026-09-26 |
| **Status** | proposed |

### CR-PROG-03 — New or worse pattern is not a “lighter squat”

| Field | Content |
|---|---|
| **Rule** | If symptoms are new, spreading, neurological, or systemic → do not treat it as a routine regress |
| **Clinical context** | Failed progression / flare |
| **Required patient information** | What changed |
| **Recommended action** | Re-open differential and `CR-SAFE-01` |
| **Exceptions** | Therapist judges a familiar, agreed flare |
| **Approval / source** | Proposed from `10/reassessment.md` |
| **Version / date** | 0.1 / 2026-09-26 |
| **Status** | proposed |

---

## 6. Slots for therapist-authored rules

Copy the card. Do not leave production rules only in Slack or a system prompt.

| Rule ID | Intent (fill in) | Status |
|---|---|---|
| CR-CLINIC-01 | We always ask / never skip (clinic list) | empty |
| CR-CLINIC-02 | Treatments TheraLink must never suggest even if a foreign CPG “may offer” them | empty |
| CR-CLINIC-03 | Which CPG family we prefer when NICE and APTA/WHO disagree | empty |
| CR-CLINIC-04 | Default first-line stack for the clinic’s top presentations | empty |
| CR-CLINIC-05 | Traffic-light numbers for flares | empty |
| CR-CLINIC-06 | Local referral pathways and urgency clocks | empty |

---

## Still to add (therapist review)

- [ ] Sign or reject every `proposed` rule above  
- [ ] Fill `CR-CLINIC-*`  
- [ ] Retire rules that the product should not enforce  
- [ ] Owner + review date on each approved rule  
