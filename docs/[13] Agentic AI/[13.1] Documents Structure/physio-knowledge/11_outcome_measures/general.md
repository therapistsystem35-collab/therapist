# Outcome Measures

**Status:** starter / general  
**Use:** how TheraLink should choose, baseline, repeat, and interpret measures so progress is more than “they feel a bit better”  
**Not for:** full questionnaire copyright text, a catalogue of every published scale, or treatment recipes  
**Later files (if needed):** split by domain (`pain/`, `function/`, `disability/`, `mobility/`, `strength/`, `quality-of-life/`) once this general file is too large  
**Review:** TheraLink physiotherapists still need to add clinic default batteries, language versions, and “we always use X for Y”

Outcome measures are **not treatments**. They answer: *is the chosen plan producing meaningful change for this person?*

---

## How to use this file

Do **not** store a naked list (VAS, ODI, DASH, LEFS…). For each important measure, reason with this card:

| Field | What to capture |
|---|---|
| **Name** | Official title and abbreviation |
| **Purpose** | The decision this score is meant to support |
| **Target Population** | Who it was built or validated for |
| **Condition** | Typical use cases (not a diagnosis from the score) |
| **Domain Measured** | Pain, activity, disability, mobility, strength, balance, QoL, confidence… |
| **Administration** | PROM vs performance; time; equipment; who scores it |
| **Scoring** | Direction (higher = better or worse), range, how a total is made |
| **Interpretation** | What a high / low / unchanged score usually means |
| **MCID** | Smallest change patients/clinicians treat as worthwhile — **population-specific** |
| **Reliability** | Repeatability (test–retest, inter-rater) in relevant groups |
| **Validity** | Does it measure the intended construct in this population? |
| **Responsiveness** | Can it detect real change when change happens? |
| **Recommended Timing** | Baseline, review interval, discharge |
| **Limitations** | Floor/ceiling, language, copyright, poor fit, weak psychometrics |
| **Source** | Guideline, developer, or COSMIN-standard paper |

**The reasoning chain**

```
patient condition + goals
    → choose a measure that matches the domain you intend to change
        → establish a baseline (same conditions you will retest)
            → treat
                → reassess the same measure the same way
                    → interpret change (error vs meaningful vs goal)
                        → progress, hold, regress, or change the plan
```

**Hard rules for the AI**

1. A famous scale is not automatically the right scale. Match **domain + population + goal**.
2. If a **condition guideline names a measure** (VISA-A, STarT Back, ANPT core set), use that or a documented equivalent — do not invent a new one.
3. One well-chosen measure plus a comparable clinical sign beats a stack of unused questionnaires.
4. Never quote a single MCID as if it were a universal law. It depends on population, baseline, and how it was calculated.
5. A change smaller than the **MDC / SEM** may be measurement noise. A change larger than MDC but smaller than MCID may be real but not yet *worth it* to the person.
6. Do not reproduce copyrighted item text. Name the instrument and how to score it; do not print the full questionnaire.
7. Scores do not replace red-flag screening, consent, or the person’s stated goals.
8. COSMIN is the evidence standard for claiming a PROM is “validated.” Content validity comes first.

---

## 1. Purpose of Outcome Measures

An outcome measure is a **standard way to capture a domain** so that two sessions can be compared.

After you have a score, you should be able to say:

1. Where did this person start (baseline)?
2. What were we trying to change (pain, walking, work, falls confidence)?
3. Did the number move more than error?
4. Did the person notice a difference that matters to them?
5. Should the plan stay, progress, regress, or stop?

Lin et al. (2020) listed **validated outcome measures and planned review** among the consistent recommendations of high-quality MSK guidelines. NICE NG59 uses risk tools (for example STarT Back) to set *intensity of care*, which is related but not the same as tracking recovery.

**What this is for**

- Make goals measurable
- Compare like with like over time
- Communicate progress to the person, the team, and (later) the product
- Notice stalled care early

**What this is not for**

- Proving a diagnosis
- Replacing the history or a safety screen
- Ranking therapists
- Treating the questionnaire instead of the person

If you cannot say *which decision the score will change*, do not collect it.

---

## 2. Types of Outcome Measures

Group measures by **who reports** and by **ICF domain**. Both matter.

| Type | Who produces the number | Examples | Typical strength | Typical limit |
|---|---|---|---|---|
| **PROM** (patient-reported) | The person | NPRS, ODI, DASH, LEFS, ABC, EQ-5D | Captures lived difficulty and pain | Recall, mood, literacy, social desirability |
| **Performance-based** | Observed task | TUG, 10MWT, 6MWT, 5TSTS, hop tests | Standard conditions; less “how I feel today” | Clinic environment ≠ home; learning effect |
| **Clinician-rated impairment** | Therapist | MMT, goniometry, Berg | Repeatable if protocol is tight | May not equal daily function |
| **Patient-specific** | Person names their tasks | PSFS | Highest relevance to *this* goal | Harder to compare across people |
| **Risk / prognostic** | Screening tool | STarT Back | Guides package size | Not a recovery score by itself |
| **Clinimetric / capacity** | Lab or device | dynamometry, VO₂ | Precise | Not always available or needed |

ICF mapping (same language as `01_conditions/`):

| ICF idea | Measure examples |
|---|---|
| Body function (pain, strength) | NPRS, MMT, handheld dynamometry |
| Activity | TUG, 10MWT, LEFS items, 5TSTS |
| Participation | work items on ODI/DASH; QoL tools |
| Personal factors / confidence | ABC, fear-avoidance scales |
| Environment | rarely captured by clinic scores — ask separately |

A person can improve on a PROM and not on a walk test (or the reverse). That gap is information, not a broken scale.

---

## 3. Pain Measures

Pain intensity is one domain. It is **not** the whole outcome.

Collect intensity **and** context: rest, worst, best, during the key task, and 24-hour behaviour. `02_assessments/` owns the pain interview. This file owns the **standard score**.

