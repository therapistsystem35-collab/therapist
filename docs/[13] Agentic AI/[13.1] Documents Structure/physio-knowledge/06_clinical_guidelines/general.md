# Clinical Guidelines

**Status:** starter / general  
**Use:** how TheraLink should read, store, and apply evidence-based physiotherapy guidelines when planning assessment and treatment  
**Not for:** inventing a protocol from a diagnosis name, treating a guideline as a prescription, or ignoring the person in front of you  
**Later files:** one guideline or condition per file, using the recommendation card below  
**Review:** TheraLink physiotherapists still need to add local pathway defaults, “we follow X over Y,” and product rules

This is one of the most important knowledge areas for the AI. Guidelines do not replace clinical reasoning. They tell the AI **what is recommended, for whom, how strongly, on what evidence, and what is discouraged**.

Never collapse a guideline into “exercise is useful.” Preserve the population, the intervention, the dose if given, the strength, and the exceptions.

---

## How to store a guideline recommendation

Use this card whenever a later file captures a specific recommendation. Leave a field blank only if the source did not give it. Do not invent a dose or a grade.

```
Condition:
Recommendation:
Recommendation strength:
Evidence level:
Population:
Recommended intervention:
Dosage / frequency:
Contraindications:
Exceptions:
Source:
Publication date:
```

That is the difference between:

- “Exercise is generally useful”
- “For adults with midportion Achilles tendinopathy and no presumed tendon frailty, the 2024 APTA CPG recommends tendon-loading exercise at least 3 times a week at an intensity as high as tolerated (should; first-line).”

---

## 1. Purpose of Clinical Guidelines

A clinical practice guideline (CPG) is a **systematically developed statement** to help clinicians and patients choose appropriate care in a defined situation (Institute of Medicine / Physiopedia).

Guidelines exist to:

1. Translate a large evidence base into **actionable recommendations**
2. Reduce unwarranted variation (two similar patients getting opposite plans for no reason)
3. Increase use of interventions that help, and reduce use of those that do not
4. Make the evidence transparent (what we know, how sure we are, what we should not do)
5. Support shared decisions — not to remove the person from the plan

APTA’s CPG process manual: a guideline is **not** a one-size-fits-all protocol. It evaluates the literature and the likely benefits and harms of options. The clinician still combines that with expertise and the person’s values.

**What a guideline is not**

| A guideline is | A guideline is not |
|---|---|
| A framework for a defined population | An automatic home-exercise printout |
| Graded advice (should / consider / do not) | A legal order that ignores context |
| Current at the publication or review date | Permanent truth |
| Better than anecdote when quality is high | Better than the person if they are outside the population |

**Key point for TheraLink:** start from the relevant guideline, then adapt. Do not start from habit and sprinkle a citation on afterwards.

---

## 2. Evidence-Based Physiotherapy

Evidence-based physiotherapy is **best available research + clinical judgement + patient values and circumstances** (Sackett; APTA; Physiopedia EBP page).

World Physiotherapy and APTA treat this as a professional obligation, not a style preference.

The three parts must stay together:

| Part | What it answers | If you drop it |
|---|---|---|
| Research / guideline | What usually helps or harms *this kind of problem* | Opinion-only care, gadgets, fashion |
| Clinical judgement | Is this person in that population? Safe? Ready? | Cookbook care that misses red flags or irritability |
| Patient values | What they will do, fear, want, and can access | A perfect plan nobody follows |

Physiopedia’s EBP page is useful for the *idea*. PubMed and the guideline itself are useful for the *claim*. Physiotutors is useful for *how a test or exercise looks in the room*. Do not treat a tutorial video as a CPG.

**How this changes the plan**

- A strong recommendation in the right population is the default starting point
- A person who cannot do that intervention (pain, fear, access, culture, comorbidity) still needs a plan — adapted, not abandoned
- “We have always done ultrasound” is not evidence-based physiotherapy

---

## 3. Levels of Evidence

Evidence **level** (or certainty) is how confident we can be that the estimated effect is roughly right. It is **not** the same as how strongly the panel recommends the action.

### Common hierarchies (design)

Higher usually beats lower **when the studies are well done and answer the same question**:

| Typical rank | Design | What it can support |
|---|---|---|
| Highest | Systematic review / meta-analysis of RCTs | Consistent effect across trials |
| High | Single high-quality RCT | Efficacy under trial conditions |
| Moderate | Lesser RCTs, prospective cohorts | Direction of effect; more bias risk |
| Lower | Case-control, case series | Association, rare events, hypothesis |
| Lowest | Expert consensus, textbooks, mechanism | What to do when trials are missing |

Oxford CEBM and APTA/JOSPT levels follow this idea (Level I reviews/RCTs down to Level V expert opinion). A beautiful narrative is still Level V.

### GRADE certainty (used by WHO, NICE methods, many modern CPGs)

| Certainty | Meaning |
|---|---|
| High | Further research is unlikely to change confidence in the effect |
| Moderate | Further research may change confidence or the estimate |
| Low | The true effect may be substantially different |
| Very low | Very uncertain; estimate is a weak guide |

Certainty is **downgraded** for risk of bias, inconsistency, indirectness (wrong population or intervention), imprecision, and publication bias. It can be **upgraded** for large, consistent observational effects.

**Key point for TheraLink:** “Level I” or “low certainty” describes the *research*, not the *patient*. Low-certainty evidence can still support a conditional recommendation if benefits look larger than harms and the alternative is harmful rest.

---

## 4. Strength of Recommendations

Recommendation **strength** is how confident the panel is that following the advice does more good than harm **for the stated population**.

Strength is built from: certainty of evidence, size of benefit vs harm, variability in patient values, resources, equity, and feasibility (GRADE). That is why a moderate-certainty finding can be a strong “do not,” and a low-certainty finding can be a weak “may offer.”

### GRADE (WHO 2023 LBP is a clear example)

