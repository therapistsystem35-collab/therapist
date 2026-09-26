# Exercises

**Status:** starter / general  
**Use:** how physiotherapists classify, select, dose, progress, regress, and monitor exercise  
**Not for:** a library of named exercises, videos, or set/rep recipes for every condition  
**Later:** individual exercises live in a structured Exercise DB (muscle group, movement, equipment, difficulty, contraindications, etc.)  
**Review:** TheraLink physiotherapists still need to add selection rules, common mistakes, and product constraints

This file answers: *how to think about an exercise.*  
The DB answers: *which exact exercise.*  
A condition or rehab file answers: *which category and dose for this person.*

---

## 1. Purpose of Therapeutic Exercise

Therapeutic exercise is prescribed movement used to change something measurable: pain impact, range, strength, control, balance, endurance, or a real-life task.

It is not “keep them busy.” After you pick an exercise you should be able to say:

1. What limiter it targets
2. What “better” will look like
3. How hard it should feel
4. What would make you change it next time

Guidelines put exercise at the centre of MSK care (NICE NG59; JOSPT LBP 2021; Lin et al. CPG synthesis). Hands-on care, if used, exists to help the person *do* the exercise.

See `03_treatment_approaches/` for *which approach*. This file is *how to prescribe the movement*.

---

## 2. Exercise Categories

Classify by **intent**, not by the brand name of the drill.

| Category | Intent | Typical look (examples of *type*, not a catalogue) |
|---|---|---|
| Mobility / ROM | Restore usable range | Active, assisted, or passive movement through a needed range |
| Flexibility / stretching | Length or stretch-tolerance | Sustained or repeated lengthening of a limiting tissue |
| Strengthening | More force | Resistance: bodyweight, band, weight, machine |
| Motor control | Better timing / quality | Slow, well-set-up pattern, then the same pattern with load |
| Neuromuscular / activation | Switch a muscle on | Isometric or low-load recruitment after inhibition or surgery |
| Balance / coordination | Stay stable or accurate | Smaller base, eyes, head, dual task |
| Aerobic | Endurance / fitness | Walk, bike, swim, circuit that raises breathing |
| Functional | The life or sport task | Sit-to-stand, step, lift, reach, cut |
| Plyometric / power | Fast force (later stages) | Hop, land, throw — only when criteria allow |

One movement can sit in two boxes (a step-up is strength *and* function). Name the **main intent** for this week so the dose makes sense.

Do not invent a new category for every gadget.

---

## 3. Exercise Selection

Pick from the hypothesis, not from a favourite list.

```
safe?
    → what is the main limiter? (from assessment)
        → what category matches that limiter?
            → what can this person actually do (pain, equipment, skill, time)?
                → what will they do at home?
                    → does a guideline forbid or require something here?
```

**Select an exercise if it:**

- Targets the limiter that explains the goal
- Is allowed by precautions / phase
- Can be taught in one session
- Can be dosed hard enough (or easy enough) to matter
- Has a clear asterisk to recheck

**Do not select it if:**

- It only looks impressive
- It needs equipment they do not have
- It duplicates three other exercises in the same programme
- A CPG says not to use that approach as first-line care

When the Exercise DB exists, filter it by: body region, category, equipment, difficulty, contraindication. Until then, stay at category + principles.

---

## 4. Matching Exercises to Patient Goals

Goals are tasks. Exercises should look more like the task over time.

| Goal (example) | Early match | Later match |
|---|---|---|
| Walk to the shop | Pain-free step, calf and hip capacity | Distance, hills, carry a bag |
| Overhead reach | Assisted flexion, scapular control | Reach + load, work height |
| Return to desk work | Sitting tolerance, break movement | Full day with a flare rule |
| Return to sport | Quality + strength | Speed, change of direction, fatigue |

ICF still applies: an impairment exercise is allowed *if* it unlocks the activity. A perfect side-lying exercise that never becomes a stair is an incomplete plan.

Shared decisions: the “best” exercise they will not do is not the best exercise.

---

## 5. Exercise Dosage

Dosage is the full prescription, not just “3×10.”

Write:

- **What** (category + the chosen movement)
- **How many** (sets, reps, or time)
- **How hard** (load, RPE, pain rule)
- **How often** (days per week)
- **How long to rest** (between sets and between days)
- **For how many weeks** before review
- **What to do if it flares**