### Numeric Pain Rating Scale (NPRS)

- **Name:** Numeric Pain Rating Scale (NPRS / NRS)
- **Purpose:** Quantify pain intensity so change can be tracked
- **Target Population:** Adults who can understand a 0–10 scale (children need a different tool)
- **Condition:** Cross-cutting; widely used in MSK, post-op, neuro
- **Domain Measured:** Pain intensity (body function)
- **Administration:** Verbal or written. Ask a defined window (now / last 24 hours / average / worst / during named task). Same wording every time.
- **Scoring:** 0 = no pain, 10 = worst imaginable. Higher = worse.
- **Interpretation:** Use the *same* anchor (e.g. “average last 24 h” or “pain during squat”). Do not compare “now” at visit 1 with “worst ever” at visit 4.
- **MCID:** Population-specific. Common teaching values: about **2 points** or **~30%** reduction in many MSK/chronic-pain samples (Childs et al. 2005 LBP: MDC ~2; MCID ~1.5 at 1 week, ~2.2 at 4 weeks. Farrar et al. 2001 chronic pain: ~1.7 points or ~28%. Salaffi et al. 2004 chronic MSK: ~1 point or 15%. Michener et al. 2011 shoulder: ~2.2). Prefer the value from the closest population.
- **Reliability:** Acceptable test–retest in MSK samples when the question is standardised (Stratford & Spadoni 2001 and later reviews).
- **Validity:** Convergent with VAS; measures *intensity*, not function or neuropathic quality.
- **Responsiveness:** Usually good for acute/irritable pain; weaker when pain is stable and the goal is function.
- **Recommended Timing:** Every visit if pain is a primary target; otherwise at planned reviews with the functional measure.
- **Limitations:** Ignores interference, mood, and meaning. A drop from 8 to 6 can still leave the person unable to work. Ceiling if they always say 10.
- **Source:** Childs et al. 2005; Farrar et al. 2001; RehabMeasures NPRS summary

### Visual Analogue Scale (VAS)

- **Name:** Visual Analogue Scale (VAS)
- **Purpose:** Same as NPRS — intensity on a continuous line
- **Target Population:** People who can see and mark a line
- **Condition:** Cross-cutting
- **Domain Measured:** Pain intensity
- **Administration:** Typically 100 mm line, “no pain” to “worst imaginable.” Measure in mm.
- **Scoring:** 0–100 mm (or 0–10 cm). Higher = worse.
- **Interpretation:** Treat like NPRS only if the **same** scale is repeated. Do not convert casually between VAS mm and NPRS points in the record without stating the method.
- **MCID:** Often in the same ballpark as NPRS (~10–20 mm or ~15–30% in many pain trials). Quote the paper for that population.
- **Reliability / Validity / Responsiveness:** Similar to NPRS when administration is standardised.
- **Recommended Timing:** As for NPRS
- **Limitations:** Needs printing/screen accuracy; harder by phone than NPRS.
- **Source:** Williamson & Hoggart 2005 (comparison of pain scales)

**How this changes the plan:** pain down, function flat → keep loading toward the task. Function up, pain similar → still progress (this is common and valid). Pain up *and* new red flags → stop and screen (`07_red_flags_and_precautions/`).

Do **not** use NPRS alone as the only outcome for a participation goal (“return to work,” “walk to the shop”).

---

## 4. Function Measures

Function measures ask: *what can the person do?* They sit closer to goals than a pain number.

### Lower Extremity Functional Scale (LEFS)

- **Name:** Lower Extremity Functional Scale (LEFS)
- **Purpose:** Initial function, progress, and outcome across many lower-limb problems
- **Target Population:** Adults with lower-extremity MSK conditions (OA, TKA/THA, trauma, etc.)
- **Condition:** Hip, knee, ankle/foot, and general LE MSK — not a spine-disability tool
- **Domain Measured:** Activity / lower-limb function
- **Administration:** PROM. 20 items: “Today, do you or would you have any difficulty at all with…” 0–4 per item.
- **Scoring:** 0–80. **Higher = better function.**
- **Interpretation:** Low scores = more limitation. Compare to *this person’s* baseline, not a universal “normal.”
- **MCID / MDC:** Binkley et al. 1999: MDC and MCID commonly cited around **9 points** (later papers often 9–12). Use the value that matches your population.
- **Reliability:** High test–retest in the original mixed MSK sample.
- **Validity:** Developed against SF-36; correlates with WOMAC-PF / HOOS / KOOS in joint-specific groups (not a replacement when the guideline wants a joint tool).
- **Responsiveness:** Designed to detect change; watch ceiling in high-function athletes (they may need hop tests / sport scales).
- **Recommended Timing:** Baseline, ~2–4 weeks, discharge (or when the goal is checked)
- **Limitations:** Western-activity flavour; language/culture versions differ. Weak fit if the problem is lumbar radiculopathy with only incidental leg pain — then a spine tool may be better.
- **Source:** Binkley et al. *Phys Ther* 1999; JOSPT Achilles 2024 allows FAAM or LEFS

### Disabilities of the Arm, Shoulder and Hand (DASH / QuickDASH)