| Strength | Direction | What TheraLink should do |
|---|---|---|
| Strong for | Most people should receive it | Default offer, unless an exception applies |
| Conditional / weak for | Reasonable option; shared decision | Offer if it fits goals, access, and preference |
| Conditional / weak against | Not for routine use | Do not use as first-line or as the plan |
| Strong against | Most people should not receive it | Do not recommend |
| No recommendation / good practice statement | Evidence too thin, or obvious good practice | Say so; do not invent a grade |

### NICE wording (how NICE shows strength)

| NICE verb | Practical meaning |
|---|---|
| Offer | Recommend it as a standard option |
| Consider | Weaker; use judgement and preference |
| Do not offer / do not routinely offer | Against, or against as default |
| Be aware | Safety or uncertainty note, not a treatment recipe |

NICE NG59 examples: **consider** group exercise; **do not offer** traction, TENS, ultrasound, acupuncture, belts.

### APTA / JOSPT grades (common in MSK CPGs)

| Grade | Evidence idea | Obligation word |
|---|---|---|
| A | Strong (preponderance of Level I/II, including ≥1 Level I) | **Should** |
| B | Moderate | **May** |
| C | Weak | **Can** |
| D | Conflicting or no benefit | **Should not** |

JOSPT 2021 LBP deliberately avoided “must.” “Should” is the top of that scale, not a law.

**Never mix systems in one sentence without naming them.** “Grade A / should” (JOSPT) is not the same token as “conditional, low certainty” (WHO GRADE). Store both fields: *strength* and *evidence level*.

---

## 5. How Guidelines Should Influence Treatment

Guidelines should change the **starting plan**, the **things you do not do**, and the **review points** — not replace assessment.

Use this order:

1. **Is this the right guideline?** Population, condition, setting, age, acute vs chronic, surgical vs non-surgical
2. **Safety first** — red flags and “refer / do not treat” override a treatment recommendation
3. **What does it say to offer or consider?** Those become candidate interventions
4. **What does it say not to offer?** Those are off the first-line list
5. **What dose, duration, or setting did it specify?** Use that if present; do not invent one
6. **What must be adapted?** Irritability, comorbidity, access, language, goals
7. **What will you recheck?** Outcome measures the guideline names, plus the person’s asterisks

Lin et al. (2020) reviewed 11 high-quality MSK CPGs (back, neck, OA, shoulder) and found the same backbone:

1. Patient-centred care and shared decisions
2. Screen for serious / red-flag pathology
3. Assess psychosocial factors
4. Use imaging selectively
5. Do a physical examination
6. Monitor progress with validated measures
7. Educate
8. Address physical activity / exercise
9. Use manual therapy only as an adjunct
10. Offer good non-surgical care before surgery unless specifically contraindicated
11. Keep people at work or help them return

That backbone is the default MSK stance when a later condition file does not yet exist.

**How this changes the plan**

| Guideline signal | Plan tilt |
|---|---|
| Strong / “offer” / Grade A for exercise | Exercise is the core, not a handout after passive care |
| “Only as part of a package including exercise” | Manual therapy may help start movement; it is not the plan |
| “Do not offer” traction / TENS / routine imaging | Do not suggest these as first-line, even if the person asks |
| Risk stratification (e.g. STarT Back) | Light advice vs fuller package — match intensity to risk |
| Dose named (3×/week, ≥20 h, 3 h/day) | Use that dose band unless unsafe |

If you cannot name the guideline that supports the main intervention, you are guessing.

---

## 6. Condition-Specific Recommendations

This section is a **starter set**, not a complete library. Later files should add more cards. All fields below come from the named guideline; “not specified” means the source did not give a usable number.

### 6.1 Cross-cutting MSK pain (Lin 2020 synthesis)

**Condition:** Common MSK pain (spine, hip/knee OA, shoulder)  
**Recommendation:** Care should include education, activity/exercise, selective imaging, psychosocial assessment, and work participation; manual therapy only with other treatments  
**Recommendation strength:** Consistent recommendation across 11 high-quality CPGs (not a GRADE grade)  
**Evidence level:** Systematic review of CPGs (44 appraised; 11 high quality)  
**Population:** Adults with common non-traumatic MSK pain in primary / emergency care  
**Recommended intervention:** Patient-centred active care (see list in section 5)  
**Dosage / frequency:** Not specified (parent CPGs vary)  
**Contraindications:** Red-flag / serious pathology pathways take priority  
**Exceptions:** Traumatic MSK pain, single-modality or surgical-only guidelines, inflammatory disease-specific CPGs were outside scope  
**Source:** Lin I, et al. *Br J Sports Med.* 2020;54:79–86  
**Publication date:** 2020 (search from 2011)

### 6.2 Low back pain / sciatica — NICE NG59

**Condition:** Low back pain with or without sciatica  
**Recommendation:** Provide tailored advice to self-manage and continue normal activities; consider a group exercise programme (biomechanical, aerobic, mind–body, or mixed); consider manual therapy only as part of a package that includes exercise  
**Recommendation strength:** NICE “provide” (advice); “consider” (exercise, manual therapy)  
**Evidence level:** NICE evidence reviews; recommendations marked [2016], manual therapy wording amended 2026  
**Population:** People aged 16+  
**Recommended intervention:** Advice + activity; group exercise matched to needs/preferences/capability; optional manual therapy *with* exercise  
**Dosage / frequency:** Not a set/rep recipe; match intensity using risk stratification (e.g. STarT Back): simpler support if likely to do well; more intensive package if higher risk of a poor outcome  
**Contraindications / do not offer:** Belts/corsets, foot orthotics, rocker-sole shoes, traction, acupuncture, ultrasound, PENS, TENS, interferential therapy; do not routinely image in non-specialist settings  
**Exceptions:** Image or refer if the result will change management or serious pathology is suspected (cancer, infection, trauma, inflammatory disease)  
**Source:** NICE NG59  
**Publication date:** 2016; pharma update 2020; July 2026 — psychological-therapy and combined physical–psychological programme recommendations **withdrawn** (do not treat those withdrawn lines as current NICE advice)

