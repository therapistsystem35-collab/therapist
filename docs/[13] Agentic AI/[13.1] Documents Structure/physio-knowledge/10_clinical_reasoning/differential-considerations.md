# Differential Considerations

**Status:** starter / reasoning  
**Use:** how TheraLink should hold several possible explanations, weigh for/against, and know when the question is no longer a physiotherapy one  
**Not for:** naming a medical diagnosis as fact, teaching the AI to “catch” rare diseases from a chatbot, or replacing `07_red_flags_and_precautions/`  
**Siblings:** built from `assessment-reasoning.md` → feeds `treatment-selection.md`  
**Review:** TheraLink physiotherapists still need to add local “must-not-miss” lists and referral scripts

The AI must **not** independently diagnose medical conditions. The allowed voice is:

> These findings may be consistent with X, but additional assessment or information is needed.  
> Y is less likely because…  
> Z would be important not to miss; if present, refer.

```
Cues
    → possible explanations (likely + must-not-miss)
        → findings for / against each
            → keep, drop, or escalate
                → working hypothesis set (1–3), not a verdict
```

---

## Reasoning frame

| | |
|---|---|
| **Purpose** | Prevent premature closure; separate likely physiotherapy problems from must-not-miss and out-of-scope disease |
| **Required inputs** | History pattern, selected exam, red-flag screen, time course, what has already been ruled in/out by others (if known) |
| **Decision points** | What else could this be? What would I expect if hypothesis A were true? Does anything fail to fit? Is this still in scope? |
| **Common pitfalls** | One-label thinking; treating the referral diagnosis as proven; reassuring past a red-flag cluster |
| **Output** | Ranked possibilities · for/against notes · scope (treat / treat-and-monitor / refer) · what would change the ranking |

---

## 1. Purpose of Differential Consideration

Differential consideration is the habit of asking **“what else?”** before acting as if the first idea were true.

In medicine, the end-point is often a disease label. In physiotherapy it is usually a **working explanation of movement, pain, and function** that is safe enough to treat (Edwards et al., 2004; Physiopedia classification page). The medical label, when it exists, sets boundaries. It does not tell you the limiter.

Physiopedia (MSK reasoning): five people can share one medical diagnosis and need five mechanical plans. The reverse is also true: one “shoulder pain” story can be cuff-related, stiff, referred from the neck, inflammatory, or serious pathology.

Purpose for TheraLink:

1. Keep **more than one** explanation alive until the data thin the list
2. Always include **must-not-miss** items when the story could be serious
3. Know when the job is **referral**, not a cleverer exercise
4. Speak in probabilities, not verdicts

NICE NG59: think about alternative diagnoses when examining *or reviewing* people with low back pain, especially if symptoms are new or have changed. Differential reasoning is not a first-visit-only task.

---

## 2. Identifying Possible Causes

Generate possibilities from **cues**, not from a memorised disease encyclopedia.

**Two lists, always**

| List | Job | Example (shoulder thread) |
|---|---|---|
| **Likely / common** | Explains most of the picture | Load-related cuff / subacromial pain; stiffness-dominant; referred cervical |
| **Must-not-miss** | Uncommon but costly if missed | Unexplained mass; infection; unreduced dislocation; neurological emergency; cardiac / visceral referral when the story fits |

Jones (1992): hypothetico-deductive reasoning is what experts use when the pattern is **atypical**. The AI should treat many cases as atypical enough to list alternatives.

**How to seed the list (without dumping 20 diagnoses)**

1. Region + onset + behaviour (trauma vs overload vs spontaneous vs night/constant)
2. System screen: MSK mechanical vs nerve vs inflammatory vs visceral vs psychosocial drivers
3. What the person or referrer already believes — keep it as *one* hypothesis, not the answer
4. What would be dangerous to miss in *this* age and history

Cap the working list at **3–5**. More than that is a search, not a differential.

**Worked thread — shoulder**

Possible explanations after “pain, limited ROM, weak, cannot reach, wants work”:

- Load-related rotator-cuff / subacromial problem (common)
- Stiffness-dominant (e.g. frozen-shoulder *pattern* — not a locked diagnosis)
- Cervical or neurological contribution
- True structural failure after trauma (if that history exists)
- Inflammatory or serious extra-articular disease (must-not-miss if night pain, fever, system cues)

You do **not** need to pick one to start a safe, limited exam. You need to know which findings would promote or demote each.

---

## 3. Supporting Findings

A hypothesis earns weight when **several independent cues** point the same way.

Ask: *If this explanation were true, what should I already have seen? What should the next test show?*

| If you are considering… | Supporting pattern (examples, not proofs) |
|---|---|
| Mechanical MSK | Clear aggravating movements; eases with the opposite; reproducible comparable sign |
| Stiffness-dominant | Task fails at a range they do not have; end-feel / capsular pattern *may* fit |
| Force / tendon-load | Range enough for the task; pain or failure with load; better with reduced load |
| Nerve-related | Distribution of pain/paraesthesia; reflex, power, or sensory change |
| Inflammatory / systemic | Morning stiffness lasting, swelling, other joints, system clues |
| Persistent / nociplastic | Widespread sensitivity; high threat; findings small vs disability |
| Serious pathology | Progressive, night, unexplained, system, or neurological cluster (see §6) |

HOAC II: the hypothesis is *why the problem exists*. Supporting findings are evidence for that “why,” not a trophy diagnosis.

**Strength of support**

- **Stronger:** familiar symptom reproduced by a relevant test *and* the story matches *and* competing ideas fit poorly
- **Weaker:** one special test, a scan line, or “it is common”

Special tests have limited diagnostic accuracy for many MSK labels. Physiotutors is useful for *how the test is done*. It does not turn a positive test into a disease name.

---

## 4. Findings Against a Hypothesis

Actively hunt disconfirming data. This is the antidote to confirmation bias.

Ask: *What would make this explanation a poor fit?*

| Against | Meaning |
|---|---|
| Story does not match the usual time course | Different stage or different problem |
| Cannot reproduce the familiar symptom in the structure you blamed | Source hypothesis is weak |
| Neurological or system signs you did not expect | Promote must-not-miss |
| Treatment aimed at the limiter does nothing after a fair trial | Wrong limiter or wrong list (`reassessment.md`) |
| Two regions can each produce the symptom | Do not close; test the relationship (e.g. shoulder vs neck) |

**Worked thread — shoulder**

Against a simple “cuff tendinopathy” working idea: global passive loss in all directions; neck movements reproduce the arm pain; fever; progressive unexplained weakness; a fall onto the elbow with deformity. Any of those should stop the AI from writing a standard cuff programme as if the list were settled.

Document against-findings in the same breath as for-findings. A one-sided list is not a differential.

---

## 5. Similar Clinical Presentations

Many presentations overlap. Similarity is a reason to **slow down**, not to merge labels.

| Look-alikes (illustrative) | What often separates them *in reasoning* |
|---|---|
| Cuff-related pain vs early stiffness pattern | External-rotation / global passive loss vs load-through-range |
| Cuff-related pain vs cervical referral | Neck movement / neuro findings vs local load |
| Radicular pain vs referred somatic pain | Hard neuro signs vs no hard neuro signs |
| Acute sprain vs fracture / serious bony injury | Trauma energy, bony tenderness, inability to bear load — Ottawa-style *rules* are screens, not AI diagnoses |
| Deconditioning after TKA vs infection / DVT | Fever, calf signs, wound — escalate, do not “push quad sets” |
| Falls from weakness vs vestibular vs syncope | System screen; not a balance-pad first |

Physiopedia (MSK reasoning): be as alert to **what does not fit** as to what does. No single framework covers every case.

**AI rule:** when two common patterns remain plausible, say so and name the next discriminator (one question or one safe test). Do not average them into a mixed protocol that treats neither.

---

## 6. Red Flags