- **Name:** DASH (30 items); QuickDASH (11 items)
- **Purpose:** Symptoms and activity limitation of the **upper limb as a unit**
- **Target Population:** Adults with one or more UE MSK disorders
- **Condition:** Shoulder, elbow, wrist/hand — not a neck-disability index
- **Domain Measured:** Activity / UE disability
- **Administration:** PROM. 5-point Likert. Optional work and sport/music modules.
- **Scoring:** 0–100. **Higher = more disability.** Need enough completed items (follow official Institute for Work & Health rules).
- **Interpretation:** Falling score = improvement. Optional modules are scored separately — do not mix them into the main score.
- **MCID:** Heterogeneous. Franchignoni et al. 2014 often cited (~10–11 DASH; higher for QuickDASH). A 2024 meta-analysis of anchor-based studies: pooled MCID about **11 DASH** and **12 QuickDASH**, with a practical range roughly **12–14 DASH** and **12–15 QuickDASH** once MDC is considered. Do not use “10 points” as dogma.
- **Reliability:** High (DASH ICC often ~0.96; QuickDASH ~0.90 in cited samples).
- **Validity:** Broad UE construct; may miss a very local hand or shoulder sport demand.
- **Responsiveness:** Good in mixed UE MSK; QuickDASH is shorter and often similar.
- **Recommended Timing:** Baseline, review, discharge
- **Limitations:** Copyright/official scoring; not for isolated neck pain. Ceiling/floor in very high- or low-function people.
- **Source:** Institute for Work & Health (official DASH); Franchignoni 2014; 2024 DASH/QuickDASH MCID meta-analysis

### Patient-Specific Functional Scale (PSFS)

- **Name:** Patient-Specific Functional Scale (PSFS)
- **Purpose:** Measure the activities *this person* nominated
- **Target Population:** Wide MSK use; useful when a generic scale is too blunt
- **Condition:** Any, if they can name 1–5 limited activities
- **Domain Measured:** Patient-nominated activity
- **Administration:** Person lists important limited activities and rates each 0–10 (0 unable, 10 able as before). Repeat the **same** activities.
- **Scoring:** Mean or individual item scores. **Higher = better.**
- **Interpretation:** Best for “can I do *my* task?” Not for comparing two different people’s lists.
- **MCID:** Often about **2–3 points** per activity in MSK samples — confirm for the population.
- **Reliability:** Good when activities stay fixed.
- **Validity:** High face validity; content is the person’s own.
- **Responsiveness:** Often high because items are relevant.
- **Recommended Timing:** Baseline and every planned review; do not swap activities mid-episode without noting it
- **Limitations:** Cannot pool easily across a clinic. People under- or over-shoot what is “normal.”
- **Source:** Stratford et al. original PSFS work; later MSK validation papers

**How this changes the plan:** if the goal is “walk to the shop,” a walk test or PSFS item beats a generic pain score. If the guideline names VISA-A or FAAM, those outrank a random function scale.

---

## 5. Disability Measures

Disability questionnaires mix activity and participation. They answer “how much is life restricted?” — not “which structure is injured.”

### Oswestry Disability Index (ODI)

- **Name:** Oswestry Disability Index (ODI / Oswestry Disability Questionnaire). Several versions exist (original vs modified).
- **Purpose:** Perceived disability from low back pain
- **Target Population:** Adults with LBP / lumbar disorders
- **Condition:** Low back pain ± leg symptoms — not a generic “pain scale”
- **Domain Measured:** Disability / activity-participation related to LBP
- **Administration:** PROM. 10 sections (pain, personal care, lifting, walking, sitting, standing, sleeping, sex or social life depending on version, travelling, social life).
- **Scoring:** Usually 0–100% (or 0–50 raw × 2). **Higher = more disability.** State which version.
- **Interpretation:** Directional bands (minimal / moderate / severe) exist in teaching texts — use them loosely. Within-person change matters more than the band name.
- **MCID:** Often taught as **~10 points** or **~30%** improvement. Published estimates range widely (about 6–10 in older papers; some surgical/spine clinic methods give much higher values). Schwind et al. showed that **different ODI MCID rules change who counts as “improved.”** Always name the threshold you used.
- **Reliability:** Adequate in many LBP samples; version differences matter.
- **Validity:** Classic LBP disability tool; not a red-flag instrument.
- **Responsiveness:** Generally responsive in moderate disability; floor in very disabled people, ceiling in high-function LBP.
- **Recommended Timing:** Baseline and planned review (not every session unless short-form workflow exists)
- **Limitations:** Item wording and sex/social-life variants. Poor if the main problem is neck, or if literacy is low. Do not diagnose CES from a bladder item — use `07_`.
- **Source:** Fairbank & Pynsent; modified versions in PT literature; MCID heterogeneity papers

### Neck Disability Index (NDI)

- **Name:** Neck Disability Index (NDI)
- **Purpose:** Perceived disability from neck pain
- **Target Population:** Adults with neck pain
- **Condition:** Nonspecific neck pain, radiculopathy (with caution), post-whiplash research
- **Domain Measured:** Neck-related disability
- **Administration:** PROM. 10 items, similar structure to ODI.
- **Scoring:** 0–50 raw or 0–100%. **Higher = worse.**
- **Interpretation:** Track change; do not over-read a single band.
- **MCID:** Commonly cited **~5–10 points** (raw 0–50); some authors recommend using MDC (~10) so change exceeds error (Young et al. and reviews). Median estimates in some spine-clinic papers are higher and inconsistent — treat NDI MCID as **unstable across studies**.
- **Reliability:** Reasonable test–retest in many samples; overall psychometrics have been criticised.
- **Validity:** Most-used neck PROM; not a myelopathy or vascular screen.
- **Responsiveness:** Variable; less trustworthy than a well-validated region tool in some reviews.
- **Recommended Timing:** Baseline and review
- **Limitations:** Inconsistent MCID; questionable properties in some syntheses. Add a performance or PSFS task if NDI is ceilinged.
- **Source:** Vernon & Mior; later psychometric reviews; PROMIS comparison papers

**How this changes the plan:** disability score stuck, pain down → the limiter may be fear, work, or deconditioning, not “need more massage.” Disability worse with new neurology → safety first.

---

## 6. Mobility Measures

Mobility measures are usually **performance tests**. Standardise distance, shoes, aid, and instructions.

### Timed Up and Go (TUG)