The dose must match the *category*:

- Strength needs enough load and recovery
- Mobility often needs daily short bouts
- Aerobic needs time in a breathing zone
- Control needs quality; junk reps do not count
- Tendon-style loading often needs a pain-monitoring rule, not zero pain

Condition files and CPGs own special doses (for example post-TKA intensity). This file owns the *fields you must fill*.

---

## 6. Sets, Repetitions, Duration and Frequency

| Aim | Usual starting idea (healthy-enough tissue) | Notes |
|---|---|---|
| Strength | 2–3 sets; a load they can move ~6–12 times with good form; ≥2 days/week | ACSM 2026: heavier load helps strength; ≥2 sessions/week |
| Hypertrophy / size | Higher weekly sets per muscle | ~10+ weekly sets in healthy adults (ACSM) — not a post-op start |
| Power | Fewer, faster reps; moderate load | Only when quality and tissue allow |
| Mobility | Daily or most days; short holds or repeats | Little and often often beats one long weekly stretch |
| Balance | Most days; short bouts | Stop before quality collapses |
| Aerobic | Most days; minutes, not “3×10” | Follow medical limits when present |
| Control / activation | Daily, low fatigue | Stop when the pattern dies |

Rest: strength needs real rest between hard sets. Control and mobility often use shorter rest.

Physiopedia’s generic “stretch daily, strengthen 3–5×/week” is a *background habit*, not a prescription for an irritable post-op knee.

**Home programmes:** fewer exercises beat a long list (see §15).

There is no universal 3×10. If the last reps are easy, it was not strength work.

---

## 7. Intensity and Load

Intensity is how hard *this* set is.

Ways to set it:

- External load (kg, band colour, step height, bodyweight)
- Internal effort (RPE / “hard but quality”)
- Proximity to failure (could they do 2 more clean reps?)
- Pain-monitoring rule (see §11)
- % of a tested max — useful later, rare on day 1

ACSM 2026 (healthy adults): *doing* resistance work matters more than a perfect scheme. Strength is helped by heavier loads (around ≥80% 1RM) through available range, 2–3 sets, ≥2×/week. Failure training and fancy periodization are often optional. Bands and home kit count.

Physiotherapy risk is **under-dosing** (Taylor et al.): staying at a polite 20-rep band forever so nothing adapts. Start easier when irritable or protected; do not stay there for months without a reason.

**How this changes the plan:** if asterisks are unchanged, raise intensity before you invent a new exercise.

---

## 8. Exercise Progression

Progress when the current dose is **tolerated** and quality is acceptable (see `04_rehabilitation/` criteria: pain, swelling, next-day stiffness, ROM, quality, function).

Make it harder by changing **one** main thing:

1. Load / resistance  
2. Range  
3. Tempo (slower eccentric, or later — faster)  
4. Volume (extra set or extra day — carefully)  
5. Less support (two hands → one → none; sit → stand)  
6. Less stability (floor → step → foam only if they need it)  
7. Complexity (add turn, reach, or cognitive task)  
8. Specificity (more like work or sport)

Do not progress by swapping to a random harder-looking drill that trains a different limiter.

Calendar progression is only a *gate* when tissue biology or a surgeon says so. Week 6 means “you may test the next criteria,” not “automatically add jumps.”

---

## 9. Exercise Regression

Regress when the dose is too much, not when the person has a slightly sore day inside the agreed rule.

**Regress if:**

- Pain or swelling overshoots the flare rule into the next day / next week
- Form collapses
- They cannot complete the prescribed dose
- New warning signs (neuro, wound, chest, giving way)
- Fear is so high they skip the session — make a win possible

**How:** less load, smaller range, more support, slower, fewer reps, more rest — **same movement** if it is still the right category.

Regression is a successful decision.

---

## 10. Exercise Modification

Modification is adapting the *same intent* to this person today.

Adapt for:

| Constraint | Typical adapt |
|---|---|
| Pain in one part of the range | Work the available range; change direction or lever |
| Swelling / irritability | Lower load, shorter sets, more rest days |
| Equipment | Band or sit-to-stand instead of a gym machine |
| Age / frailty | Support, slower, watch balance and blood pressure |
| Post-op / fracture rules | Stay inside the allowed range and load |
| Pregnancy / osteoporosis | Avoid high-risk impact or end-range stress unless cleared |
| Time / space | One compound movement instead of three isolation drills |
| Cognitive / language | One cue, one exercise, video or family support |