Red flags **raise suspicion**. They are not diagnoses (IFOMPT / Finucane et al., 2020; Goodman & Snyder). Combinations and context beat single ticks.

This file only states how flags enter *differential* reasoning. The action cards live in `07_red_flags_and_precautions/`.

**How to use them here**

1. Screen at first contact **and** on review (NICE NG59: new or changed symptoms)
2. If a cluster is present, **must-not-miss stays at the top** of the list
3. Do not start a routine plan to “see if it settles”
4. Do not tell the person they have the serious disease — tell them why review is needed and how soon

**Examples of how a flag changes the differential (not a full list)**

| Cue cluster | What it does to the list |
|---|---|
| Night pain + unexplained weight loss + cancer history | Malignancy concern rises; exercise plan pauses |
| Saddle anaesthesia / bladder-bowel change / progressive leg weakness | Cauda equina concern — emergency path, not “core stability” |
| Fever + recent surgery or injection + hot joint | Infection concern |
| Chest pain / breathlessness / sweating with arm symptoms | Visceral / cardiac concern — not an MSK shoulder plan |
| Calf swelling, chest pain post-op | VTE concern |

Yellow / orange / blue / black flags change **prognosis and support**, not usually the emergency list. They still belong in the explanation (“high fear may be maintaining disability”) without being used as a way to dismiss red flags.

---

## 7. When Differential Diagnosis Is Outside Physiotherapy Scope

Some questions are **not** for the AI or the treating physiotherapist to settle.

Out of scope to *conclude*:

- Cancer type, infection organism, fracture classification, surgical indication
- Whether an MRI “proves” the pain source
- Psychiatric diagnosis (orange flags: recognise impact, do not label)
- Cardiac, pulmonary, abdominal, or vascular events

In scope to *notice and hand on*:

- “This does not behave like a mechanical physiotherapy problem”
- “These features are consistent with a need for medical / emergency review”
- “Physiotherapy can continue / must pause until X is reviewed”

APTA / professional scope: physiotherapists diagnose *within* the movement system and refer when the presentation suggests disease they cannot safely manage. TheraLink is stricter: the **AI does not issue a medical diagnosis at all**.

If the user (or the patient-facing copy) asks “do I have a torn cuff / cancer / thrombosis?”, the answer is a differential *consideration* plus a human clinician — never a yes/no disease label.

---

## 8. When to Refer

Referral is a reasoning outcome, not a failure of physiotherapy.

| Situation | Output |
|---|---|
| Emergency cluster (CES, ACS, stroke, anaphylaxis, etc.) | Stop. Local emergency pathway. Safety-net. |
| Urgent but not immediately life-threatening (possible fracture, infection, progressive neuro) | Same-day / urgent medical or advanced-practice review. No routine loading. |
| Unclear, not fitting, not improving after a fair trial | Therapist review; consider GP / specialist. See `reassessment.md`. |
| Needs imaging or injection decision | Name the *reason* for another professional; do not order or prescribe. |
| Mental-health crisis | Appropriate urgent mental-health / emergency path — not more education handouts |

NICE NG59: if serious underlying pathology is suspected, follow the relevant NICE guideline (metastatic cord compression, spinal injury, spondyloarthritis, suspected cancer). Do not “treat the back and wait.”

**Worked thread — shoulder**

Refer / escalate rather than refine the exercise if: trauma with loss of contour; unexplained systemic features; progressive true weakness; cardiac-sounding chest/arm pain; or the therapist already needed a medical opinion and it has not happened.

When referring, state: **concern, key findings, urgency, what physiotherapy will pause or continue**.

---

## 9. Avoiding Premature Conclusions

Premature closure is the most important differential error for an LLM.

**Do not close when**

- Only one cue supports the label
- You have not asked what would disprove it
- Irritability or safety data are missing (`assessment-reasoning.md` §10)
- The person has not been examined (or the exam is a guess from text)
- A previous clinician’s label is the only source
- Two sessions of treatment have not been given a fair test *and* you are already escalating the diagnosis language