- **Name:** Timed Up and Go
- **Purpose:** Basic mobility — stand, walk a short distance, turn, sit
- **Target Population:** Older adults, many neuro and MSK groups
- **Condition:** Falls risk context, post-op, frailty, general mobility goals
- **Domain Measured:** Activity (sit-to-stand + gait + turn)
- **Administration:** Rise from a chair, walk 3 m, turn, return, sit. Time in seconds. Same chair height and aid every time.
- **Scoring:** Seconds. **Lower = better.**
- **Interpretation:** Useful for change and for “can they do a basic transfer-walk.” Cut-offs for falls vary by setting — do not treat one number as a diagnosis of “will fall.”
- **MCID / MDC:** Population-specific (examples in older / lumbar-surgery samples often a few seconds; do not import a 4.9 s MDC into a young athlete).
- **Reliability:** High when protocol is fixed.
- **Validity:** Concurrent with other mobility tests; not a balance-only test.
- **Responsiveness:** Good in slower older adults; ceiling in fit people (too easy).
- **Recommended Timing:** Baseline, review, discharge — **same conditions**
- **Limitations:** Ceiling effect; cognitive cueing changes the time; not in the ANPT *core set* as a must-use (they preferred 5TSTS, 10MWT, 6MWT, BBS, FGA, ABC).
- **Source:** Podsiadlo & Richardson 1991; later MDC/MCID papers by population

### 10-Metre Walk Test (10MWT)

- **Name:** 10-Metre Walk Test (comfortable and/or fast speed)
- **Purpose:** Gait speed
- **Target Population:** Adults with neuro conditions who can walk (ANPT core set); also MSK/geriatric
- **Condition:** Stroke, incomplete SCI, PD, and others with a walking goal
- **Domain Measured:** Walking speed (activity)
- **Administration:** Timed middle portion of a walkway (follow the ANPT/Quinn-adapted protocol). Document aid and assistance. If they cannot walk now but walking is a goal, ANPT: document **0 m/s**.
- **Scoring:** m/s. **Higher = better.**
- **Interpretation:** Community vs household speed bands exist in stroke literature (e.g. ~0.4 and ~0.8 m/s teaching cut-offs) — use as context, not destiny.
- **MCID:** Often ~**0.10–0.16 m/s** in stroke samples (confirm paper). Must exceed session-to-session error.
- **Reliability:** Excellent in many chronic neuro samples (ANPT: strong recommendation).
- **Validity:** Strong relationship to community walking in neuro rehab.
- **Responsiveness:** Good when walking is the goal.
- **Recommended Timing:** Admission, discharge, and when feasible in between; same conditions
- **Limitations:** Needs space; not for people with no walking capacity and no walking goal.
- **Source:** ANPT Core Set CPG 2018 (Moore et al., *JNPT*)

### 6-Minute Walk Test (6MWT)

- **Name:** 6-Minute Walk Test
- **Purpose:** Walking distance / endurance
- **Target Population:** Neuro (ANPT), cardio-pulmonary, post-op deconditioning
- **Condition:** Stroke, SCI, COPD, heart failure, general endurance goals
- **Domain Measured:** Walking distance (activity / capacity)
- **Administration:** Standard ATS / ANPT-adapted path, timing, and encouragement. Monitor vitals when indicated. If unable to walk: ANPT documents **0 m** when walking is still a future goal.
- **Scoring:** Metres in 6 minutes. **Higher = better.**
- **Interpretation:** Compare to *this* baseline and to MDC/MCID for that diagnosis — not to a healthy-adult norm unless that is the goal.
- **MCID / MDC (examples, not universal):** Chronic stroke MDC/MCID often ~**34–37 m**; subacute MDC larger (~61 m); Fulk & He 2018: MCID ~**44 m** if baseline speed <0.40 m/s and ~**71 m** if ≥0.40 m/s (2–6 months post-stroke, able to walk 3 m). SCI and pulmonary values differ.
- **Reliability:** Excellent in many chronic samples.
- **Validity:** Distance is not the same as quality or dual-task safety.
- **Responsiveness:** Good for endurance goals.
- **Recommended Timing:** Same as 10MWT
- **Limitations:** Space, oxygen, cardiac risk. “Unable to administer” if the walkway is impossible — do not fake a score.
- **Source:** ATS 6MWT statement; ANPT 2018; Fulk & He 2018

**How this changes the plan:** speed up, distance flat → add endurance. Distance up, they still fall → add balance/confidence (BBS/FGA/ABC), not only more walking volume.

---

## 7. Strength Measures

Strength outcomes must be **specific enough to change the plan**. “4/5 globally” is a weak outcome.

| Approach | What it gives you | Limit |
|---|---|---|
| MMT (0–5) | Crude screen | Ceiling in strong people; ordinal |
| Reps to fatigue / RM | Clinic-friendly load | Technique and motivation
| Handheld / isokinetic dynamometry | Newtons or torque | Equipment, tester strength |
| Functional strength | 5TSTS, heel-raise endurance, hop | Mixed with balance and pain |

### Five Times Sit-to-Stand (5TSTS)

- **Name:** Five Times Sit-to-Stand (5×STS)
- **Purpose:** Transfer / lower-limb functional strength
- **Target Population:** ANPT core set — adults with neuro conditions and transfer goals; also older adults, TKA
- **Condition:** Stroke, PD, general LE weakness
- **Domain Measured:** Transfer capacity (strength + speed + balance)
- **Administration:** Standard chair, arms folded if the protocol says so, five rises timed. Same chair every time.
- **Scoring:** Seconds. **Lower = better.** ANPT: score 0 if they cannot complete and transfers are still a goal (follow the core-set rule for missing tests).
- **Interpretation:** Slow times flag weakness, pain, or fear. Do not call it “quad strength only.”
- **MCID / MDC:** Condition-specific (stroke, PD, vestibular papers differ). Look up the closest sample.
- **Reliability:** Adequate when standardised (ANPT: best-practice recommendation).
- **Validity:** Related to transfers and falls literature — not a 1RM.
- **Responsiveness:** Useful when sit-to-stand is the goal.
- **Recommended Timing:** Admission / review / discharge with the core set
- **Limitations:** Painful knees, chair height, arm push, ceiling in athletes.
- **Source:** ANPT Core Set CPG 2018

