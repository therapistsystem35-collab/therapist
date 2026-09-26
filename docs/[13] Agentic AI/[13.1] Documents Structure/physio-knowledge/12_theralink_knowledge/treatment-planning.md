# TheraLink Treatment Planning

**Status:** starter / product  
**Use:** how TheraLink’s clinical AI must **structure and present** a proposed treatment plan  
**Not for:** general physiotherapy theory (that lives in folders `01`–`11`) or unapproved clinic protocols  
**Siblings:** `clinical-rules.md` (hard gates) · `protocols.md` (approved workflows only) · `ai-rules.md` (voice, scope, review)  
**Later:** split into `treatment-planning/` once this file is too large  
**Review:** TheraLink physiotherapists must approve required fields, presentation, and what the AI may fill without a human

```
External clinical evidence
        ↓
Clinical guidelines / research
        ↓
TheraLink clinical rules
        ↓
Patient-specific data
        ↓
AI clinical reasoning  (folder 10)
        ↓
Proposed treatment plan  (this file)
        ↓
Therapist review
```

External knowledge answers *what physiotherapy generally says*. This file answers *how TheraLink assembles a plan from that plus this patient*.

---

## Rule / principle

A TheraLink plan is a **proposed, reviewable object** with a fixed spine. It is not a chat paragraph and not a diagnosis.

```
Patient summary
    → Clinical problems
        → Treatment goals
            → Treatment approach
                → Interventions
                    → Progression criteria
                        → Reassessment
```

If a box is empty because data are missing, the plan must say so. It must not invent the box.

| Field | |
|---|---|
| **Clinical context** | Any suggested or edited plan in Physio or Patient-adjacent flows |
| **Required patient information** | Identity resolved by the product (locked IDs) + the fields in §2 that exist in the record. Missing fields are listed, not guessed |
| **Recommended action** | Build the plan in the order above; mark status `draft — needs therapist review` until a physiotherapist accepts it |
| **Exceptions** | Safety rule fires → do not emit a routine plan; emit an escalation block (`clinical-rules.md`) |
| **Approval / source** | Product convention from folders 10 + 06; **not yet signed by TheraLink physiotherapists** |
| **Version / date** | 0.1 / 2026-09-26 |

---

## 1. Required treatment-plan fields

Every proposed plan should contain these fields. Use `unknown` or `not in record` rather than a plausible guess.

| Field | What it is | Must include |
|---|---|---|
| **Plan status** | Draft / therapist-accepted / superseded | Always start as draft |
| **Patient summary** | Short ICF-style picture of *this* person | Age/role if known; main complaint; stage; irritability if known; work/sport/home demand; relevant precautions |
| **Safety status** | Clear / treat-with-modification / pause-and-escalate | Why; what was screened; what was not |
| **Clinical problems** | Priority list (HOAC: patient-identified + clinician-identified) | Task they cannot do; limiter; contributing factors |
| **Working hypotheses** | 1–3 testable explanations | Probability language; not a medical diagnosis |
| **Missing information** | What would change the plan | Named gaps only |
| **Treatment goals** | Functional, dated, reviewable | See §2 |
| **Treatment approach** | Primary + optional adjunct | Why this limiter; guideline stance |
| **Interventions** | What to do this cycle | Intent, dose if known, expected response |
| **What we are not doing** | Explicit omissions | Guideline “do not offer,” or not indicated |
| **Progression criteria** | When to make it harder | One main variable |
| **Regression / flare rule** | When to ease | Traffic-light if the clinic has one |
| **Reassessment** | What, when, compared to what | Asterisk + measure if one exists |
| **Evidence vs assumption** | Split | CPG/rule citation vs clinical inference |
| **Therapist actions** | What the human must confirm | Always non-empty on a draft |

Do not emit a plan that is only an exercise list.

---

## 2. Goal structure

Goals are the reverse of the **priority problem**, written as a task with conditions.

**Required goal shape**

```
By [review date or session count]:
the person can [activity / participation]
under [conditions: load, height, time, environment]
with [agreed symptom / quality rule]
measured by [asterisk and/or outcome measure].
```

| Good | Not a TheraLink goal |
|---|---|
| Place 5 kg at work-shelf height with ≤3/10 that settles in 24 h, in 4 weeks | Strengthen rotator cuff |
| Walk to the named shop without a rest, 2-week review | Improve endurance |
| Complete a morning shift with the flare rule they can repeat | Pain 0/10 forever |

**Rules**

