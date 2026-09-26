# Treatment Selection

**Status:** starter / reasoning  
**Use:** how TheraLink should choose interventions from *this person’s* problems and findings  
**Not for:** exercise catalogues, set/rep recipes, or “everyone with X gets Y”  
**Siblings:** needs `assessment-reasoning.md` + `differential-considerations.md` → hands off to `progression.md` and `reassessment.md`  
**Review:** TheraLink physiotherapists still need to add clinic first-line stacks and “never suggest” treatments

The reasoning chain is:

```
Finding → problem → goal → intervention → expected response
```

If you cannot fill every arrow, you are not selecting treatment. You are listing modalities.

```
Safety clear?
    → what is the main limiter of the valued task?
        → what must change for their goal?
            → what does evidence allow / recommend / forbid?
                → what can they actually do this week?
                    → what should improve, by when, if this is right?
```

Approaches live in `03_treatment_approaches/`. Exercises live in `05_exercises/`. Guidelines live in `06_clinical_guidelines/`. This file decides **which of those to use for this person**.

---

## Reasoning frame

| | |
|---|---|
| **Purpose** | Match a small set of interventions to the priority limiter, the goal, capacity, evidence, and safety |
| **Required inputs** | Priority problem, comparable sign, irritability, goals, capacity/access, CPG stance, precautions |
| **Decision points** | What must change? Active vs adjunct? What not to do? What is enough for this week? |
| **Common pitfalls** | Protocol-from-diagnosis; gadget-first; treating every impairment; no expected response |
| **Output** | 1–3 interventions · why each · expected change in the asterisk · what would make you switch |

---

## 1. Purpose of Treatment Selection

Treatment is a **planned experiment** against a hypothesis. HOAC II: plan intervention from the hypotheses, then set testing criteria so you can tell if the hypothesis was useful.

Purpose:

1. Change the limiter of the task they care about
2. Keep them safe
3. Leave them able to continue without you (self-management)
4. Avoid care that guidelines recommend against as routine

Lin et al. (2020) across high-quality MSK CPGs: educate, address activity/exercise, use manual therapy only as an adjunct, try good non-surgical care before surgery, keep people at work. That is the default stack when a later condition file is silent.

**Key point:** selection is successful when the comparable sign has a reason to change — not when the plan looks complete on paper.

---

## 2. Linking Problems to Treatment Goals

Write goals as the **reverse of the priority problem**, in function, with a review point.

| Problem (from assessment) | Goal | Bad goal |
|---|---|---|
| Cannot stack a 5 kg box at head height | Reach and place 5 kg at work height with agreed pain, in 4 weeks | “Strengthen rotator cuff” |
| Walks 200 m then stops | Walk to the shop (named distance) | “Improve endurance” |
| Avoids the shoulder because it will “tear” | Completes the work task with a flare rule they trust | “Explain anatomy” |

HOAC II: every existing problem needs a goal **and** a testing criterion. “Feel better” is not a testing criterion.

NICE-style and ICF: goals live at activity and participation, with impairment goals only when they clearly serve those.

**Worked thread — shoulder**

Problems: pain, limited ROM, reduced strength, failed overhead reach, job demand.  
The *treatment* goal is overhead work, not a perfect empty-can test. Impairment goals (more elevation, more force) are stepping stones **if** they were named as limiters.

---

## 3. Selecting Treatment Based on Findings

Match the **main limiter**, not the body-part name.

| Main limiter (finding → problem) | First-line tilt | Expected early response |
|---|---|---|
| Relevant stiffness | Mobility ± short adjunct manual therapy, then own the new range | Comparable reach gains range |
| Force / deconditioning | Progressive strengthening | Task fails later or with more load |
| Poor quality / inhibition | Motor control *into* the task, then load | Quality holds under light fatigue |
| High irritability | Settle, small safe movement, education | Next-day reaction shrinks |
| High threat / avoidance | Education + graded exposure to the feared task | They attempt the task |
| Unsteady / falls | Balance + strength | Fewer near-falls; better timed task |
| Unfit / breathless (cleared) | Aerobic | Distance / HR recovery |
| Load error (too much, too soon) | Activity modification + reload | Flares less frequent |
| Guideline “do not offer” | Do not select it | — |