Heel-raise endurance and hop-test batteries belong with **condition files** (Achilles, ankle, RTS). JOSPT Achilles 2024 names hop and heel-raise endurance beside VISA-A — that is a guideline pick, not a general “best strength test.”

**How this changes the plan:** MMT 5/5 but 5TSTS slow → train the task and power, not another isolated “quad set.” 5TSTS better but they still cannot climb their stairs → add a stair or PSFS item.

---

## 8. Balance Measures

Balance is not one construct. Separate **static/dynamic standing**, **walking balance**, and **confidence**.

ANPT 2018 core set (adults with neuro conditions who have goals and capacity to improve transfers, balance, and/or gait):

| Measure | Construct | Recommendation strength (CPG) |
|---|---|---|
| Berg Balance Scale (BBS) | Static/dynamic sitting and standing | Strong (Level I) |
| Functional Gait Assessment (FGA) | Dynamic balance while walking | Strong–moderate |
| ABC Scale | Balance confidence (PROM) | Strong (Level I) |
| 10MWT / 6MWT / 5TSTS | Speed, distance, transfers | Strong / moderate / best practice |

Use the **same conditions** at least at admission and discharge.

### Berg Balance Scale (BBS)

- **Name:** Berg Balance Scale
- **Purpose:** Standard tasks of sitting/standing balance
- **Target Population:** Older adults; many neuro groups who can attempt the items
- **Condition:** Stroke, PD, geriatric; not a sport agility test
- **Domain Measured:** Standing/sitting balance (no gait items)
- **Administration:** 14 items, 0–4 each, ~15–20 minutes. Follow official item rules.
- **Scoring:** 0–56. **Higher = better.**
- **Interpretation:** Low scores = more impairment. **Do not use BBS alone to rule falls in or out.** Cut-offs vary (elderly teaching values and stroke values differ; reviews: only moderate diagnostic accuracy for falls). Combine with history and ABC/FGA.
- **MCID / MDC:** Depends on baseline band (Donoghue et al.: larger MDC in mid-range scores). Quote the paper that matches the score band and population.
- **Reliability:** Very high intra- and inter-rater in many elderly/stroke samples (ICC often ~0.98).
- **Validity:** Content from geriatric experts; correlates with other function measures.
- **Responsiveness:** Good in impaired people; **ceiling** in community-dwelling high-function adults (use FGA / Mini-BESTest / sport tests).
- **Recommended Timing:** ANPT: admission, discharge, and when feasible between
- **Limitations:** No gait; ceiling; time. A score of 56 is not “will never fall.”
- **Source:** Berg et al.; ANPT 2018; Physiopedia BBS (supporting); falls-accuracy reviews

### Activities-specific Balance Confidence Scale (ABC)

- **Name:** ABC Scale
- **Purpose:** How confident the person feels in balance-demanding activities
- **Target Population:** Older adults and neuro populations in the ANPT set
- **Condition:** Falls-related care, stroke, PD, vestibular (among others)
- **Domain Measured:** Balance confidence (personal factor / participation-adjacent)
- **Administration:** PROM. 16 items, 0–100% confidence. Mean score.
- **Scoring:** 0–100. **Higher = more confident.**
- **Interpretation:** Low ABC with a high BBS = fear may be the limiter. High ABC with a low BBS = possible poor insight — do not progress unsupervised.
- **MCID:** Population-specific; do not invent a single number.
- **Reliability / Validity / Responsiveness:** Strong support in the ANPT CPG for detecting change in confidence.
- **Recommended Timing:** With the core set
- **Limitations:** Cultural item fit; not a substitute for a performance test.
- **Source:** Powell & Myers; ANPT 2018

**How this changes the plan:** BBS up, ABC stuck → graded exposure and education, not only harder balance drills. Opposite pattern → skill practice and safety, not only reassurance.

---

## 9. Neurological Measures

Neurological *outcome* measures track **function and impairment over time**. They are not the emergency neuro screen in `07_`.

**ANPT core set first** when the person is an adult in neuro rehab with transfer/balance/gait goals (BBS, FGA, ABC, 10MWT, 6MWT, 5TSTS). Document 0 when they cannot complete a walking test but walking remains a goal.

Other common constructs (detail later in condition files):

| Construct | Example measures | Note |
|---|---|---|
| Stroke impairment | Fugl-Meyer (motor) | Time-consuming; training needed |
| Stroke function | FIM / Barthel / SIS | Setting-specific; FIM is licensed |
| PD | MDS-UPDRS (medical), Mini-BESTest | Do not pretend a physio owns the full UPDRS |
| SCI | ISNCSCI/ASIA (medical), 10MWT/6MWT | Walking tests only if relevant |
| Spasticity | Modified Ashworth | Ordinal, effort- and position-dependent |
| Sensation / neglect | Standard neuro exam, neglect batteries | Often impairment, not a PROM |

NICE NG236 (stroke) emphasises **needs-based** assessment, intensity of therapy, and specific screens (e.g. vision, hearing timelines) — it does not replace ANPT’s core functional set.

**How this changes the plan:** improving 10MWT with a new UMN cluster is **not** success — rescreen safety. Stable ASIA with rising 6MWT is progress in capacity.

---

## 10. Quality of Life Measures

QoL tools capture **broader health and participation**. They are blunt for a single-joint episode and useful when the goal is life, not centimetres of ROM.