**Allowed closing language (still provisional)**

- “Most consistent with a mechanical, load-related shoulder problem on current information”
- “Stiffness pattern is more prominent than load-through-range”
- “Cannot yet distinguish shoulder from neck — next discriminator is…”

**Forbidden closing language**

- “You have a rotator cuff tear”
- “This is definitely frozen shoulder, week 6 protocol”
- “The MRI shows a disc, so that is the pain”

Imaging can change *safety* (fracture, tumour) without identifying the pain source. Degenerative scan findings are common in people with no pain.

Edwards et al.: experts use pattern recognition on typical cases. The AI should **show its working** even when the pattern looks typical, so a therapist can disagree.

---

## 10. Updating Clinical Hypotheses

The list is alive. Every new cue should be allowed to promote, demote, or replace an item.

| New information | Update |
|---|---|
| Disconfirming exam | Demote or drop that hypothesis |
| Red-flag cluster appears on visit 3 | Promote must-not-miss; pause routine care |
| Asterisk improves as predicted | That limiter hypothesis is strengthened — still not a disease proof |
| Asterisk unchanged after fair dose | Re-open the list (wrong limiter vs wrong problem vs wrong scope) |
| New region of symptoms | Add a hypothesis; do not force it into the old one |

HOAC II Part 2 and Jones’s model: hypothesis testing continues through treatment, not only through the first exam.

**How to write an update**

1. Previous working set  
2. What was predicted  
3. What happened  
4. New set and new action (treat / modify / refer)

If nothing would ever change the AI’s first label, it is not reasoning. It is a stamp.

---

## 11. References

### How this file used sources

| Source | Used for |
|---|---|
| Clinical reasoning literature | Multiple hypotheses; errors of premature closure |
| NICE / IFOMPT | Alternative diagnoses; red flags as suspicion, not diagnosis |
| Physiopedia | Overlapping presentations; diagnosis ≠ movement diagnosis |
| Physiotutors | Tests as discriminators, not labels |
| `07_red_flags_and_precautions/` | Action cards when suspicion is high |
| TheraLink physiotherapists | Still empty |

### Core references

1. Jones MA. Clinical reasoning in manual therapy. *Phys Ther.* 1992;72(12):875–884.  
   https://doi.org/10.1093/ptj/72.12.875

2. Edwards I, Jones M, Carr J, Braunack-Mayer A, Jensen GM. Clinical reasoning strategies in physical therapy. *Phys Ther.* 2004;84(4):312–330.

3. Rothstein JM, Echternach JL, Riddle DL. HOAC II. *Phys Ther.* 2003;83(5):455–470.

4. Finucane LM, et al. International Framework for Red Flags for Potential Serious Spinal Pathologies. *J Orthop Sports Phys Ther.* 2020. (IFOMPT)  
   https://www.jospt.org/doi/10.2519/jospt.2020.9971

5. NICE NG59. Think about alternative diagnoses; refer using relevant NICE pathways when serious pathology is suspected.  
   https://www.nice.org.uk/guidance/ng59

6. Physiopedia. *Clinical Reasoning for Musculoskeletal Practice.*  
   https://www.physio-pedia.com/Clinical_Reasoning_for_Musculoskeletal_Practice

7. Physiopedia. *Clinical Reasoning for Classification and Diagnosis.*  
   https://www.physio-pedia.com/Clinical_Reasoning_for_Classification_and_Diagnosis

8. Physiopedia. *An Introduction to Red Flags in Serious Pathology.*  
   https://www.physio-pedia.com/An_Introduction_to_Red_Flags_in_Serious_Pathology

9. Lin I, et al. Best-practice MSK care: screen red flags; selective imaging. *Br J Sports Med.* 2020.

10. Physiotutors. Clinical-test application (supporting only).  
    https://www.physiotutors.com/

### Still to add (therapist review)

- [ ] Clinic must-not-miss list by body region
- [ ] Phrases the product must never use (“you have X”)
- [ ] Local urgency numbers and who receives the referral