From `03_treatment_approaches/`: if you cannot say what should be better after this approach, it is activity, not treatment.

**Worked thread — shoulder**

If they fail the shelf at 90° elevation, mobility (and then strength through the new range) is the selection. If they have 160° and fail a loaded last 10 cm, strengthening and work simulation win. Same “shoulder pain,” different intervention.

---

## 4. Selecting Exercises

Exercise is the default in almost every modern MSK guideline (NICE NG59, NG226; JOSPT LBP 2021; WHO 2023 CPLBP; JOSPT Achilles 2024; RC 2025). Selection here is **type and intent**, not a named library (`05_exercises/`).

**Reasoning steps**

1. Which capacity is missing for the goal (range, force, control, endurance, balance)?
2. Which movement *is* the goal or a part-task of it?
3. What irritability allows today?
4. What equipment and time do they have?
5. What dose band does the CPG give, if any? (Achilles ≥3×/week; stroke MDT hours — see `06_clinical_guidelines/`)

| Finding | Exercise intent | Avoid as the *only* pick |
|---|---|---|
| Stiffness blocking the task | Mobility through the needed range | Endless stretching of a strong, unused muscle |
| Weak prime mover | Resistance in the needed range and speed | Months of “activation” with no load |
| Poor timing | Low-load quality, then the same movement loaded | Isolation forever (Physiotutors: a control test ≠ a long isolation programme) |
| Fear of the task | Graded version of the *actual* task | Avoiding the task “until they are strong” |

JOSPT 2021 chronic LBP: several exercise types **should** be used — no single brand wins. NICE NG59: match type to needs, preferences, capability. Do not claim McKenzie or Pilates is mandatory unless the directional preference or the person chooses it.

Prefer **one primary exercise family** that attacks the limiter, plus the smallest extras that enable it.

---

## 5. Selecting Manual Therapy

Manual therapy is a **means to movement**, not the plan.

NICE NG59: consider manipulation, mobilisation, or soft tissue techniques **only as part of a package that includes exercise**.  
NICE NG226: only consider manual therapy for **hip or knee OA**, and **alongside** exercise.  
Lin 2020: adjunct only.  
JOSPT RC 2025: *may* use spinal/upper-limb manual therapy alone or with exercise for **short-term** pain — still not an 8-week hands-on-only course.

**Select it when**

- A specific, relevant stiffness or muscle guarding is blocking the exercise or the comparable sign
- You will recheck the asterisk in the same session
- The person consents and there is no precaution against it

**Do not select it when**

- It would replace exercise
- The limiter is fitness, work organisation, or fear
- The CPG says do not offer the technique (e.g. lumbar traction as care — NICE/WHO)

Jones (1992) management hypothesis: treat the source **or** the contributing factor. If you mobilise, say which, and what should improve immediately.

---

## 6. Selecting Education

Education is an intervention with a target belief or skill (`09_patient_education/` has the words; this file decides **when**).

| Finding / problem | Education job |
|---|---|
| “The scan is crumbling” | Hurt ≠ harm; imaging is often incidental (Lin; NICE selective imaging) |
| Fear of a normal work movement | Why graded return is safer than rest |
| OA starting exercise | Pain may rise at first; adherence is the treatment (NG226) |
| Achilles | Complete rest is not indicated; load within tolerance (JOSPT 2024) |
| LBP | Stay active; nature of LBP; self-manage at every step (NG59) |
| Failed past rehab | What will be different (dose, task, review) |

JOSPT 2021: active education beats a leaflet (acute LBP, Grade B). Chronic LBP: education **alone** is not enough (Grade B); pain-neuroscience education **with** exercise (Grade A).

Do not select education as a way to avoid naming a missing safety step. Do not lecture a person whose limiter is a 4-hour overhead shift and no task rotation — they also need activity modification.

---

## 7. Selecting Activity Modification

Modification is a **dose tool**. It is not “stop living.”