**Condition:** Low back pain / sciatica  
**Recommendation:** Promote and facilitate return to work or normal daily activities  
**Recommendation strength:** NICE “promote and facilitate”  
**Evidence level:** [2016]  
**Population:** People 16+ with LBP ± sciatica  
**Recommended intervention:** Work and activity participation as a treatment goal  
**Dosage / frequency:** Not specified  
**Contraindications:** None stated for the *goal*; serious pathology still needs its own path  
**Exceptions:** Not a reason to force unsafe lifting  
**Source:** NICE NG59 recommendation 1.2.15  
**Publication date:** 2016

### 6.3 Chronic primary low back pain — WHO 2023

**Condition:** Chronic primary LBP (pain >3 months not reliably attributed to a specific disease or structural lesion), ± spine-related leg pain  
**Recommendation:** A structured exercise therapy or programme **may be offered** as part of care  
**Recommendation strength:** Conditional recommendation **in favour**  
**Evidence level:** Low-certainty (GRADE)  
**Population:** Community-dwelling adults, including older people; primary / community care (not secondary-care surgery or workplace programmes)  
**Recommended intervention:** Structured exercise (strengthening, aerobic, mobility, motor control, Pilates, yoga, Tai Chi, aquatic, or mixed). WHO remarks: programmes that are **personalised, supervised** (in person, group, or home with follow-up), and aim for a **high dose (at least about 20 hours total programme time)** are generally more beneficial. Do not use exercise in isolation if other contributors need addressing  
**Dosage / frequency:** ≥ ~20 hours total programme time is the dose signal; session-by-session sets/reps not prescribed  
**Contraindications / against as routine:** Traction; therapeutic ultrasound; TENS; lumbar braces/belts/supports (all conditional **against**, very low or low certainty)  
**Exceptions:** Discipline-neutral; choose from a *suite* of options; shared decision because the recommendation is conditional  
**Source:** WHO guideline for non-surgical management of chronic primary LBP  
**Publication date:** 2023

WHO also **may offer** (conditional, very low or low certainty): structured education/advice, spinal manipulative therapy, massage, needling/acupuncture, CBT, operant therapy, NSAIDs (adults; moderate certainty), multicomponent biopsychosocial care. **No recommendation** is not the same as “forbidden” or “recommended.”

### 6.4 Chronic low back pain — JOSPT / APTA 2021

**Condition:** Chronic low back pain  
**Recommendation:** Physical therapists **should** use exercise training (trunk strengthening/endurance, multimodal, specific trunk activation, aerobic, aquatic, general exercise)  
**Recommendation strength:** Grade A / should  
**Evidence level:** Strong (Level I/II body of RCTs as graded by that CPG)  
**Population:** People receiving physiotherapy for chronic LBP (update also comments on older adults, leg pain, postoperative LBP)  
**Recommended intervention:** Exercise training as above; pain-neuroscience education **alongside** exercise or manual therapy (also Grade A); active treatments instead of standalone education (Grade A)  
**Dosage / frequency:** Not a single protocol; type can vary  
**Contraindications:** Mechanical traction **should not** be used for chronic LBP with leg pain (Grade D)  
**Exceptions:** Acute LBP exercise is weaker (Grade C “can” use, including specific trunk activation)  
**Source:** George SZ, et al. *J Orthop Sports Phys Ther.* 2021;51(11):CPG1–CPG60  
**Publication date:** 2021

### 6.5 Osteoarthritis — NICE NG226

**Condition:** Osteoarthritis  
**Recommendation:** For **all** people with OA, **offer** therapeutic exercise tailored to needs (e.g. local muscle strengthening, general aerobic fitness); consider supervised sessions; consider combining exercise with education or behaviour-change in a structured package  
**Recommendation strength:** NICE “offer” (exercise); “consider” (supervision; education package; manual therapy)  
**Evidence level:** NICE 2022 evidence reviews — exercise showed clinically important benefit and a better safety profile than many alternatives  
**Population:** People 16+ (clinical diagnosis often: ≥45 years, activity-related joint pain, morning stiffness absent or ≤30 minutes; imaging not routinely required)  
**Recommended intervention:** Therapeutic exercise ± weight management if appropriate ± information/support. Manual therapy (manipulation, mobilisation, soft tissue) **only** for hip or knee OA **and** alongside exercise  
**Dosage / frequency:** Regular, consistent, long-term; warn that pain may rise at the start and that adherence increases benefit. No universal set/rep scheme  
**Contraindications / do not offer:** Acupuncture or dry needling; TENS, ultrasound, interferential, laser, pulsed short-wave, NMES; glucosamine; strong opioids; intra-articular hyaluronan; arthroscopic lavage/debridement. Do not routinely offer insoles, braces, tape, splints, or supports unless instability/abnormal loading **and** exercise is ineffective or unsuitable without a device  
**Exceptions:** Walking aids may be considered for lower-limb OA  
**Source:** NICE NG226  
**Publication date:** October 2022

### 6.6 Midportion Achilles tendinopathy — APTA / JOSPT 2024

**Condition:** Midportion Achilles tendinopathy  
**Recommendation:** Use tendon-loading exercise, with loads as high as tolerated, as **first-line** treatment to improve function and decrease pain  
**Recommendation strength:** Should (first-line)  
**Evidence level:** CPG based on systematic reviews/RCTs (e.g. loading superior to wait-and-see on VISA-A)  
**Population:** People with midportion Achilles tendinopathy **without presumed frailty of the tendon structure**  
**Recommended intervention:** Mechanical loading — eccentric **or** heavy slow concentric/eccentric (and broader tendon loading: isometric, isotonic, plyometric as progressed). Education (pain science *or* pathoanatomic) **with** loading. Advise that **complete rest is not indicated**; continue activity within pain tolerance  
**Dosage / frequency:** **At least 3 times a week**, intensity as high as tolerated; progress by pain tolerance and functional capacity  
**Contraindications:** Do not use this aggressive first-line loading if the tendon is presumed frail. Do not use low-level laser; do not use ultrasound **alone**; do not use night splints to improve symptoms; do not use therapeutic elastic tape to reduce pain or improve function  
**Exceptions:** High irritability may need a less aggressive start; iontophoresis with dexamethasone is recommended in **acute** midportion presentations in that CPG — do not generalise it to all stages  
**Source:** Martin RL, et al. *J Orthop Sports Phys Ther.* 2024;54(12):CPG1–CPG32  
**Publication date:** 2024

