# Assessment Reasoning

**Status:** starter / reasoning  
**Use:** how TheraLink should interpret assessment information and turn it into a problem list, priorities, and testable hypotheses  
**Not for:** a catalogue of tests, how to perform ROM, or locked diagnoses  
**Siblings:** `differential-considerations.md` → `treatment-selection.md` → `progression.md` → `reassessment.md`  
**Review:** TheraLink physiotherapists still need to add clinic “always collect / never skip” items

This file teaches **relationships**, not facts. The question is not “what does this test mean?” It is:

> **What does this finding mean for this patient?**

```
Patient data
    → identify problems
        → interpret findings
            → establish priorities
                → (then) choose treatment → monitor → reassess → adapt
```

Facts about tests live in `02_assessments/`. Facts about conditions live in `01_conditions/`. This file decides **what the collected information is for**.

---

## Reasoning frame

| | |
|---|---|
| **Purpose** | Turn history and exam into a *person-specific* problem list and 1–3 working hypotheses that can be tested |
| **Required inputs** | Chief complaint, onset, irritability, function, goals, red-flag screen, selected objective findings, context (work/sport/home) |
| **Decision points** | Safe to assess? What is the comparable sign? Which impairments matter *for the goal*? What is still missing? |
| **Common pitfalls** | Testing everything; treating every impairment; naming a diagnosis from one test; ignoring the person’s life |
| **Output** | Safety status · problem list (ICF) · comparable signs · working hypotheses · missing information · what to recheck |

---

## 1. Purpose of Clinical Assessment

Assessment is a **reasoned search**, not a ritual. APTA’s patient/client management model splits this into *examination* (collect data) and *evaluation* (make sense of it). Physiopedia’s classification-and-diagnosis page uses the same split.

After assessment reasoning, the AI / therapist should be able to say:

1. Is this safe to treat as a physiotherapy problem, or is escalation needed first?
2. What does the person say is wrong (patient-identified problems)?
3. What else matters that they may not have named (clinician-identified problems)?
4. Which findings explain the activity they cannot do?
5. What is the working hypothesis (mechanism + stage + limiter) — held lightly?
6. What is still unknown?
7. What should change if the next intervention is working?

HOAC II (Rothstein, Echternach, Riddle, 2003) is the practical algorithm: collect data → patient-identified problems → exam strategy → add clinician-identified problems → hypotheses for *why* the problems exist → goals → **testing criteria** → intervention. The testing criteria are why assessment is never “finished.”

Jones (1992): experts often pattern-match typical presentations, but they drop back to hypothetico-deductive reasoning when the picture is atypical. The AI should default to **explicit hypotheses**, because it does not have years of pattern memory and must not fake expertise.

**Key point:** a complete test list with no interpretation is not an assessment. A label with no link to function is not an assessment either.

---

## 2. Subjective Findings

The subjective exam usually **sets** the hypotheses. The objective exam **tests** them.

Read the story as *cues that change the next decision*, not as a form to complete.

| Subjective cue | Reasoning question | Typical effect |
|---|---|---|
| Why they came *now* | What failed in their life this week? | Goal and comparable task |
| Onset / mechanism | Trauma, overload, or spontaneous? | Safety and load story |
| 24-hour pattern | Mechanical vs inflammatory vs night/constant? | How hard you may test today |
| Aggravating / easing | Can they already control it? | Education and activity modification |
| Irritability | How easily it starts, how bad, how long it lasts | Size of today’s exam and first dose |
| Function they cannot do | What is the real problem? | Asterisk and treatment target |
| Beliefs and fear | What meaning have they attached? | Education weight; yellow flags |
| Work / sport / care roles | What capacity is required? | Priority and prognosis |
| Red-flag questions | Is this physiotherapy-appropriate? | Stop vs proceed (see `07_red_flags_and_precautions/`) |

Severity, irritability, and nature (Maitland / SMART-style SIN) decide **how far** the exam may go, before they decide *what* the diagnosis is.

**Worked thread — shoulder**