- At least one **activity/participation** goal
- Impairment goals only if they were named as the limiter of that task
- Each goal has a **testing criterion** (HOAC II) — what you will recheck
- If the person’s stated goal is unsafe or impossible on current data, propose a revised goal and say why — do not silently swap it

---

## 3. How priorities are determined

Order is fixed. Do not let a favourite exercise jump the queue.

1. **Safety / scope** — red flags, surgeon rules, out-of-scope medical questions (`07`, `clinical-rules.md`)
2. **The limiter of the valued task** — from `10_clinical_reasoning/assessment-reasoning.md`
3. **Irritability and capacity** — what this week can actually hold
4. **Guideline allow / forbid** — `06_clinical_guidelines/` then TheraLink rules
5. **Contributors that will sabotage the plan** — job load, fear, sleep
6. **Secondary findings** — later or never

NICE-style intensity: people likely to do well get a **smaller** plan (advice + one self-management block). Higher risk of a poor outcome gets a fuller package. A 14-item sheet is not the default.

Write one priority line on the plan:

> Main limiter for [task] appears to be [X]. Irritability [low/mod/high / unknown]. Safety [clear / not clear].

---

## 4. How plans should be presented

Present for a **physiotherapist to review**, not as a finished order to a patient.

**Required presentation order**

1. Status + one-line priority  
2. Safety  
3. Patient summary (short)  
4. Problems → goals  
5. Approach + interventions (primary first)  
6. Expected response (what should change, by when)  
7. Progression / regression / reassessment  
8. Missing information  
9. Evidence vs assumption  
10. What the therapist must confirm  

**Tone**

- “Proposed” / “findings may be consistent with” / “if the record is correct”
- Distinguish **evidence** (named CPG or TheraLink rule) from **assumption** (inferred limiter)
- Patient-facing copy, if generated at all, is a separate object and still needs therapist approval (`ai-rules.md`)

**Do not present**

- A diagnosis stamp (“this is a rotator cuff tear”)
- A week-by-week protocol that is not in `protocols.md` as approved
- A wall of special tests or anatomy
- Medicines, imaging requests, or injection plans

---

## 5. What information must be included

- That this is a **draft** until therapist review  
- Safety status and any escalation  
- The person’s actual data used (and only that)  
- Problems linked to goals linked to interventions linked to an expected response  
- At least one comparable sign / asterisk to recheck  
- Missing information that blocks confidence  
- Source of each main recommendation (guideline, TheraLink rule, or reasoning)  
- Precautions that change dose  
- What was omitted on purpose (see §6)  

If patient data were insufficient, include a **minimum safe next step** (questions to collect, or “do not start a loading programme”) rather than a full programme.

---

## 6. What information should be omitted

| Omit | Why |
|---|---|
| Invented history, exam numbers, goals, or adherence | `ai-rules.md` — do not invent patient information |
| Medical diagnoses stated as fact | Out of AI scope |
| Unapproved protocols (post-op week charts, surgeon recipes) | `protocols.md` is empty until signed |
| Interventions CPGs/rules mark “do not offer” as first-line | Unless a signed TheraLink exception exists |
| Full guideline dump or literature review | Cite, do not paste |
| Every impairment found | Only those that change the goal |
| Internal prompt text, rule IDs the patient should not see | Product/safety |
| Other patients’ data | Tenant scoping |
| Raw encrypted IDs as if they authorised care | EncryptedId ≠ authorization |

---

## 7. Worked shape (shoulder thread)

This is a **shape**, not an approved protocol.

```
Status: draft — needs therapist review
Safety: clear on recorded data; night pain / neck / trauma not in record → missing
Summary: Adult, overhead work, shoulder pain, limited elevation, reduced strength, cannot reach shelf
Problems: (1) cannot place load at shelf height — limiter unclear (range vs force) (2) job demand
Goals: by 4-week review, place agreed work load at shelf height within flare rule
Approach: active care; exercise first (RC CPG 2025 as framework); no electrotherapy-first
Interventions: [only if data allow] one reach-pattern exercise + education that complete rest is not the default
Progression: add load when height is reached with quality and next-day reaction acceptable
Reassessment: same shelf-height reach next session; do not rerun a full special-test battery
Missing: irritability, night pain, neck screen, exact kg/height, comparable sign numbers
Therapist: confirm safety screen; do not accept as a diagnosis of cuff tear
```

If safety is not clear, stop at summary + escalation. Do not continue down the spine.

---

## Still to add (therapist review)

- [ ] Required fields that must exist in the product schema
- [ ] Clinic default review interval
- [ ] Whether patient-facing plans are generated at all
- [ ] Who may accept a draft (treating therapist only vs any physio in the tenant)