### 6.7 Lateral ankle sprain / chronic ankle instability — APTA / JOSPT 2021

**Condition:** Lateral ankle ligament sprain (LAS) and chronic ankle instability (CAI)  
**Recommendation:** Implement structured therapeutic exercise after LAS; prescribe proprioceptive and neuromuscular exercise for CAI  
**Recommendation strength:** Grade A / should  
**Evidence level:** Strong  
**Population:** First-time LAS (acute ≈ first 1–2 weeks; postacute up to 12 months) and CAI (perceived instability / giving way beyond expected recovery)  
**Recommended intervention:** LAS — protected active ROM, stretching, neuromuscular training, postural re-education, balance training, clinic **and** home, matched to severity, impairments, preferences, and barriers. CAI — proprioceptive/neuromuscular exercise to improve dynamic and perceived stability  
**Dosage / frequency:** Not a single set/rep scheme; include a home component  
**Contraindications:** Protect according to severity in the acute window; do not skip rehab because pain has eased  
**Exceptions:** How to support the home programme (leaflet vs app vs video) is conflicting — choose what the person can use  
**Source:** *J Orthop Sports Phys Ther.* 2021;51(4):CPG1–CPG80  
**Publication date:** 2021

### 6.8 Rotator cuff tendinopathy — JOSPT 2025

**Condition:** Rotator cuff tendinopathy (with or without calcification or partial-thickness tear; **not** full-thickness tear management)  
**Recommendation:** Prescribe or recommend an **active rehabilitation exercise programme** (motor control and/or resistance training at various loads) as **initial treatment** to reduce pain and disability  
**Recommendation strength:** Should (initial treatment)  
**Evidence level:** Evidence-based CPG recommendation (25 evidence-based + 15 consensus items in the full document)  
**Population:** Adults with shoulder pain and suspected RC tendinopathy  
**Recommended intervention:** Active exercise first. Manual therapy (soft tissue and/or joint mobilisation/manipulation, spinal and/or upper limb) **may** be used alone or with exercise for short-term pain relief  
**Dosage / frequency:** No single FITT prescription in the CPG; individualise load and motor-control emphasis  
**Contraindications:** Full-thickness tears and other RC diagnoses are outside this CPG’s treatment scope  
**Exceptions:** Pharmacological options in the CPG are medical recommendations; physiotherapy should not invent injection plans  
**Source:** Desmeules F, et al. *J Orthop Sports Phys Ther.* 2025;55(4):235–274  
**Publication date:** 2025

### 6.9 Total knee arthroplasty — APTA 2026

**Condition:** Primary TKA (mainly for OA)  
**Recommendation:** Preoperative exercise; early progressive ROM and strength; supervised rehab; cryotherapy; NMES to quadriceps; no routine CPM or bracing after uncomplicated primary TKA  
**Recommendation strength:** Mixed “should” / “should not” / “may” across 20 recommendations  
**Evidence level:** Systematic-review CPG (moderate certainty noted for some preoperative-exercise questions)  
**Population:** Adults undergoing TKA  
**Recommended intervention:**  
- Pre-op: exercise for strength, flexibility, endurance; education may include pain-neuroscience strategies  
- Post-op: passive, active-assistive, and active ROM; progressive strength from the early postacute period; early activity progressed by safety, tolerance, and physiology; motor-function training (balance, gait, feedback)  
- Pain/swelling: teach cryotherapy; elevate the limb with ~30–90° knee flexion early after surgery  
- NMES: quadriceps, **at least daily**, early, **highest tolerable intensity**  
**Dosage / frequency:** NMES at least daily; cryotherapy timing/device not shown to have one winner; setting (group vs 1:1, clinic vs digital) may vary  
**Contraindications:** CPM and routine bracing/splinting **should not** be used after primary uncomplicated TKA. NMES: not for demand-type pacemakers, active cancer, or DVT. Cryotherapy/TENS: not if contraindicated for that person  
**Exceptions:** Complicated TKA, revision, or surgeon-specific restrictions are outside the “uncomplicated primary” do-nots  
**Source:** Bove AM, et al. *Phys Ther.* 2026;106(7):pzag058  
**Publication date:** 2026

### 6.10 Stroke rehabilitation — NICE NG236

**Condition:** Stroke (adults 16+)  
**Recommendation:** Offer needs-based multidisciplinary rehabilitation **at least 3 hours a day, on at least 5 days a week**, including physiotherapy, occupational therapy, and speech and language therapy as relevant  
**Recommendation strength:** NICE “offer” [2023]  
**Evidence level:** 2023 evidence review and health-economic analysis of higher-intensity physiotherapy  
**Population:** People after stroke who can participate in needs-based rehab  
**Recommended intervention:** Multidisciplinary therapy (not physio hours alone). Movement section also: **consider** strength training for weakness; **consider** group circuit training to supplement walking practice; **consider** AFO when swing- or stance-phase problems affect walking  
**Dosage / frequency:** ≥3 hours/day total therapy, ≥5 days/week — this is **more** than the old “45 minutes of each therapy” line  
**Contraindications:** Needs-based — do not force intensity the person cannot safely use; medical instability first  
**Exceptions:** Amount should still fit what the person can use that day  
**Source:** NICE NG236  
**Publication date:** 2023 (updates 2013)

### 6.11 Falls — NICE NG249

**Condition:** Falls risk  
**Recommendation:** Falls-prevention exercise should be progressive and tailored; focus on functional components tied to that person’s risk (balance, coordination, strength, power); review regularly; aim for behaviour change so activity continues after the programme  
**Recommendation strength:** NICE “should” for programme features; “consider” / “offer” depending on assessment pathway  
**Evidence level:** Large body of exercise-for-falls evidence; no single branded programme proven universally best  
**Population:** Older people, and people 50+ at higher risk (e.g. arthritis, dementia, diabetes, Parkinson’s, stroke, learning disability)  
**Recommended intervention:** Individual or group exercise delivered by appropriately trained professionals  
**Dosage / frequency:** Long enough, and reviewed often enough, to change capacity and habits — not a 2-week leaflet  
**Contraindications:** Medical instability; programme must match ability  
**Exceptions:** People who have fallen in the last year with gait/balance impairment may start exercise without waiting for a full comprehensive falls work-up  
**Source:** NICE NG249  
**Publication date:** April 2025