Select it when the current life load is the reason the tissue or the person cannot adapt.

| Problem | Modification | Exit |
|---|---|---|
| Weekend spike | Spread the load; keep some activity | Reload toward the spike |
| Overhead work all day | Temporary height/weight/rotation change | Criteria for full duty |
| Complete rest already happening | Restore small normal activity | Prevent deconditioning |
| High irritability | Shrink range, speed, or volume — keep the pattern | Expand when next-day reaction is acceptable |

NICE NG59: continue normal activities. JOSPT Achilles: continue within pain tolerance. Modification should make the *helpful* load possible, not create a fear of all load.

Always pair modification with a **plan to restore** the activity. A restriction without an exit is a new contributing factor.

---

## 8. Considering Patient Goals

Collaborative reasoning (Edwards et al., 2004) is not optional. The “best” intervention they will not do is not the best intervention (also APTA TKA 2026: preferences and feasibility).

Ask:

- What must they do, by when, and what is “good enough”?
- Pain-free forever vs do the job with a flare rule?
- Hands-on expectation vs exercise-first guideline — negotiate, do not silently drop exercise

If the goal is unsafe or impossible on the current hypothesis (return to elite sport next week after a protected repair), the selection includes **honest prognosis** (Jones’s fifth hypothesis category) and a revised goal — not a heroic programme.

---

## 9. Considering Patient Capacity

Capacity is physical, cognitive, time, money, transport, language, and home kit.

| Constraint | Selection change |
|---|---|
| High irritability | Smaller dose, fewer exercises |
| 10 minutes, three days a week | One task-specific exercise, not a 12-item sheet |
| No gym | Band / bodyweight / work-task practice |
| Cognitive or language barrier | Fewer exercises, more coaching, pictures |
| Caregiver / night shifts | Plan that survives a bad week |
| Low baseline fitness | Aerobic or strength at a level they can recover from |

WHO 2023 CPLBP remarks: personalised, supervised or followed-up programmes with enough total dose tend to do better. Supervision is a selection choice when adherence is the limiter (NICE OA: consider supervised sessions).

Under-dosing “to be kind” is a capacity error in the other direction (classic PRE teaching; ACSM 2026: doing effective resistance work matters).

---

## 10. Considering Evidence

After limiter and goal, check the CPG (`06_clinical_guidelines/`).

| Evidence signal | Selection |
|---|---|
| Offer / should / Grade A for exercise | Exercise is the core unless unsafe |
| Consider / may / conditional | Shared decision; not the only option |
| Do not offer / should not | Do not select as first-line (traction, routine TENS/ultrasound for LBP/OA, etc.) |
| Dose named | Use that band if safe |
| Guidelines conflict | Surface both; keep the shared active core; do not pick the exotic optional treatment as the plan |
| Silent | Say it is silent; reason from limiter + safety |

Do not invent a grade. Do not let a blog outrank NICE or APTA.

---

## 11. Considering Safety

Safety can **veto** an otherwise perfect match.

Do not select (or pause) when:

- Red flags are unaddressed (`07_red_flags_and_precautions/`, `differential-considerations.md`)
- Surgeon / tissue rules forbid the load
- The person does not consent
- The modality is contraindicated for *this* body (e.g. NMES + demand pacemaker — APTA TKA 2026)

Modify rather than veto when: early post-op, flare, pregnancy, severe osteoporosis, anticoagulation — change range and force; keep a safe active core.

Jones’s precautions hypothesis decides **how hard** the selected treatment may be, not only whether physiotherapy is indicated.

---

## 12. Combining Treatment Approaches

Combine when each piece has a job. Do not combine to look thorough.

**Usually coherent**

- Education + exercise (almost every MSK CPG)
- Short manual therapy + the exercise it enabled
- Activity modification + reload
- Strength + the functional task
- OA: exercise + weight-management support if relevant (NG226)

**Usually incoherent**

- Traction + TENS + ultrasound + “and some exercise”
- Four control drills + no load for a force problem
- Passive care that consumes the session so the exercise is never taught