Person reports shoulder pain, cannot reach overhead, must return to work. Subjective reasoning is incomplete until you know: dominant arm, exact job task (shelf stacking vs mouse work), how quickly pain settles, night pain, neck symptoms, trauma, and what they think is damaged. “Shoulder pain” is a location, not a problem list.

Do not start special tests until the history has given **1–3 hypotheses** and a safe exam limit.

---

## 3. Objective Findings

Objective findings exist to **confirm, reject, or rank** the subjective hypotheses.

Rules for reasoning (not a test menu — that is `02_assessments/`):

- Choose tests that will change the next decision
- Start with the least provocative tests when irritability is high
- Prefer the **comparable / functional movement** when safe (the thing they came about)
- Record *their* familiar symptom vs a new, irrelevant pain
- Compare sides only when there is a meaningful opposite side
- Stop if symptoms escalate beyond the agreed limit

Physiopedia (general assessment): an impairment that does **not** recreate familiar pain may be real and still **irrelevant**. Grade significance against the functional asterisk.

| Objective finding | Wrong question | Right question |
|---|---|---|
| Positive special test | “So they have X diagnosis?” | “Does this fit the story, and does it change what I do today?” |
| Limited ROM | “How many degrees?” | “Does this range block the task they need?” |
| Weakness | “What is the grade?” | “Is this true weakness, pain inhibition, or fear — and does it limit the goal?” |
| Tender to palpate | “What structure is it?” | “Is this a useful asterisk or just a sore spot?” |
| Imaging report | “What shall we treat on the scan?” | “Does the scan change safety or the working hypothesis?” |

NICE NG59: do not routinely image in non-specialist settings. A scan finding without a matching story is a weak reason to treat.

**Worked thread — shoulder**

Limited elevation and reduced external-rotation strength are only useful once you know whether the *reach* fails because of range, because of force at 90°, or because they guard. Two people can share those numbers and need different plans.

---

## 4. Identifying Patient Problems

HOAC II splits problems on purpose:

| Type | Meaning | Example |
|---|---|---|
| **Patient-identified (PIP)** | What *they* say they cannot do or want fixed | “I cannot stack the top shelf” |
| **Clinician-identified (NPIP)** | What *you* see that they did not name, or a risk they do not yet feel | Marked wasting; fear-avoidance; falls risk; rising blood-pressure symptoms on effort |

Write problems in **ICF language** (WHO ICF; World Physiotherapy support for ICF in practice):

| ICF level | Problem example |
|---|---|
| Body function / structure | Pain on elevation; weak external rotators; stiff glenohumeral joint |
| Activity | Cannot reach a high shelf; cannot dress overhead |
| Participation | Cannot do their warehouse job; avoiding childcare lifts |
| Environmental | No hoist at work; night shifts; unsupportive supervisor |
| Personal | Fear the tendon is “torn”; low sleep; high job threat |

**Do not** write the problem as a diagnosis name (“rotator cuff”). Write what is limited and what seems to be limiting it.

A problem you will not act on or monitor should not clutter the list. HOAC II: refine the list after the exam.

---

## 5. Connecting Symptoms to Findings

This is the core relationship:

```
Symptom (what they feel)
    ↔ Activity they cannot do
        ↔ Impairment you can measure
            ↔ Possible mechanism
```

Ask, for each important symptom:

1. Can I reproduce **their** symptom (familiar pain / giving way / breathlessness)?
2. Which movement or load does it?
3. Does an impairment (range, force, control, sensation) sit on that path?
4. If I changed that impairment, would the activity likely change?
5. If not, the impairment is a passenger — do not build the plan on it

Physiopedia: if you treat an impairment with a dose big enough to matter and the functional asterisk does not move, the impairment was probably not the driver.

**Patterns that help connection (not diagnoses)**

| Pattern | Symptoms and findings tend to… |
|---|---|
| Mechanical / load-related | Change with posture, direction, or load; settle after |
| Stiffness-dominant | Task fails at a range they do not have |
| Force-dominant | Range exists; task fails when force or endurance is needed |
| Control / confidence-dominant | Inconsistent performance; worse when observed or rushed |
| Irritable / inflammatory | Small load, large and lasting reaction |
| Nerve-related | Shooting, sensory/reflex/power change in a distribution |
| Persistent / high-threat | Pain and disability out of proportion to current tissue findings |