Other current CPGs to add as later files (do not invent their grades here): JOSPT hip OA 2025; heel pain / plantar fasciitis 2023; neck pain 2017; ACL injury-prevention 2023; carpal tunnel 2026; nonarthritic hip 2023.

---

## 7. Assessment Recommendations

Guidelines usually tell you **what to check so the plan is safe and matched**, not to run every special test.

**Almost always recommended (MSK backbone + NICE/WHO remarks)**

- Screen for serious pathology and alternative diagnoses (NICE NG59 1.1.1; Lin 2020)
- History and physical exam that can include neurological screening, mobility, and strength (Lin 2020)
- Psychosocial factors that predict poor outcome (Lin 2020; STarT Back in NG59)
- Validated outcome measures and planned review (Lin 2020)
- Imaging **only** if it will change management (NICE NG59: do not routinely image in non-specialist settings)

**Condition examples (from the guidelines above)**

| Condition | Guideline-named assessment | Source |
|---|---|---|
| LBP episode | Consider STarT Back (or similar) at first contact to set intensity of care | NICE NG59 |
| Achilles | VISA-A; FAAM or LEFS; hop and heel-raise endurance; movement-evoked pain with loading | JOSPT 2024 |
| OA | Diagnose clinically when typical; do not wait for imaging to start exercise | NICE NG226 |
| Stroke | Needs-based therapy assessment; urgent vision assessment; hearing screen within 6 weeks (NG236 update themes) | NICE NG236 |
| Falls | Identify risk factors and whether comprehensive assessment vs direct exercise is needed | NICE NG249 |
| Ankle sprain / CAI | Impairments, severity, and barriers that shape the home programme | JOSPT 2021 |

**How this changes the plan:** if the guideline names a measure (VISA-A, STarT Back), use it or a documented equivalent. Do not invent a new scale. Assessment files in `02_assessments/` and `11_outcome_measures/` own *how* to run them.

---

## 8. Treatment Recommendations

Across high-quality MSK guidelines the **treatment stack** is boring on purpose:

1. Safety / referral if needed  
2. Education and stay active  
3. Exercise as the core  
4. Load and activity management  
5. Manual therapy **as an adjunct** if it helps the person do the exercise  
6. Work / life participation  
7. Medicines and injections are medical decisions; physio should not lead with them

**Generally recommended (when the person is in population and safe)**

- Exercise / structured activity (NICE LBP and OA; WHO CPLBP; JOSPT LBP, Achilles, ankle, RC; APTA TKA; NICE stroke and falls)
- Education and self-management (all of the above)
- Supervised or followed-up programmes when adherence is the limiter (NICE OA “consider supervised”; WHO “supervised … more beneficial”)
- Early mobilisation after uncomplicated TKA (APTA 2026)
- Cryotherapy after TKA for pain/swelling (APTA 2026)
- Weight management **as a core OA treatment** when relevant (NICE NG226) — this is OA-specific, not a WHO CPLBP recommendation (WHO made **no** recommendation on non-pharmacological weight loss for CPLBP)

**Generally not first-line / not routine in the cited MSK spine and OA guidelines**

| Intervention | LBP (NICE NG59) | CPLBP (WHO 2023) | OA (NICE NG226) |
|---|---|---|---|
| Traction | Do not offer | Conditional against routine use | — |
| TENS | Do not offer | Conditional against routine use | Do not offer |
| Therapeutic ultrasound | Do not offer | Conditional against routine use | Do not offer |
| Interferential | Do not offer | — | Do not offer |
| Acupuncture / dry needling | Do not offer | Conditional **in favour** (conflict — see §15) | Do not offer |
| Belts / corsets / lumbar supports | Do not offer | Conditional against routine use | Devices only if specific criteria |
| Exercise | Consider (group) | Conditional in favour | **Offer** to all |
| Manual therapy | Consider, **only with exercise** | SMT / massage may be offered (conditional) | Hip/knee only, **with exercise** |

**How this changes the plan:** if the user asks for “the best machine for arthritis,” the guideline-backed answer is exercise, not electrotherapy. If they ask for traction for back pain, say it is not recommended as routine care.

---

## 9. Exercise Recommendations

Guidelines agree **that** exercise should be used far more often than they agree **which brand of exercise wins**.

**What they actually say**

| Source | Exercise message |
|---|---|
| NICE NG59 | Group programme: biomechanical, aerobic, mind–body, or mixed — chosen by needs, preferences, capability |
| JOSPT 2021 chronic LBP | Should use several types (strength/endurance, aerobic, aquatic, activation, general, multimodal) — no single winner |
| WHO 2023 CPLBP | Structured programme may be offered; many types acceptable; personalise; do not use as the only tool if the problem is broader |
| NICE NG226 OA | Offer local strengthening and/or general aerobic fitness, tailored |
| JOSPT 2024 Achilles | Tendon loading (eccentric **or** heavy slow; not “rest then stretch”) |
| JOSPT 2021 ankle | Structured ROM, neuromuscular, balance — not PRICE forever |
| JOSPT 2025 RC | Motor control and/or resistance at various loads as initial treatment |
| APTA TKA 2026 | Progressive strength from early postacute; ROM; motor function; pre-op exercise |
| NICE NG249 falls | Balance, coordination, strength, power — functional and progressive |
| NICE NG236 stroke | Needs-based; consider strength training for weakness; walking practice ± circuit groups |

**AI rule:** if the guideline does not name a superior subtype, do **not** claim that Pilates, McKenzie, or “core stability” is the required method. Name the **goal** (strength, load tolerance, balance, aerobic capacity) and pick a type the person can do.