Modification is not a new diagnosis. If you have to modify so much that the intent is gone, pick another exercise from the same category (later: another DB row).

---

## 11. Pain and Exercise Response

Pain during exercise is information. It is not automatically a stop, and it is not automatically “no pain no gain.”

**Agree a rule in advance.** A widely taught example is Silbernagel / Thomeé **pain-monitoring** (studied in Achilles tendinopathy, not a law for every tissue):

- Pain during and just after may reach about **5/10**
- It should settle by the **next morning**
- Pain and stiffness should **not climb week to week**
- If over the cap → reduce activity

Some protocols use a tighter cap (e.g. ≤4/10 and 24-hour settle). **TheraLink must set the default rule** in the therapist-review box. Until then: mechanical, settling pain can be OK; rising, night, or spreading pain is not.

Also watch:

- Next-day swelling or limp
- Delayed-onset stiffness that lasts past 48 hours and worsens function
- Pain that does not match the exercise (chest, calf DVT picture, saddle anaesthesia)

**How this changes the plan**

| Response | Action |
|---|---|
| Inside the rule, quality good | Keep or small progress |
| Over the cap, recovers next day | Regress dose |
| Worse week to week | Change exercise or hypothesis |
| Red-flag pattern | Stop and refer |

Zero pain is the wrong target for many tendon and persistent-pain plans. Zero control of next-day reaction is also wrong.

---

## 12. Exercise Safety and Precautions

**Do not prescribe the exercise if:**

- Red flags need medical care first
- Surgeon / physician rules forbid that movement or load
- The person does not consent or cannot do it safely alone
- Environment is unsafe (no support for a balance drill at home)

**Modify or get clearance when:**

- Uncontrolled cardiorespiratory disease (screen before aerobic blocks — Physiopedia)
- Acute infection, febrile illness
- Unstable angina, unexplained breathlessness, sudden chest pain — stop, urgent care
- Recent fracture, repair, or reconstruction inside a protection window
- Severe osteoporosis, connective-tissue instability — adapt impact and end-range
- Anticoagulation + aggressive soft-tissue or high-fall-risk drills

**Session warning signs:** new neuro deficit, giving way, wound bleed, faint, chest pain, calf swelling/heat after immobility.

When the Exercise DB exists, **contraindication fields are hard filters**, not footnotes.

---

## 13. Patient Ability and Exercise Selection

Match the exercise to the person in front of you.

Check:

- Current ROM and strength (can they get into the start position?)
- Irritability
- Balance and cognition
- Health literacy and language
- Previous exercise experience
- Pain-related fear
- Time, space, equipment, childcare
- What they have *already* tried and hated

A well-chosen easy exercise that they complete beats a perfect textbook drill they abandon.

If ability is low, reduce complexity first, then load. If ability is high (athlete), clinic “3×10 band” is often an insult, not a plan.

---

## 14. Functional and Goal-Based Exercise

As soon as it is safe, part of the programme should *look like the goal*.

Ladder (same as rehab, applied to exercise choice):

1. Isolated or supported  
2. Simple compound  
3. Combined  
4. Task in a quiet room  
5. Task with fatigue or distraction  
6. Real environment

Keep at least one impairment exercise if it is still the limiter. Drop it when it no longer explains the goal.

---

## 15. Home Exercise Programs

The home programme is the treatment. The session is the coaching.

**Principles**

- **Few exercises.** Adherence reviews: more than about **3–4** home exercises often drops completion. Prefer 2–4 that matter.
- Teach, demo, get them to **rehearse** in front of you
- Written or video instructions + when to stop
- Tie to a daily habit (after breakfast, after prayers)
- Same flare rule as the clinic
- Review and shrink the list; do not only add

Behaviour techniques that help adherence (reviews): goal setting, instruction, demonstration, practice, social support, feedback. Apps can help some people; they do not replace a list that is too long.

Physiopedia HEP pages: boring exercises, no support, and a hostile home environment kill adherence. Motivation and self-efficacy help.

If they only have 8 minutes, prescribe an 8-minute programme.

---

## 16. Monitoring Adherence and Response

Monitor four things:

1. **Adherence** — did they do it? (days, sets, honest guess)
2. **Tolerance** — pain, swelling, sleep, mood
3. **Performance** — load, range, quality, RPE
4. **Progress** — asterisks and the goal task

Ask specifically: “How many days? What stopped you? What did it feel like the next morning?”

Low adherence is usually a programme problem (too many, too hard, unclear, no time) before it is a character problem.

---

## 17. Reassessment and Exercise Adjustment

Each visit, decide one of: **progress / hold / regress / swap / stop.**

| Finding | Adjustment |
|---|---|
| Better asterisks, easy last reps | Progress load or complexity |
| Better, still hard | Hold dose another week |
| Same after a fair, honest dose | Raise intensity *or* change category if the limiter was wrong |
| Worse inside safety | Regress or modify |
| They did not do it | Shorten, simplify, retie to a habit |
| New flags | Stop; do not “try a different squat” |

Do not change every exercise every session. You will never know what worked.

---

## 18. Common Exercise Prescription Mistakes

Flag these until therapists add their own list:

1. Too many home exercises  
2. Under-dosing for weeks (“gentle band” forever)  
3. Over-dosing an irritable or protected tissue  
4. Picking a favourite exercise that does not match the limiter  
5. Progressing by calendar only  
6. Changing the whole programme after one sore session  
7. No flare rule, so the person either does nothing or does too much  
8. No rehearsal — they leave unable to do it  
9. Isolation work that never becomes the goal task  
10. Copying a social-media exercise with no contraindication check  
11. Using pain = 0 as the only success rule when the CPG allows monitored pain  
12. Inventing a named protocol when a guideline file does not exist

---

## 19. References

### How this file used sources

| Source | Used for |
|---|---|
| Clinical guidelines | Exercise as first-line; progress by criteria; condition files override dose |
| PubMed | ACSM dosage; PRE under-dosing; pain-monitoring; HEP adherence |
| Physiopedia | Prescription and HEP principles, categories |
| Physiotutors | Practical technique / progress-regress *ideas* (named drills stay in the DB) |
| TheraLink physiotherapists | Still empty — add rules below |

### Core references

1. NICE. *Low back pain and sciatica in over 16s* (NG59). Exercise matched to need and preference.  
   https://www.nice.org.uk/guidance/ng59

2. George SZ, et al. Interventions for acute and chronic low back pain: revision 2021. *JOSPT.* 2021.

3. Lin I, et al. Best practice care for musculoskeletal pain: consistent CPG recommendations. *Br J Sports Med.* 2020.

4. Bove AM, et al. APTA TKA CPG revision 2026. Progress using pain, swelling, ROM, soreness, function.  
   https://pubmed.ncbi.nlm.nih.gov/42506877/

5. ACSM. Resistance training prescription: overview of reviews (2026).  
   https://pubmed.ncbi.nlm.nih.gov/41843416/

6. Taylor NF, Dodd KJ, Damiano DL. Progressive resistance exercise in physical therapy. *Phys Ther.* 2005. (under-dosing)

7. Silbernagel KG, et al. Continued sports activity using a pain-monitoring model in Achilles tendinopathy. *Am J Sports Med.* 2007;35:897–906.  
   https://pubmed.ncbi.nlm.nih.gov/17307888/

8. Physiopedia. *Therapeutic Exercise Prescription.*  
   https://www.physio-pedia.com/Therapeutic_Exercise_Prescription

9. Physiopedia. *Strategies for Home Exercise Prescription.*  
   https://www.physio-pedia.com/Strategies_for_Home_Exercise_Prescription

10. Physiopedia. *Introduction to Therapeutic Exercise.*  
    https://www.physio-pedia.com/Introduction_to_Therapeutic_Exercise

11. Bachmann C, et al. Recommendations for improving adherence to home-based exercise: a systematic review. (≤3–4 exercises; guidance and support)

12. Meade LB, et al. Behaviour change techniques and adherence to prescribed exercise in persistent MSK pain: systematic review. 2019.

### Still to add (therapist review)

- [ ] Default pain-monitoring cap for TheraLink (e.g. 4/10 vs 5/10)
- [ ] Max number of HEP exercises the product should suggest
- [ ] Exercises or categories the AI must never invent without the DB
- [ ] Common selection mistakes you see in *your* caseload