**Worked thread — shoulder**

Pain + limited ROM + weak strength + failed overhead reach is **four findings**, not one problem. Connection work asks: which of ROM or strength, if improved a little, would let them reach the shelf *today’s job needs*? That becomes the priority, not “treat the shoulder.”

---

## 6. Identifying Functional Limitations

Function is the bridge between clinic numbers and life.

Name limitations as **tasks with conditions**:

- Not “shoulder function reduced”
- “Cannot lift 5 kg to head height at work, right arm, without 6/10 pain”

That wording becomes:

- the comparable sign
- the goal
- the reassessment
- the return-to-work criterion

Lin et al. (2020) and NICE-style MSK care: monitor progress, keep people in work, and treat activity — not only impairment.

Ask:

- What must they do this week (not someday)?
- What have they already dropped?
- Capacity vs performance (ICF): can they do it in clinic and still avoid it at home?

If clinic overhead reach is possible and work reach is not, the missing piece is context (load, repetition, fear, speed) — not another special test.

---

## 7. Identifying Contributing Factors

Jones (1992) treats **contributing factors** as their own hypothesis category: things that developed or maintain the problem, not only the painful structure.

Group them so the AI does not stop at “the tendon”:

| Group | Examples | Why they change reasoning |
|---|---|---|
| Tissue / load | Sudden spike in overhead work; under-recovery | Dose and activity modification |
| Impairment chain | Stiff thoracic spine; weak scapular upward rotation | May need a second target |
| Pain mechanism | High sensitivity; poor sleep | Education and pacing before heavy load |
| Beliefs | “One more reach will tear it” | Exposure and explanation |
| Environment | No task rotation at work | The exercise will fail if the job does not change |
| Health | Diabetes, smoking, low fitness | Slower tissue and fitness timeline |
| Iatrogenic | Six weeks of complete rest advised | Undo the rest story |

A contributing factor is a hypothesis. “Poor posture caused this” is not automatically true. Keep it if changing it changes the asterisk.

---

## 8. Prioritizing Findings

Not all findings are equal. Prioritise by **safety, then relevance to the goal, then changeability**.

**Order**

1. **Safety** — anything that pauses routine care (red flags, unstable medical state, surgeon rules)
2. **The limiter of the valued task** — the impairment or belief that, if shifted, would change the comparable sign
3. **Irritability / stage** — what you are *allowed* to change this week
4. **Contributors that will sabotage the plan** — sleep, job load, fear
5. **Secondary findings** — treat later or ignore

NICE NG59 risk stratification is a priority tool: people likely to do well may need advice and self-management; higher risk of a poor outcome needs a fuller package. Do not give everyone the maximum plan.

**Worked thread — shoulder**

If night pain, fever, or unexplained weight loss is present, priority 1 is escalation — not strengthening. If safety is clear and they fail the shelf because they have 90° elevation, mobility (and the strength to own new range) outranks a perfect rotator-cuff isolation programme. If they have full range and fail the last 10 cm of a loaded reach, force and work-task practice outrank stretching.

Write a short priority line: **“Main limiter for [task] appears to be [X]; irritability is [low/high]; safety [clear / not clear].”**

---

## 9. Interpreting Assessment Results

Interpretation is evaluation: putting the pieces into one picture that can be wrong.

Jones’s five hypothesis categories (1992) — later expanded with pathobiology and function (Jones, Edwards, Gifford) — are a useful checklist:

| Hypothesis category | Interpretation question |
|---|---|
| Source of symptoms / dysfunction | Where is this *likely* coming from? (held lightly) |
| Pathobiology / mechanism | Tissue healing vs pain mechanism vs deconditioning? |
| Contributing factors | What is maintaining it? |
| Precautions / contraindications | How far may I examine and treat? |
| Management | What is worth trialling *because* of the above? |
| Prognosis | What is a fair timeline for *this* person? |
| Function / disability | What life role is at stake? |

Use **probability language**:

- “Findings are consistent with…”
- “Less likely because…”
- “Cannot yet separate X from Y because we lack…”