Physiotutors is useful for *showing* an exercise. It does not outrank NICE or APTA on *whether* that exercise is indicated.

---

## 10. Dosage and Progression Recommendations

Use the guideline’s dose if it gives one. If it does not, say the dose is **clinical**, not guideline-fixed.

**Doses the cited guidelines actually give**

| Population | Dose / progression signal | Source |
|---|---|---|
| Midportion Achilles, no frail tendon | ≥ **3×/week**, load as high as tolerated; progress by pain tolerance and capacity | JOSPT 2024 |
| CPLBP structured exercise | Aim for a **high total dose (~≥20 hours** of programme time); supervised or followed up | WHO 2023 remarks |
| Stroke rehab | **≥3 h/day**, **≥5 days/week**, multidisciplinary | NICE NG236 |
| TKA quadriceps NMES | **At least daily**, early, highest tolerable intensity | APTA 2026 |
| TKA activity | Progress by safety, functional tolerance, physiological response, shared goals — not a fixed intensity recipe | APTA 2026 |
| OA exercise | Regular, consistent, long-term; expect some pain at the start; adherence is the dose that matters | NICE NG226 |
| LBP care intensity | Match package size to risk of poor outcome (STarT Back-style), not to a standard 6-week menu for everyone | NICE NG59 |
| Falls exercise | Progressive; regular progress reviews; long enough to change habits | NICE NG249 |

**Progression criteria (guideline spirit, also in `04_rehabilitation/`)**

- Pain, swelling, and next-day reaction stay in the agreed band
- Quality holds
- Function or the named outcome measure moves (VISA-A, walking, ROM, falls confidence)
- Tissue or surgeon time-gates are respected (graft, fracture, TKA precautions)

Do not progress because the calendar says “week 6” if the guideline or surgeon used **criteria**. Do not stay timid for months if the guideline says load as tolerated and the person is under-dosed.

---

## 11. Contraindications and Precautions

Guidelines encode three different “no”s. Keep them separate.

### Do not offer (evidence: little benefit or net harm in that population)

Examples already stored above: traction, routine TENS/ultrasound for LBP/OA, acupuncture for LBP (NICE) and OA, CPM after uncomplicated TKA, complete rest for midportion Achilles, routine lumbar belts (NICE/WHO), strong opioids / hyaluronan / washout for OA (NICE).

### Safety contraindications (person-level)

The CPG treatment recommendation **does not apply** if:

- Red flags or suspected serious pathology are unaddressed
- Medical instability (acute DVT, uncontrolled cardiac disease, febrile infection)
- A specific modality is unsafe for *this* body (NMES + demand pacemaker; cryotherapy + cold urticaria; tape allergy)
- A tissue or surgical rule forbids the load (protected repair, fracture, surgeon “no run”)
- The person does not consent

### Precautions (adapt, do not blindly copy the dose)

- High irritability — WHO/JOSPT Achilles both warn that aggressive loading can fail early
- Older adults and multimorbidity — WHO explicitly includes older people but still wants person-centred dose
- Pregnancy, severe osteoporosis, connective-tissue instability — not a reason to abandon exercise; a reason to change range and force
- Cognitive or language barriers — simpler programme, more coaching (same goal)

**How this changes the plan:** a “should load the Achilles 3×/week” card becomes a **precaution** card if you suspect a tear or the person is on fluoroquinolones with a fragile-tendon history. That is adaptation, not contradiction.

---

## 12. Referral and Escalation Recommendations

Guidelines tell you when physiotherapy is the wrong sole next step.

**Escalate / refer (do not “treat through”)**

| Situation | What guidelines say | Source |
|---|---|---|
| Suspected cancer, infection, trauma, inflammatory spine disease | Think alternative diagnoses; use the relevant NICE pathway | NG59 1.1.1 |
| Imaging only if it changes care | Do not routine-scan; refer/image in specialist settings when needed | NG59 1.1.4–1.1.6 |
| Sciatica not improving with non-surgical care + matching radiology | Consider decompression opinion; BMI/smoking/distress must not block referral | NG59 1.3.7–1.3.8 |
| OA with substantial impact despite core treatment | Consider joint-replacement referral (medical/surgical) | NG226 |
| Stroke | Needs-based MDT rehab; undetected vision/hearing problems change safety | NG236 |
| Falls with complex risk | Comprehensive assessment pathway; exercise still often indicated | NG249 |
| Achilles not behaving like midportion tendinopathy | Reconsider diagnosis | JOSPT 2024 |

**Urgency** belongs in `07_red_flags_and_precautions/`. This file only states: **a treatment recommendation never outranks an unmet safety referral.**

**How the AI should speak:** recommend escalation to the treating physiotherapist / medical team. Do not diagnose cauda equina in the product voice or tell a patient to “just keep exercising.”

---

## 13. Patient Education Recommendations

Education is a **recommended intervention**, not a brochure afterthought.

| Guideline | What to teach |
|---|---|
| NICE NG59 | Nature of LBP/sciatica; continue normal activities; self-manage at **every** step of the path |
| WHO 2023 | Structured education/advice **may** be offered (conditional, very low certainty). Good practice: prognosis (serious disease is uncommon), stay in valued activity, pace, flare plan. Generic reassurance is weaker than personalised advice |
| JOSPT 2021 LBP | Acute: **active** education (biopsychosocial contributors, stay active, pacing, protection techniques, favourable natural history) rather than a leaflet alone (Grade B). Chronic: standard stay-active advice is **not** enough alone (Grade B); pain-neuroscience education **with** exercise/manual therapy (Grade A) |
| NICE NG226 | Core treatments are exercise and weight management plus information; challenge unhelpful beliefs; warn that exercise may hurt at first and still help |
| JOSPT 2024 Achilles | Education (pain science **or** pathoanatomic) **with** loading; complete rest is not indicated |
| APTA TKA 2026 | Pre-op education; may include neuroscience strategies for pain/anxiety |
| Lin 2020 | All patients get information about the condition and options |

**Education that guidelines push back against:** “Your scan is crumbled, stop moving, wait for the injection, wear the belt.” That contradicts NG59, WHO, and Lin.