| Measure | Domain | Scoring sketch | When it helps | Limit |
|---|---|---|---|---|
| EQ-5D-5L | Generic health utility | 5 dimensions + VAS | Service evaluation, multi-morbidity | May miss a local MSK change |
| SF-36 / SF-12 | Generic health | Subscales / PCS-MCS | Research, wide impact | Length (SF-36); licence |
| Condition QoL (e.g. stroke SIS, PDQ-39) | Disease-specific QoL | Varies | When the condition file says so | Not cross-condition |

Use a QoL tool when the person’s goal is “get my life back” or when a trial/service requires it. Do not add EQ-5D to every ankle sprain if PSFS + LEFS already match the goal.

MCID for generic QoL is **not** interchangeable with ODI or LEFS points.

---

## 11. Condition-Specific Measures

These win when a **guideline or the construct** is condition-bound.

| Measure | Typical use | Why it exists | Guideline hook |
|---|---|---|---|
| **VISA-A** | Mid-portion Achilles | Pain and function under tendon load | JOSPT Achilles 2024 |
| **FAAM** | Foot/ankle | Region function (ADL / sport subscales) | JOSPT Achilles 2024 (or LEFS) |
| **WOMAC / KOOS / HOOS** | Hip/knee OA | Pain, stiffness, function (and sport/QoL on KOOS/HOOS) | OA care; joint-specific trials |
| **SPADI / OSS** | Shoulder | Shoulder pain/disability | Use when DASH is too broad or the clinic standard is shoulder-specific |
| **STarT Back** | LBP first contact | **Risk of poor outcome** → intensity of package | NICE NG59 |
| **IKDC / KOOS-Sport** | Knee ligament / sport | Sport-level function | Later ACL/sports files |

STarT Back is a **stratification** tool, not a weekly recovery curve. Do not treat a falling STarT score as the only proof of success; still measure pain/function.

**Rule:** condition-specific + one participation/goal measure beats three overlapping generics.

---

## 12. Patient-Reported Outcome Measures

PROMs are questionnaires the **person** completes.

**Why they exist:** only the person knows pain, confidence, and whether shopping is possible at home.

**COSMIN order of importance** (Mokkink / Prinsen / 2024–2025 updates):

1. **Content validity** — items relevant, comprehensive, comprehensible for *this* construct and population. If content validity is insufficient, stop recommending the PROM.
2. Structural validity and internal consistency
3. Cross-cultural validity / measurement invariance
4. Reliability and **measurement error** (SEM, MDC/SDC, LoA)
5. Criterion validity (rare true gold standard)
6. Hypotheses for construct validity
7. **Responsiveness** (hypotheses or AUC ≥0.70 often used as “sufficient” in reviews)

**AI rules for PROMs**

- Same language version and same recall period every time
- Check missing items against the official scoring rules
- Do not complete the form *for* the person unless a permitted proxy process exists
- Literacy, vision, and culture can fake a “bad” or “good” score
- A PROM can improve because the person wants to please you — pair with a performance test when decisions are large (return to sport, discharge home)

---

## 13. Performance-Based Measures

Performance tests are **standard tasks** scored by time, distance, count, or rating.

**Why they exist:** they reduce “I think I could…” and show capacity in clinic.

**Rules**

- Write the protocol: distance, shoes, aid, encouragement, rest
- Repeat **identical** conditions (ANPT: same conditions at least twice in an episode)
- Expect a small **learning effect** on the second exposure — do not celebrate 0.5 s TUG as a miracle
- Stop for the exercise-safety signs in `07_` (chest pain, collapse, new neurology)
- Environment is part of the score (busy corridor ≠ quiet gym)

**When to pair PROM + performance**

| Situation | Pair |
|---|---|
| Knee OA | WOMAC or KOOS + 5TSTS or 6MWT |
| Stroke walking goal | ABC or SIS + 10MWT/6MWT |
| Achilles | VISA-A + heel-raise / hop |
| Falls | ABC + BBS or FGA (not BBS alone) |

If they conflict, believe **both**: capacity in clinic and performance at home can differ (ICF capacity vs performance).

---

## 14. Choosing the Appropriate Measure

Choose in this order:

1. **Safety** is already handled (`07_`). A score does not clear CES.
2. **What must change for this goal?** Pain, walking distance, overhead work, tendon load, falls confidence…
3. **Does a CPG name a measure?** Use it (VISA-A; ANPT core set; FAAM/LEFS; STarT Back for LBP *intensity*).
4. **Population fit:** age, language, cognition, sport vs household, floor/ceiling risk.
5. **Feasibility:** time, space, licence, the person can complete it.
6. **Measurement properties** in *this* population (COSMIN / PubMed), not a blog list.
7. **One primary + at most one complementary** (e.g. NPRS + LEFS, or 10MWT + ABC). More only if they answer different questions.

| Goal | Prefer | Avoid as the *only* measure |
|---|---|---|
| Less pain during a task | NPRS on that task + function/PSFS | Isolated rest NPRS |
| Lower-limb daily function | LEFS, KOOS/HOOS, FAAM | DASH |
| Upper-limb daily function | DASH/QuickDASH, SPADI | ODI |
| LBP disability | ODI, Roland–Morris | LEFS alone |
| Neck disability | NDI + task measure | DASH as the neck tool |
| Walk further / faster | 6MWT / 10MWT | EQ-5D alone |
| Fewer falls / more confidence | BBS or FGA **and** ABC | BBS cut-off as a crystal ball |
| Achilles load tolerance | VISA-A + heel-raise | Generic LEFS only |
| “My two tasks” | PSFS | A long generic they hate |

Do not pick ODI because “we always do ODI” for a shoulder. Do not pick Berg for a 22-year-old footballer.

---

## 15. Baseline Measurement

Baseline is the **first comparable score**, taken when the episode starts (or when a new goal starts).

**Do**

- Measure after you know it is safe to test
- Use the official instructions
- Record modifiers: aid, brace, pain during the test, language version, time of day if relevant
- Record the person’s current goal in the same note
- If they cannot complete a core walking test but walking is a goal, follow the CPG rule (ANPT: document 0)