APTA examination model: selected tests confirm or reject a hypothesis. A single positive test is not a verdict (see `differential-considerations.md`).

Guideline overlay: if a CPG names recommended assessments for this presentation (STarT Back; VISA-A; etc.), interpretation should include those scores — see `06_clinical_guidelines/` and `11_outcome_measures/`.

---

## 10. Identifying Missing Information

Good reasoning names what it does **not** know. Missing data is a decision, not a failure.

Ask: *if I had this information, would the plan change?* If no, it is not missing — it is optional.

**Often missing and often important**

| Gap | Why it matters |
|---|---|
| Irritability / next-day reaction | Today’s dose |
| Exact task demands (kg, height, hours, sport) | Goal and progression |
| Red-flag answers not asked | Safety |
| Neck / other-region screen when the story could be referred | Hypothesis set |
| Neurological screen when symptoms suggest it | Safety and mechanism |
| Current medicines, surgery dates, surgeon rules | Precautions |
| What they have already tried and why it failed | Do not repeat a failed dose blindly |
| Beliefs and fear | Education vs load |
| Outcome measure baseline | Reassessment |
| Comparable sign not chosen | You will not know if treatment worked |

**Worked thread — shoulder**

Until you know job height and load, night pain, neck involvement, and whether weakness is inhibited or true, you cannot honestly choose “the” programme. The correct next step may be **two more questions and one functional test**, not a full special-test battery.

When information is missing, the output is: collect it, or state the plan is **provisional**.

---

## 11. Forming Clinical Hypotheses

A clinical hypothesis is a **testable explanation**, not a medical diagnosis the AI owns.

Form 1–3 hypotheses, not ten. Rivett and Higgs observed that therapists generate hypotheses very early; the skill is keeping more than one alive.

**A usable hypothesis has four parts**

1. **Who** (this person, this demand)
2. **What is limited** (activity / participation)
3. **Likely limiter / mechanism** (impairment + contributing factors)
4. **How we will know** (asterisk / testing criterion)

Example (acceptable):

> Findings may be consistent with a load-related, stiffness-and-weakness problem of the right shoulder that limits overhead work. Main limiter today appears to be elevation range plus pain-related weakness. Irritability seems moderate. Serious pathology not suggested on current information. Need: neck screen, night-pain detail, and a work-height reach test.

Example (not acceptable):

> Diagnosis: rotator cuff tear. Prescribe protocol 4.

Edwards et al. (2004): diagnostic reasoning is only one strategy. Narrative reasoning (what this means to the person), collaborative reasoning (shared goals), and predictive reasoning (what happens if we load this week) must sit beside it.

**Never** present a hypothesis as a confirmed medical diagnosis. The product voice is: *consistent with / not yet explained / needs more information / needs therapist or medical review*.

---

## 12. Reassessment of Hypotheses

Hypotheses die or survive when the expected change happens — or does not.

This file only sets the *habit*. The loop itself is `reassessment.md`.

**When to revisit the hypothesis**

| Moment | Question |
|---|---|
| End of the first exam | Do subjective and objective still agree? |
| After a treatment trial (same session) | Did the comparable sign move in the expected direction? |
| Next visit | Did it last? New cues? |
| Planned review | Has the limiter changed (ROM done, strength now the issue)? |
| When the story does not fit | Stop forcing the first idea (see `differential-considerations.md`) |

If the asterisk does not change after a fair dose, the options are: wrong limiter, wrong dose, wrong hypothesis, or missing safety issue. Do not add more of the same and hope.

HOAC II Part 2 exists for this: monitoring and changing the care plan is part of reasoning, not an admission of error.

---

## 13. Common Reasoning Errors

Jones (1992) and later clinical-reasoning literature highlight errors the AI must flag for therapist review.