Detailed scripts live in `09_patient_education/`. Here the rule is: **if the guideline names a message, the plan must include that message.**

---

## 14. Return to Activity / Work / Sport

Return is a **recommended outcome**, not a bonus week after “real treatment.”

**Daily activity**

- NICE NG59: encourage normal activities; promote return to work and ADL
- NICE NG226: management is guided by symptoms and function, not by a perfect X-ray
- JOSPT Achilles: continue activities within pain tolerance
- APTA TKA: early physical activity with a progression plan

**Work**

- Lin 2020: try to keep people at work or help them return
- NICE NG59: explicitly promote return to work
- WHO 2023: workplace interventions were **out of scope** — do not quote WHO as a work-rehab protocol
- NICE workplace / MSK-absence guidance (NG146 / QS202, used in `04_rehabilitation/`): graded activity, adjustments, a written reviewed plan

Do not wait for zero pain before any work talk. Longer absence often makes return harder.

**Sport**

- Condition CPGs give **capacity** rules (Achilles loading; ankle proprioception; RC active rehab). They rarely give a single “cleared at week 12” stamp
- Rotator-cuff 2025 includes return-to-sport considerations for elite and recreational athletes — use that file when written; do not invent cut-offs here
- Bern 2016 consensus (Ardern et al.) remains the shared language: return to **participation** → **sport** → **performance**, with shared decision and psychological readiness

**How this changes the plan:** a guideline-based plan names the life role in the goal line. “Pain 0/10 in clinic” is not a return criterion unless the guideline said so.

---

## 15. When Guidelines Differ

Different organisations ask slightly different questions, in different health systems, with different evidence cut-offs. Disagreement is expected. The AI must **surface the conflict**, not pick silently.

### Worked example: acupuncture for back pain / OA

| Source | Population | Recommendation | Strength / certainty |
|---|---|---|---|
| NICE NG59 | LBP ± sciatica, 16+ | **Do not offer** acupuncture | Do not offer [2016] |
| NICE NG226 | OA, 16+ | **Do not offer** acupuncture or dry needling | Do not offer [2022] |
| WHO 2023 | Chronic **primary** LBP in primary/community care | Needling **may be offered** | Conditional **in favour**, low certainty |

Same word (“acupuncture”), different population and different judgement. WHO is explicit that conditional recommendations need shared decision and will not suit everyone.

**How TheraLink should handle conflicts**

1. Check **population match** (acute vs chronic primary vs OA vs sciatica)
2. Check **setting** (NHS NICE vs global primary care vs US PT clinic)
3. Prefer the guideline the clinic has adopted, if therapists have named one
4. If none is named: present both, with strength and date, and do **not** make the low-certainty optional intervention the core plan
5. Never hide a “do not offer” from the user’s jurisdiction
6. Prefer **recent, high-quality, condition-matched** CPGs over older or narrative sources
7. Physiopedia / Physiotutors can explain the debate; they do not break the tie

### Other known tensions (do not flatten)

- **Traction:** NICE and WHO against routine LBP use; some older neck-pain CPG lines still include intermittent traction *inside a multimodal package* — that is not a licence for lumbar traction-as-care
- **Manual therapy alone:** NICE LBP/OA require exercise alongside; JOSPT RC 2025 allows short-term manual therapy alone **or** with exercise — still not “hands-on only for 8 weeks”
- **Weight loss:** core for OA (NICE); no recommendation for non-drug weight loss in WHO CPLBP
- **Psychology packages for LBP:** NICE withdrew those NG59 lines in July 2026 — do not keep quoting them as current NICE
- **Electrotherapy after TKA vs OA:** TENS is “do not offer” for OA (NICE) but “may” after TKA (APTA 2026) — different tissue, different timeframe

If two guidelines still bind after matching population, **say they differ** and keep the shared safe core (screen, educate, active exercise, review).

---

## 16. Applying Guidelines to Individual Patients

Guidelines are **frameworks for a population**. The plan is for **one person**.

**Required checks before applying a card**

1. Do they fit the **population** (age, condition definition, acute/chronic, surgical status)?
2. Are they **safe** to treat under that card?
3. What is their **irritability, capability, and access**?
4. What do they **value** (work next week vs marathon in October)?
5. What does the **clinic / surgeon / law** already require?

**Adaptation is expected when**

- They are older, pregnant, or multimorbid and the trial population was not
- They cannot attend a group (NICE still allows matching to capability)
- Pain rises more than the “expected start-up pain” in OA advice
- They are outside the CPG (full-thickness cuff tear; revision TKA; inflammatory arthritis)

**Adaptation is not**

- Swapping a Grade A exercise recommendation for a “do not offer” modality because it is easier to sell
- Ignoring a dose the guideline *did* give (Achilles 3×/week; stroke 3 h/day) without a safety reason
- Applying a knee-OA card to an acute fracture

**Shared decision:** conditional / “consider” / Grade B–C recommendations are where preference carries more weight. Strong / “offer” / “do not offer” still get explained, not hidden.

**Key point for TheraLink:** output should sound like “For people like this, [source, year] recommends X (strength, evidence). For you, we adjust Y because Z.” It should not sound like “According to science you must do protocol 4B.”

---

## 17. Limitations of Clinical Guidelines

Say these limits out loud so the AI does not over-claim.

- **Average effects.** Trials report group means. Individuals sit off the mean.
- **Indirectness.** A knee-OA exercise trial is weak evidence for a 17-year-old gymnast with a cartilage stitch.
- **Out of date.** NG59 exercise lines are still [2016]; psychology lines were withdrawn in 2026. Always store **publication / last review date**.
- **Scope holes.** WHO 2023 does not cover acute LBP, surgery, or workplaces. JOSPT RC 2025 does not cover full-thickness tears.
- **Low and very-low certainty is common** in physio CPGs. A conditional recommendation is not a discovery of a miracle treatment.
- **Conflicts of interest and system bias.** NICE weighs NHS cost-effectiveness; a US CPG may not. That can change “offer” vs “consider.”
- **Replication.** Many CPGs overlap. More PDFs ≠ more truth.
- **Implementation gap.** “Offer 3 hours of MDT therapy” does not create the staff. The recommendation still stands as the target, not as a claim that the clinic already does it.
- **Not authorisation.** Encrypted IDs, panel role, and tenant rules still decide what TheraLink may suggest.