**Do not**

- Baseline in a sloppy way you cannot repeat
- Take five questionnaires “for the file”
- Use a post-treatment score as if it were baseline
- Compare a phone NPRS “now” with a later “average weekly” without saying so

A missing baseline makes every later score anecdotal.

---

## 16. Reassessment

Reassessment repeats the **same measure in the same way**. It is not a new first exam (`10_clinical_reasoning/reassessment.md` owns the reasoning; this file owns the numbers).

| When | What to repeat | Why |
|---|---|---|
| Within session | Short comparable sign; sometimes NPRS on the task | Did today’s input help *now*? |
| Next session | Asterisks; skip long PROMs unless very short | Did it last? |
| Planned review (often 2–4 weeks, or CPG interval) | The chosen PROM/performance | Trajectory |
| Admission & discharge (neuro core set) | Full core set, same conditions | Episode change |
| New symptoms | Safety questions first, then measures | Do not “re-score ODI” instead of screening CES |

If the protocol changed (new walker, shorter walkway), **do not treat the delta as outcome**. Note it and reset a comparable baseline.

---

## 17. Interpreting Change

Read a delta in layers:

1. **Direction** — better, worse, or flat *for that scale’s scoring direction*
2. **Error** — is \|change\| > MDC/SEM for this measure and population?
3. **Meaning** — is it ≥ MCID *or* did the person meet their own goal (GPE / PSFS)?
4. **Other data** — function, swelling, red flags, adherence
5. **Decision** — progress / hold / regress / refer / change approach

| Pattern | Likely reading | Action |
|---|---|---|
| Δ > MCID, person agrees, no new flags | Meaningful improvement | Progress toward the next goal |
| Δ > MDC but < MCID | Real but small | Continue; do not claim “recovered” |
| Δ < MDC | Within noise | Do not celebrate or despair; wait or change method |
| PROM better, performance worse | Home confidence ≠ clinic capacity (or the reverse) | Investigate; do not pick the flattering number |
| Both worse | Plan failed or new driver | Reassess hypothesis; screen safety |
| Pain same, function much better | Valid success for a function goal | Progress capacity |
| Scores better, cannot do the life role | Wrong measure | Add participation / PSFS |

Never invert scoring in the narrative (“ODI rose, so they improved”).

---

## 18. Minimal Clinically Important Difference

**MCID** (also MIC — minimal important change) is the smallest difference that patients or clinicians treat as **worthwhile**.

It is **not**:

- A universal constant for that questionnaire
- The same as MDC
- Proof of treatment quality by itself
- A reason to ignore the person’s own “I can now dress”

**How MCIDs are made** (why they disagree)

| Method | Idea | Risk |
|---|---|---|
| Anchor-based | Compare score change to an external “better/worse” question | Depends on the anchor |
| Distribution-based | Fraction of SD, SEM | Statistical, not necessarily *important* |
| Percentage change | e.g. 30% pain reduction | Favours high baselines differently than raw points |

Schwind et al.: six different ODI MCID rules produced different “success” groups in the **same** patients.

**AI rules**

- Prefer an **anchor-based** MCID from the closest population, setting, and version
- State the value and the paper; if estimates conflict, give a **range** and do not pretend precision
- If MCID < MDC, a “meaningful” change might still be inside error — say so
- COSMIN: measurement error is more acceptable when SDC/LoA sits **below** MIC
- For individuals, also use **patient-perceived change** (PSFS, global rating)

Teaching starting-points (always override with a better-matched paper):

| Measure | Commonly cited individual-change ballpark |
|---|---|
| NPRS | ~2 points or ~30% |
| LEFS | ~9–12 points |
| DASH | ~11–14 points (meta-analysis range) |
| QuickDASH | ~12–15 points (meta-analysis range) |
| ODI | often ~10 points or ~30% — wide published range |
| NDI | ~5–10 raw points; some recommend ~10 to beat MDC |
| 6MWT (stroke) | tens of metres; depends on acuity and baseline speed |

---

## 19. Responsiveness

**Responsiveness** is the ability of a measure to **detect change over time** in the construct when change has occurred (COSMIN).

It is not “the scale is popular.”

- A reliable but unresponsive tool will look “stable” while the person recovers
- A noisy tool will look “changed” every visit
- Ceiling: high-function people have no room to improve (BBS 56, LEFS 80)
- Floor: severely limited people have no room to worsen on that scale
- COSMIN reviews often treat responsiveness as adequate when predefined hypotheses are supported (e.g. ≥75%) or AUC ≥0.70

**How this changes the plan:** if you expect large functional change in an athlete, do not use a household-ceiling scale. If you expect small pain change in persistent pain, lean on function and PSFS, not only NPRS.

---

## 20. Limitations of Outcome Measures

| Limitation | What it means | What to do |
|---|---|---|
| Reliability too low | Score jumps without real change | Standardise or pick another tool |
| Poor content validity | Items miss this person’s world | PSFS or a better-targeted PROM |
| Floor / ceiling | Scale cannot show change | Harder/easier test or different domain |
| Wrong population | MCID/validity from someone else | Do not import stroke 6MWT MCID to a sprinter |
| Language / culture | Official version missing | Use a validated translation or a performance test |
| Copyright / licence | Cannot legally host full text | Link/process; do not paste items into the AI |
| Time burden | Person or clinic skips it | Shorter form (QuickDASH) or one PSFS |
| Mood / desire to please | PROM moves, life does not | Pair with performance |
| Learning effect | Second TUG always faster | Same warm-up; do not over-interpret tiny gains |
| Construct mismatch | ODI for shoulder | Choose by domain |
| Cut-off misuse | “Berg <45 = faller” | Use history + more than one measure |
| MCID shopping | Picking the easiest threshold | Pre-specify the threshold |