WHO 2023: a single intervention may be inadequate for chronic primary LBP — select from a *suite*, sequenced to the person. That is not a licence to deliver the whole suite at once.

Aim for **one primary, one adjunct, one education message** in week one unless a guideline package or high-risk path says they need more (NICE LBP stratification).

---

## 13. Prioritizing Interventions

If everything is first, nothing is.

**Order of operations**

1. Safety / referral actions  
2. The intervention that most directly attacks the limiter of the goal  
3. The smallest adjunct that makes (2) possible  
4. The education that makes (2) make sense  
5. Everything else — later or never  

NICE NG59: simpler support if likely to do well; more intensive if higher risk of a poor outcome. Matching intensity is prioritisation.

**Worked thread — shoulder**

Week 1 priority might be: (1) confirm safety, (2) daily elevation practice to the needed height, (3) one external-rotation or row pattern if force is part of the fail, (4) “this is loadable; complete rest is not the plan,” (5) talk to work about temporary height. Not: full scapular routine + posture taping + ultrasound.

Write the priority in one line: **“This week we change [limiter] so that [task] can start to look possible.”**

---

## 14. Avoiding Unnecessary Treatment

Unnecessary treatment is anything that will not change the decision, the asterisk, or the risk.

Do not add:

- Interventions CPGs recommend against as routine
- Extra exercises that do not serve the limiter or the goal
- Hands-on care the person does not need in order to move
- Imaging, gadgets, or “just in case” electrotherapy
- A second hypothesis’s full programme while the first is untested

Opportunity cost is clinical: every unused exercise on the sheet lowers adherence to the one that mattered.

If the person is likely to do well with advice and a small self-management plan (NICE stratification), a 14-item programme is not thorough. It is unnecessary.

---

## 15. References

### How this file used sources

| Source | Used for |
|---|---|
| Clinical guidelines | What to offer, consider, or not offer; exercise-first; manual therapy as adjunct |
| HOAC II / Jones / Edwards | Intervention linked to hypotheses, goals, testing criteria, collaboration |
| Lin 2020 | Cross-cutting MSK stack |
| Physiopedia / Physiotutors | Control tests ≠ isolation programmes; diagnosis ≠ treatment |
| `03` / `05` / `06` | Content of approaches; this file only *selects* |
| TheraLink physiotherapists | Still empty |

### Core references

1. Rothstein JM, Echternach JL, Riddle DL. HOAC II. *Phys Ther.* 2003;83(5):455–470.

2. Jones MA. Clinical reasoning in manual therapy. *Phys Ther.* 1992;72:875–884.

3. Edwards I, et al. Clinical reasoning strategies in physical therapy. *Phys Ther.* 2004;84:312–330.

4. Lin I, et al. Eleven consistent recommendations from high-quality MSK CPGs. *Br J Sports Med.* 2020.

5. NICE NG59. Exercise; manual therapy only with exercise; do not offer traction/TENS/ultrasound/acupuncture; risk-stratified intensity.  
   https://www.nice.org.uk/guidance/ng59

6. NICE NG226. Offer therapeutic exercise to all with OA; manual therapy only hip/knee + exercise; do not offer acupuncture/electrotherapy.  
   https://www.nice.org.uk/guidance/ng226

7. George SZ, et al. JOSPT LBP 2021 — exercise and education grades.  
   https://www.jospt.org/doi/10.2519/jospt.2021.0304

8. Desmeules F, et al. Rotator cuff tendinopathy CPG 2025 — active exercise as initial treatment.  
   https://www.jospt.org/doi/10.2519/jospt.2025.13182

9. WHO. Non-surgical management of chronic primary LBP. 2023.

10. Physiopedia. *Clinical Reasoning for Musculoskeletal Practice.*  
    https://www.physio-pedia.com/Clinical_Reasoning_for_Musculoskeletal_Practice

11. Physiotutors. Motor-control screening — tests are not automatic programmes.  
    https://www.physiotutors.com/

### Still to add (therapist review)

- [ ] Default first-line stack for the clinic’s top 10 presentations
- [ ] Treatments the product must never suggest
- [ ] How much manual therapy, if any, is in product scope