**Quality check before trusting a CPG:** Who wrote it? Was there a systematic review? Are recommendations graded? Is the population named? When was it last reviewed? AGREE II is the usual formal quality tool if therapists compare two CPGs.

When the guideline is silent, say it is silent. Then use `10_clinical_reasoning/` and therapist review — do not back-fill a fake grade.

---

## 18. References

### How this file used sources

| Source | Used for |
|---|---|
| Clinical guidelines (NICE, WHO, APTA/JOSPT) | Primary: recommendations, strength, population, dose, do-nots |
| PubMed / journal CPGs | Evidence behind those recommendations (Lin 2020; George 2021; Bove 2026; Martin 2024; Desmeules 2025) |
| Physiopedia | What a CPG is; EBP definition — not used as treatment law |
| Physiotutors | Practical application only; never as the grade |
| GRADE / APTA CPG manual | How to read strength vs certainty |
| TheraLink physiotherapists | Still empty — add “we follow X” rules below |

### Core references

1. Institute of Medicine. *Clinical Practice Guidelines We Can Trust.* National Academies Press; 2011. (definition of trustworthy CPGs)  
   https://www.ncbi.nlm.nih.gov/books/NBK209539/

2. Physiopedia. *Clinical Guidelines.*  
   https://www.physio-pedia.com/Clinical_Guidelines

3. Physiopedia. *Evidence Based Practice (EBP) in Physiotherapy.*  
   https://www.physio-pedia.com/Evidence_Based_Practice(EBP)_in_Physiotherapy

4. APTA. *Clinical Practice Guideline Process Manual.* 2022.  
   https://www.apta.org/contentassets/ab3a561c2a5e4cb5928d2bd2da93ab7d/apta-cpg-manual-2022.pdf

5. Guyatt GH, et al. GRADE: an emerging consensus on rating quality of evidence and strength of recommendations. *BMJ.* 2004.  
   https://pmc.ncbi.nlm.nih.gov/articles/PMC428525/

6. Lin I, et al. What does best practice care for musculoskeletal pain look like? Eleven consistent recommendations from high-quality clinical practice guidelines. *Br J Sports Med.* 2020;54:79–86.  
   https://pubmed.ncbi.nlm.nih.gov/30826805/

7. NICE. *Low back pain and sciatica in over 16s* (NG59). 2016; updated 2020; July 2026 surveillance (psychology recommendations withdrawn).  
   https://www.nice.org.uk/guidance/ng59

8. World Health Organization. *Guideline for non-surgical management of chronic primary low back pain in adults in primary and community care settings.* 2023.  
   https://www.who.int/publications/i/item/9789240081789

9. George SZ, et al. Interventions for the management of acute and chronic low back pain: revision 2021. *J Orthop Sports Phys Ther.* 2021;51(11):CPG1–CPG60.  
   https://www.jospt.org/doi/10.2519/jospt.2021.0304

10. NICE. *Osteoarthritis in over 16s: diagnosis and management* (NG226). October 2022.  
    https://www.nice.org.uk/guidance/ng226

11. Martin RL, et al. Achilles pain, stiffness, and muscle power deficits: midportion Achilles tendinopathy revision 2024. *J Orthop Sports Phys Ther.* 2024;54(12):CPG1–CPG32.  
    https://www.jospt.org/doi/10.2519/jospt.2024.0302

12. Martin RL, et al. Ankle stability and movement coordination impairments: lateral ankle ligament sprains revision 2021. *J Orthop Sports Phys Ther.* 2021;51(4):CPG1–CPG80.  
    https://www.jospt.org/doi/10.2519/jospt.2021.0302

13. Desmeules F, et al. Rotator cuff tendinopathy diagnosis, nonsurgical medical care, and rehabilitation: a clinical practice guideline. *J Orthop Sports Phys Ther.* 2025;55(4):235–274.  
    https://www.jospt.org/doi/10.2519/jospt.2025.13182

14. Bove AM, et al. Clinical practice guideline for physical therapist management of total knee arthroplasty: revision 2026. *Phys Ther.* 2026;106(7):pzag058.  
    https://pubmed.ncbi.nlm.nih.gov/42506877/

15. NICE. *Stroke rehabilitation in adults* (NG236). 2023.  
    https://www.nice.org.uk/guidance/ng236

16. NICE. *Falls: assessment and prevention in older people and in people 50 and over at higher risk* (NG249). April 2025.  
    https://www.nice.org.uk/guidance/ng249

17. Cibulka MT, et al. Hip pain and mobility deficits — hip osteoarthritis: revision 2025. *J Orthop Sports Phys Ther.* 2025;55(11):CPG1–CPG31. (add recommendation cards in a later file)  
    https://www.jospt.org/doi/10.2519/jospt.2025.0301

18. Blanpied PR, et al. Neck pain: revision 2017. *J Orthop Sports Phys Ther.* 2017;47(7):A1–A83. (older; use carefully)  
    https://www.jospt.org/doi/10.2519/jospt.2017.0302

19. Ardern CL, et al. 2016 Consensus statement on return to sport from the First World Congress in Sports Physical Therapy, Bern. *Br J Sports Med.* 2016.  
    https://pubmed.ncbi.nlm.nih.gov/27226389/

20. Physiotutors. Practical demonstration of tests and exercises (supporting application only).  
    https://www.physiotutors.com/

### Still to add (therapist review)

- [ ] Which CPG family TheraLink prefers when NICE and APTA/WHO disagree (by country or clinic)
- [ ] Local referral pathways and imaging rules
- [ ] Treatments the product must never suggest even if a foreign CPG “may offer” them
- [ ] Recommendation cards for hip OA 2025, plantar fasciitis 2023, neck pain (updated), ACL prevention 2023
- [ ] Clinic default doses when the guideline is silent