A normal score does not mean nothing is wrong. An abnormal score does not name the tissue.

---

## 21. Documentation and Tracking

If the comparison cannot be reconstructed, the measure was wasted.

**Record every time**

- Instrument name **and version** (ODI original vs modified; DASH vs QuickDASH; language)
- Date, setting, tester
- Score and **direction** (include units: points, %, m, m/s, s)
- Protocol modifiers (aid, brace, chair, walkway, encouragement)
- Symptoms during the test
- The goal this score is tied to
- At review: raw change, whether it exceeds the **named** MDC/MCID, and the person’s view

**Tracking rules**

- Plot or list **the same scale** over time — do not switch ODI → Roland–Morris mid-episode without a reason
- Store baseline next to the latest score in the plan note
- Do not auto-generate “excellent progress” from a 1-point NPRS drop
- Do not generate a full new programme only because a PROM improved if red flags appeared
- TheraLink should prefer structured fields (measure, value, date) over prose-only scores

**Minimum useful trio for most MSK episodes**

1. One domain score that matches the goal (PROM or performance)
2. One comparable clinical sign (asterisk)
3. The person’s goal in functional words

---

## 22. References

### How this file used sources

| Source | Used for |
|---|---|
| Clinical guidelines (NICE, JOSPT, ANPT, Lin 2020) | Which measures to prefer for a named condition or neuro core set |
| COSMIN / *Qual Life Res* | Definitions: content validity first, reliability, error, responsiveness |
| PubMed / instrument papers | MCID, MDC, reliability — always population-bound |
| Official developers (IWH DASH, ATS 6MWT, ANPT protocols) | Administration and scoring rules |
| Physiopedia / RehabMeasures | Supporting summaries — not stronger than the primary paper |
| TheraLink physiotherapists | Still empty — clinic defaults below |

### Core references

1. Mokkink LB, Terwee CB, Patrick DL, et al. The COSMIN study reached international consensus on taxonomy, terminology, and definitions of measurement properties for health-related patient-reported outcomes. *J Clin Epidemiol.* 2010;63(7):737–745.

2. Prinsen CAC, et al. COSMIN guideline for systematic reviews of patient-reported outcome measures. *Qual Life Res.* 2018.  
   Updated: COSMIN systematic-review guideline version 2.0 (*Qual Life Res* 2024) and reporting guideline version 2.0 (*Qual Life Res* 2025).  
   https://www.cosmin.nl/

3. Lin I, et al. What does best practice care for musculoskeletal pain look like? Eleven consistent recommendations from high-quality clinical practice guidelines. *Br J Sports Med.* 2020. (validated outcome measures + review)

4. NICE. *Low back pain and sciatica in over 16s* (NG59). STarT Back / risk stratification; planned review.  
   https://www.nice.org.uk/guidance/ng59

5. Moore JL, et al. A core set of outcome measures for adults with neurologic conditions undergoing rehabilitation. *J Neurol Phys Ther.* 2018;42(3):174–220.  
   ANPT tools: https://www.neuropt.org/

6. Binkley JM, Stratford PW, Lott SA, Riddle DL. The Lower Extremity Functional Scale (LEFS). *Phys Ther.* 1999;79(4):371–383.

7. Institute for Work & Health. DASH / QuickDASH official scoring.  
   https://dash.iwh.on.ca/

8. Franchignoni F, et al. MCID of the DASH and QuickDASH. *J Orthop Sports Phys Ther.* 2014;44(1):30–39.  
   Later anchor-based meta-analysis: pooled MCID ~11 DASH / ~12 QuickDASH (2024).

9. Childs JD, Piva SR, Fritz JM. Responsiveness of the numeric pain rating scale in patients with low back pain. *Spine.* 2005.  
   Farrar JT, et al. Clinical importance of changes in chronic pain intensity. *Pain.* 2001.

10. Fairbank JCT, Pynsent PB. The Oswestry Disability Index. *Spine.* 2000. (and modified-ODI MCID heterogeneity: Schwind et al.)

11. Martin RL, et al. Achilles pain, stiffness, and muscle power deficits: midportion Achilles tendinopathy revision — 2024. *J Orthop Sports Phys Ther.* 2024. (VISA-A; FAAM or LEFS; hop / heel-raise)

12. ATS Committee on Proficiency Standards. ATS statement: guidelines for the six-minute walk test. *Am J Respir Crit Care Med.* 2002.  
    Fulk GD, He Y. MCID of the 6MWT in people with stroke. *J Neurol Phys Ther.* 2018.

13. Podsiadlo D, Richardson S. The timed “Up & Go.” *J Am Geriatr Soc.* 1991.

14. Berg K, et al. Measuring balance in the elderly. *Physiother Can* / later reliability papers; ANPT BBS protocol.

15. Powell LE, Myers AM. The Activities-specific Balance Confidence (ABC) Scale. *J Gerontol A Biol Sci Med Sci.* 1995.

16. NICE NG226 (OA), NG236 (stroke), NG249 (falls) — use the guideline’s named assessments when the condition file exists.  
    APTA TKA CPG 2026 — example of a condition CPG that expects measured change, not a required PROM list in this general file.

17. Physiopedia. Outcome-measure pages (DASH, LEFS, Berg, etc.) — supporting explanations only.  
    https://www.physio-pedia.com/

18. Shirley Ryan AbilityLab RehabMeasures Database. Measurement-property summaries (e.g. NPRS).  
    https://www.sralab.org/rehabilitation-measures

### Still to add (therapist review)

- [ ] Clinic default battery by presentation (LBP, shoulder, TKA, stroke, falls)
- [ ] Licensed / allowed instruments in the product (which PROMs may be shown)
- [ ] Language versions actually used
- [ ] Which MCID table TheraLink should display (pre-specified, not “best looking”)
- [ ] When the AI must refuse to interpret a score (wrong population, missing baseline, unsafe to test)