| Error | What it looks like | Better move |
|---|---|---|
| Premature closure | One test → one diagnosis → protocol | Keep 1–3 hypotheses |
| Confirmation bias | Only collecting data that supports the first idea | Ask “what would disprove this?” |
| Anchoring | Stuck on the referral letter or the scan | Re-evaluate the person in front of you |
| Availability | “Last week’s frozen shoulder” becomes everyone’s label | Return to this person’s cues |
| Impairments-as-plan | Treat every tight or weak thing | Prioritise the limiter of the goal |
| Test-meaning error | “Positive Hawkins = impingement diagnosis” | “What does this mean *for their reach and safety*?” |
| Ignoring irritability | Full exam and heavy load on day one | SIN first |
| Missing the person | Perfect ROM plan for someone whose job is night-shift lifting | ICF participation |
| Cookbook from diagnosis | All “OA” get the same 6 exercises | Findings → limiter → plan (`06_clinical_guidelines/` still applies as a *framework*) |
| Not naming missing data | Confident plan on an empty history | Provisional + collect |
| Forgetting to choose an asterisk | No way to know if anything worked | Name one comparable sign before treating |

Novices (and LLMs) over-collect and under-interpret. Experts (and this file) collect **less**, interpret **more**, and stay willing to be wrong.

---

## 14. References

### How this file used sources

| Source | Used for |
|---|---|
| Clinical reasoning literature (Jones, Edwards, HOAC II) | How hypotheses are generated, categorised, and tested |
| APTA patient/client management | Examination vs evaluation |
| WHO ICF | Problem-list structure |
| Clinical guidelines | What assessment is *for* (safety, risk, selective imaging) |
| Physiopedia | Comparable / asterisk signs; relevance of impairments |
| Physiotutors | Practical reminder that a test is a decision tool, not a label |
| TheraLink physiotherapists | Still empty |

### Core references

1. Jones MA. Clinical reasoning in manual therapy. *Phys Ther.* 1992;72(12):875–884.  
   https://doi.org/10.1093/ptj/72.12.875

2. Rothstein JM, Echternach JL, Riddle DL. The Hypothesis-Oriented Algorithm for Clinicians II (HOAC II): a guide for patient management. *Phys Ther.* 2003;83(5):455–470.  
   https://pubmed.ncbi.nlm.nih.gov/12718711/

3. Edwards I, Jones M, Carr J, Braunack-Mayer A, Jensen GM. Clinical reasoning strategies in physical therapy. *Phys Ther.* 2004;84(4):312–330.  
   https://pubmed.ncbi.nlm.nih.gov/15060405/

4. American Physical Therapy Association. *Guide to Physical Therapist Practice* — patient/client management model (examination, evaluation, diagnosis, prognosis, intervention, outcomes).

5. World Health Organization. *International Classification of Functioning, Disability and Health (ICF).* 2001.  
   https://www.who.int/standards/classifications/international-classification-of-functioning-disability-and-health

6. Physiopedia. *General Physiotherapy Assessment* (asterisk / comparable sign; relevance of impairments).  
   https://www.physio-pedia.com/General_Physiotherapy_Assessment

7. Physiopedia. *Clinical Reasoning for Classification and Diagnosis* (HOAC II; hypothetico-deductive vs narrative).  
   https://www.physio-pedia.com/Clinical_Reasoning_for_Classification_and_Diagnosis

8. Physiopedia. *Clinical Reasoning for Musculoskeletal Practice* (diagnosis ≠ mechanical diagnosis).  
   https://www.physio-pedia.com/Clinical_Reasoning_for_Musculoskeletal_Practice

9. Lin I, et al. What does best practice care for musculoskeletal pain look like? *Br J Sports Med.* 2020.  
   https://pubmed.ncbi.nlm.nih.gov/30826805/

10. NICE NG59. *Low back pain and sciatica in over 16s* — alternative diagnoses; selective imaging; risk-stratified intensity.  
    https://www.nice.org.uk/guidance/ng59

11. Rivett DA, Higgs J. Hypothesis generation in the clinical reasoning behaviour of manual therapists. *J Phys Ther Educ.* 1997.

12. Physiotutors. Clinical tests as practical tools (application only).  
    https://www.physiotutors.com/

### Still to add (therapist review)

- [ ] Clinic default comparable signs for common presentations
- [ ] “Never start planning until X is known” list
- [ ] Common local referral-letter biases to resist
