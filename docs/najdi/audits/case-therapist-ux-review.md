# TheraLink case page · Therapist UX review

17 December 2026 · Local Physio Demo · `work/from-play` · [Screenshot folder](case-therapist-ux-review-screens/)

**Fix assessment saving first.** I typed bilateral measurements, saw “Template saved”, and found no readings when I returned. That would cost a therapist a repeat examination or a call to the patient. I would hold the new assessment workflow until a fresh visit to the case shows the exact values entered.

**Keep Overview as the landing page.** Give the therapist one short line each for diagnosis, precautions, comparable pain scores, last visit and next action. Make logging treatment part of saving a visit. Give Compare the full case area and align changes by exercise.

## 1. Top 10 annoyances, ranked by impact in a busy clinic

| Rank | What happened and where | Why I care between patients | Recommended change |
|---|---|---|---|
| 1 | **Measurements disappeared.** QA Astra [typed ROM](case-therapist-ux-review-screens/3-typed-768-en-light.png), [strength](case-therapist-ux-review-screens/3-deltoid-1440-en-light.png), [success beside 0/2](case-therapist-ux-review-screens/3-saved-1440-en-light.png), [blank on return](case-therapist-ux-review-screens/3-reopen-768-en-light.png). | I could leave the room believing I had documented the examination. | Preserve every entered cell, reject an unexpectedly empty submission, keep the draft open on failure and show the count actually stored. |
| 2 | **Progress contradicts the side I chose.** [Right only](case-therapist-ux-review-screens/3-filter-1440-en-light.png) still describes the left shoulder. [Strength](case-therapist-ux-review-screens/3-strength-1280-en-light.png) hides identical trajectories behind one line. | I can read the wrong side aloud or miss a second muscle that changed. | Derive the summary and chart description from visible series. Put dated side-by-side values and signed changes above the plot. |
| 3 | **The exercise plan has to be rebuilt.** [Add exercise](case-therapist-ux-review-screens/2-exercise-1440-en-light.png) starts a fresh selection each time. [Edit](case-therapist-ux-review-screens/2-edit-1440-en-light.png) uses a different layout. | Three exercises mean three rounds of picking, checking sides, adjusting dose and saving. Defaults can slip through. | Offer “Use previous exercises” with the source date, selectable rows and editable doses before one save. Keep individual Add. |
| 4 | **The pain headline mixes two questions.** [Overview](case-therapist-ux-review-screens/1-overview-1440-en-light.png) says 7 to 0. [First vs latest](case-therapist-ux-review-screens/5-first-1024-en-light.png) shows 7 to 6 and 1 to 0. | Improvement between visits and relief during a visit need separate answers. | Show “Before treatment 7 → 1 /10” and “Last visit 1 → 0 /10”. Label the after-treatment trend 6 → 0 separately. |
| 5 | **Treatment is missing from [Add session](case-therapist-ux-review-screens/2-add-1440-en-light.png).** Notes and feedback are there. Treatment gets its own editor after saving. | I have to relocate the record and may put treatment into Notes or forget it. | Add an optional Treatment field in the same save, then offer “Save and add exercises”. |
| 6 | **Important history is buried.** [Background](case-therapist-ux-review-screens/6-background-768-en-light.png) starts with referral details. [Medication](case-therapist-ux-review-screens/6-medication-1440-en-light.png) follows several histories. | I have to read down the page to find what matters before the patient gets on the table. | Lead with complaint, precautions, red-flag review status and medication. Distinguish “Not assessed” from an explicit negative finding. |
| 7 | **Compare separates related exercises.** [Visits 9 and 10](case-therapist-ux-review-screens/5-exercises-1440-en-light.png) show Clamshell and Hamstring Stretch as removed and added. Session titles scroll out. | I mentally match doses across columns and can mistake a side change for a new exercise. | Match by exercise identity, highlight side and dose changes separately, pin dated headers and hide the list during comparison. |
| 8 | **An assignment creates more work.** [Prompt](case-therapist-ux-review-screens/3-prompt-1440-en-light.png) asks to open the list already visible. [Progress](case-therapist-ux-review-screens/3-empty-1440-en-light.png) offers another assignment even with outstanding forms. | I can create duplicate paperwork and still have no result. | Default to “Assign and fill”. If a pending form exists, open it first and make a new assessment an explicit second option. |
| 9 | **Small controls and hidden tabs slow bedside use.** [Tablet portrait](case-therapist-ux-review-screens/6-background-768-en-light.png) loses a third of its width to navigation. [Phone](case-therapist-ux-review-screens/5-prev-390-en-light.png) shows just the first three tabs. | I have to discover sideways scrolling and aim precisely at filters. | Collapse navigation on tablets, keep the active tab in view, add a visible overflow affordance and give controls 44 × 44 px hit areas. |
| 10 | **The form history is hard to identify.** [Assessments](case-therapist-ux-review-screens/6-assessments-1440-en-light.png) has two indistinguishable pending ROM rows and a 9/11 badge. | I cannot confidently choose the right reassessment or explain whether 9 means filled or outstanding. | Show “9 of 11 filled · 2 pending”, date/time and source visit. Group pending work first and offer a type filter. |

## 2. Walkthrough of the seven flows

### How to read the timings

I used local Chromium with a mouse and keyboard. These are **planning estimates for a person**, based on actions walked, excluding investigation, screenshots and pauses between commands. Ranges include reading and short synthetic notes. The counts treat each action button, menu choice or row as one click. They exclude typing, individual field focus, scrolling and the OS file picker. Keyboard entry and dropdown interaction can add taps. The browser timings below measure automation only. No live patient or timed human usability study was involved.

| Flow | Approximate working time | Clicks or selections | Result |
|---|---:|---:|---|
| 1 · Patients to case | 15–30 s desktop, 30–50 s narrow | 2 after typing Sarah | Overview answers most questions. Diagnosis needs scrolling. |
| 2 · One complete visit | 3–5 min plus setup | About 30–36 plus dose entry | Visit, treatment, exercises, Pain Assessment and test fee saved. |
| 3 · Reassess | 40–75 s per form attempt | 7 per case form plus cells | Four assignments, no usable readings. A valid repeat trend could not be timed. |
| 4 · Review 10 visits | 15–30 s scanning headings | 9 switches from #10 or 10 list selections including #10 | Fast when warm. Compact layout requires Back or arrows. |
| 5 · Compare two visits | 10–20 s to select and scan, 30–60 s with narrative | 4 per custom pair, 2 via session menu for previous | Both pairs opened. Reading takes longer than selection. |
| 6 · History, forms, file | 20–40 s history, 10–20 s forms, 20–35 s file | 1 for Background, 2 to view a form, about 6–8 for upload and retrieval | Found medication, opened a filled form and verified the downloaded file. |
| 7 · Summary, close, reopen | 35–60 s with short summary | 2 + 3 + 2 from Overview | Closed state clear. Reopening restored edits. |

### Flow 1 · What can I tell in 30 seconds?

From Patients I searched Sarah, opened **Sarah Gg Demo**, then **Lower Back Rehabilitation** among two active cases. Body area and title made the choice easy. The profile displays a long cause under the case name. A one-line excerpt would make the two choices easier to scan.

| Question | Answer I could establish |
|---|---|
| Better than at the start? | Pain scores are lower. Before treatment went from 7 to 1, after treatment from 6 to 0. That alone does not establish improvement in every measure. |
| Diagnosis? | Chronic L4–L5 lumbar disc herniation with mild right L5 radicular irritation. The first sentence is useful. The rest of the paragraph pushes other information down. |
| Last session? | #10 on 1 November 2026, 45 minutes, pain 1 → 0. The last measurement date in Progress is later. |
| What is outstanding? | Two ROM assignments dated 17 December. A discharge summary remains a draft. I would check whether both assignments were intentional. |

**Verdict:** plausible within 30 seconds on a familiar laptop with a scroll. The chart and pain map occupy prime space while diagnosis and the draft sit lower. On a phone I would not rely on hitting that target. Put the first diagnosis sentence and any reviewed precautions before the chart. Let “2 assessments to fill” name the forms. Keep the full chart in Progress.

### Flow 2 · Log a visit on QA Astra

- **Setup.** Find patient first prevented accidental duplication. I used a synthetic number, created one patient, then one shoulder case. The case date and visit date defaulted to today. No activation or reminder action was used.
- **Session.** Add session → adjust 45 to 40 minutes → pain 6 before and 3 after → notes and feedback → Save session. The saved record opened directly. Both pain sliders initially displayed 0. A visible “Not measured” state would distinguish untouched from confirmed zero. The optional progression choices include both Stable and No change. Explain the distinction or combine them.
- **Treatment.** Scroll to Treatment → Add → enter treatment → Save treatment. This should be in the initial form between observations and response. Preserve the quick inline correction afterward.
- **Exercises.** The picker initially offers 48 results. Defaults were 3 sets, 10 reps, once daily, 3 days per week, side unset. I added three, edited reps inline and removed one with row-level confirmation. Keep the confirmation. Put side beside sets and reps and hide equipment, frequency and notes behind a compact expansion when unchanged. Keep the current search and filters. There was no visible way to reuse a plan in Sarah’s later visits.
- **Assessment.** Assign template → open picker → Pain Assessment → Assign → Fill → select pain → Save answers. Only one session template was available. Offer “Fill Pain Assessment” directly. [Worst pain over recent days](case-therapist-ux-review-screens/2-pain-1440-en-light.png) is distinct from the two visit scores and should remain a separate answer.
- **Payment.** Add payment → enter amount → Save payment. The date and Session Fees category were ready. The [reopened session](case-therapist-ux-review-screens/7-reopened-1440-en-light.png) showed the paid amount. Keep the short form and show currency explicitly where clinics use more than one currency.

### Flow 3 · Reassess ROM and strength

**Reproduction on QA Astra.** Assessments → Assign template → Select a template → ROM Assessment → Assign → No thank you → Fill. The five case choices were named clearly. Muscle Strength Assessment followed the same path. The [laptop matrix](case-therapist-ux-review-screens/3-entry-1440-en-light.png) makes left and right easy to scan. The [portrait matrix](case-therapist-ux-review-screens/3-strength-768-en-light.png) has no previous values beside the inputs. Neither form offered an examination date. Both rounds therefore used 17 December. A two-week interval could not be simulated.

1. Entered 110° left and 150° right for shoulder and 3/5 left and 5/5 right for deltoid. Saved each. [Progress after one attempt per type](case-therapist-ux-review-screens/3-once-768-en-light.png) offered to assign both. Reopening ROM showed blank cells.
2. Retried with complete grids and with sequential key presses followed by Tab. On observed saves, even with visible numbers, the outgoing answer for ROM was `{"field_14":[]}` and strength was `{"field_15":[]}`. The UI showed success. This narrows investigation to the form and submission path. It does not establish which library or server component is responsible.
3. Assigned one fresh form of each type and tried changed values of 130° left shoulder and 4/5 left deltoid. [Second ROM entry](case-therapist-ux-review-screens/3-repeat-1440-en-light.png) → [four unfilled assignments](case-therapist-ux-review-screens/3-final-1440-en-light.png) → [no progress values](case-therapist-ux-review-screens/3-empty-1440-en-light.png). The session Pain Assessment did persist, so this failure was specific to the tested matrix forms.

**Release test.** Save partial and complete matrices, including zero and blank cells. Hard refresh, reopen and verify exact side, units, date and count. Never silently replace a blank with zero. If only one valid form exists, show a dated baseline table and “Record another assessment to see change”. The current [ProgressSeriesCard](../../../resources/js/spa/pages/physio/patients/case/progress/ProgressSeriesCard.tsx) already has a one-entry table branch. I could not verify that state on QA Astra. For a repeat, show previous values as dated reference text outside the editable cells. Do not prefill a new examination with old findings.

**Sarah’s ten-second test.** I could see falling pain and two prominent declines. I could not tell which measures went up or identify every decline in ten seconds. I verified the following from the local Progress response, using the first and last recorded numbers for each side. The May 14 entry had no numeric cells. September 26 and November 1 matched. November 5 contained a subset.

| Measure | Left, Sep 26 → Nov 5 | Right, Sep 26 → Nov 5 |
|---|---|---|
| Neck | 70° → 70° | 70° → 72° (+2°) |
| Shoulder | 170° → 150° (−20°) | 170° → 155° (−15°) |
| Deltoid | 5/5 → 4/5 (−1 grade) | 5/5 → 5/5 |
| Bicep | 5/5 → 4/5 (−1 grade) | 5/5 → 4/5 (−1 grade) |

Right neck was the only increase in these readings. No recorded muscle grade increased. A number moving up does not by itself establish clinical improvement. For the remaining measures say “Last measured Nov 1”. The lower-back case has a generic joint grid. It does not specify a movement such as flexion or provide a lumbar row. Display the movement and measurement context before inviting comparisons.

The [ROM scale](case-therapist-ux-review-screens/3-filter-1440-en-light.png) runs from 0° to 360°. A 2° change disappears at that scale. The [strength chart](case-therapist-ux-review-screens/3-chart-390-en-dark.png) has four legend items and overlapping traces. Keep units, dashed sides, shapes, checked chips and the Both option. Add exact values on tap, a table view, a summary scoped to visible filters and an explicit comparison period. Label the empty May point or omit it. Equal spacing makes the final four days look as long as several months.

### Flow 4 · Move between visits

- At 1440 the list stays beside the open visit. I selected #10 through #1. Dates, minutes and paired pain values make scanning efficient. At 1024, 768 and 390 I opened #10, used Previous nine times to #1, then Next to #2. Back returns to the list. Previous and Next are absent in the desktop split layout.
- Rapid switching felt responsive on the local machine. The compact view changes from list to detail and the controls sit near the top. After reading a long visit I have to return upward. [At the end of a phone visit](case-therapist-ux-review-screens/4-end-390-en-light.png), the case header remains and the visit identity is gone. Pin a narrow “#2 · Jun 3 · Previous · Next” strip and restore the selected row on Back. Verify the new title and body swap together on slow connections.
- A date is easy among ten rows. There is no date jump or “pain rose” filter. Sarah has no within-visit increase. There is a rise in **after** pain from #5 (2) to #6 (3). That is a different search. Offer “Higher after treatment” and “Higher than last visit” as separate filters. Show the compared numbers in results.

### Flow 5 · Compare visits

**9 vs 10.** Compare → #9 → #10 → Compare. The summary calls out seven changed rows. Duration increases from 30 to 45 min. Pain goes 2 → 1 versus 1 → 0. Each visit reduces pain by one point. Payment stays $30.00. Repeated “Changed” labels tell me less than “15 min longer” or “before −1, after −1”.

**1 vs 10.** Six changed rows. Duration falls from 60 to 45 min. Both before and after scores are six points lower. The notes describe a substantial change in activity. This is the best discharge shortcut. For daily work, promote the existing [More → Compare with previous session](case-therapist-ux-review-screens/5-menu-1280-en-light.png) to a visible button. Keep custom selection. Offer **First vs latest** on Overview and Progress.

### Flow 6 · Background, Assessments and Files

**Background.** The referring diagnosis and chief complaint are easy to distinguish once the tab is found. The complaint explains sitting intolerance and functional impact. Medication is a useful list after past history, family history and general health. I found no explicit red-flag or precaution heading in the rendered Background text for Sarah. That gives me no basis to infer a negative screen. Show status, author and last review date at the top, with a link to the underlying information. Preserve full narrative below.

**Assessments.** Filled and Not filled are written out. The two pending forms lead the list, which helps. The same assignment date appears twice. Dates such as Nov 1 and Sep 26 recur for different types and historical times include midnight. Use one row per assessment with a type label, measured date, source visit and completion status. Offer Pending, ROM, Strength and All. Move the pain map below the list on crowded widths. A filled form opens read-only. [Phone ROM](case-therapist-ux-review-screens/6-rom-390-ar-light.png) becomes a long stack and repeats its title. Keep paired sides together where possible. Give Inspection & Palpation long answers section headings and paragraph spacing. I did not separately open that form.

**Files.** Files → Upload document → choose PDF → Other → Upload. The [confirmation](case-therapist-ux-review-screens/6-upload-1440-en-light.png) asks to view documents while the new row is already visible. After leaving and returning I found [QA-Astra-test.pdf](case-therapist-ux-review-screens/6-qa-1440-en-light.png) with category, type, size and date. Download returned exactly the uploaded bytes. I found no in-page Open action. I verified the file contents by byte comparison, without opening an external viewer. Make the filename open a preview, retain Download, move Delete into More, replace the prompt with a single message and “Open file”.

### Flow 7 · Close and reopen

Overview → Add discharge summary → Save summary produced a Draft. More → Close Case → [confirm end date](case-therapist-ux-review-screens/7-confirm-1440-en-light.png) explained which areas would lock. The [closed case](case-therapist-ux-review-screens/7-closed-1440-en-light.png) had a read-only banner and the [closed visit](case-therapist-ux-review-screens/7-session-1440-en-light.png) retained View and Download while editing disappeared. More → Reopen Case immediately restored [normal controls](case-therapist-ux-review-screens/7-reopened-1440-en-light.png). I left the case active.

Keep the banner and lock explanation. Surface the draft and outstanding forms together before closing. Closure succeeded with four unfilled assignments. Offer “Review pending forms” and “Close anyway”. Hide the instruction to assign a physical exam while closed. Put Reopen beside the banner for authorized users.

## 3. Compare layout decision

**Use the full case width during comparison.** At 1440 the 320 px list remains under the case header while the two narrative columns get roughly 280 px each. At [1024](case-therapist-ux-review-screens/5-first-1024-en-light.png) the app already hides the list and supplies Back. Extend that behavior to desktop. At [390](case-therapist-ux-review-screens/5-prev-390-en-light.png) the session switch shows one side at a time, forcing recall. Stack earlier and later values within each row on narrow screens.

```text
‹ Back to sessions       Compare with previous   First vs latest   Choose visits
7 changed rows           [✓] Show changed rows only              Show all 9

                         #9 · 05 Oct 2026         #10 · 01 Nov 2026
                         Open session             Open session
──────────────────────── keep dates and numbers visible on scroll ────────────────
Duration                 30 min                   45 min       +15 min
Pain before              2/10                     1/10         −1
Pain after               1/10                     0/10         −1
Notes                    Stable, no flare-ups…    Pain free…   Expand both
Treatment                Strength progression…    Review…      Expand both
Exercises
  Clamshell              Each side · 4 × 7        Side unset · 4 × 14
                         30 s · 5 days/week       Time unset · 7 days/week
  Hamstring Stretch      Both sides · 4 × 12      Each side · 4 × 8
                         2 kg · 4 days/week       35 s · 5 days/week
  Glute Bridge           4 × 12                   Removed
  45° Side Bend          —                        Added · Dose missing
Assessments              ROM, Strength, Pain      Pain
```

- Default to changes for a quick review, with the number of hidden rows always visible. Keep dates pinned even when unchanged rows are hidden. Restore the previous selection and scroll position on Back.
- Use one tinted row with a specific text delta or Added / Removed / Side changed. Reserve a generic change marker for narrative that cannot be summarized safely. Let the reader expand both texts together. Avoid automatic clinical interpretations.
- The [current matcher](../../../resources/js/spa/pages/physio/patients/case/compare/compareRows.ts) uses name plus side. Match exact identities and sides first. For a unique remaining exercise pair show side as a changed field. Preserve distinct left and right prescriptions and flag ambiguous duplicates for review. Never convert missing dose to zero.
- On phone show “#9 2/10 → #10 1/10” within the Pain before row. Keep a compact sticky date pair. In Arabic place the older visit at the reading start and isolate each number with its unit.

## 4. Readability by tab and field

High means the issue could change what I record or understand. Medium means recurring effort or a missed control. Low means a small delay.

| Surface | Problem | Severity | Specific recommendation |
|---|---|---|---|
| [Overview](case-therapist-ux-review-screens/1-summary-1440-en-light.png) | Diagnosis and Cause are clearly labelled, but a long diagnosis faces an almost empty Notes card. The severity and pain-map counts have different contexts. | High | Lead with diagnosis and dated precautions. Keep a two-line excerpt and Show more for the narrative. Never clamp an active warning. Date the map. |
| [Session list](case-therapist-ux-review-screens/4-list-1440-en-dark.png) | Date, duration and colored pain pair are compact. The small arrow needs a visible key. | Medium | Add Before → After /10 above the column. Use 14 px tabular numbers and keep the full row clickable. |
| [Open session](case-therapist-ux-review-screens/4-session-390-ar-dark.png) | Visit actions become icons, including Delete. Long notes displace treatment. Empty dose labels take space. | High | Keep Notes, Feedback and Treatment as separate headings with a divider. Show 3–4 lines plus expansion. Put Delete in More and remove unused dose rows in read view. |
| [Compare](case-therapist-ux-review-screens/5-dose-1440-en-light.png) | Tinted blocks and “Changed” repeat. Doses wrap. Dates vanish during scrolling. | High | Sticky dated headings, one difference per row, paired expansion and clear /10 labels. Use color only to reinforce words. |
| [Progress](case-therapist-ux-review-screens/3-chart-390-en-dark.png) | Small ticks, crowded dates and coincident traces make the legend insufficient. Selected chips are dim in dark mode. | High | Exact change table first, shorter dates with year in card title, full date on tap. Increase label contrast. |
| [Assessment list](case-therapist-ux-review-screens/6-assessments-1440-en-light.png) | Title and status are distinct, but uppercase headers and assignment metadata are faint. Fill and Delete occupy little space. | Medium | Darker headings in light mode, larger row actions, explicit counts and grouped dates. Separate destructive actions. |
| [Open form](case-therapist-ux-review-screens/6-rom-768-en-dark.png) | Form title repeats. Numeric cells lack ° or /5, prior measurement and visible movement definition. | High | One title, sticky column headings, unit next to each field, previous dated values and a clear unsaved indicator. Keep the roomy inputs. |
| [Background](case-therapist-ux-review-screens/6-background-1440-en-light.png) | Referral, Referral reason and medical history require a linear read. Medication is far below the complaint on narrow screens. | High | Lead with a short safety and complaint section. Use strong field names, 1.5 line height and about 60–75 characters per line for long text. |
| [Files](case-therapist-ux-review-screens/6-files-1440-en-dark.png) | Name and type are easy to find. Download and Delete compete, with no obvious preview. | Medium | Make filename the primary link, group size with type and keep a single Upload action when empty. |
| [Discharge](case-therapist-ux-review-screens/7-closed-1440-en-light.png) | Draft and closed states are distinct. Missing diagnosis guidance still suggests edits. | Low | Suppress edit guidance while closed and show the date and reason for closure near the banner. |

**Formatting.** Retain short localized month names and include the year where dates span years. Use one date style per language and local time with a clear AM/PM marker when needed. Use min for visits, s for holds, kg for weight, sets × reps, ° for ROM, /5 for strength, /10 for pain and consistent two-decimal amounts. A missing value should read “Not recorded” or a defined dash. Keep zero visible. Keep the shared rounded cards, restrained dividers and title icons. A new border around every field would make scanning harder.

**Light and dark spot checks.** The 11 px TEMPLATE header uses #9ca3af on white, about **2.54:1**. It reaches **7.03:1** on the dark card. Selected 14 px joint text gives roughly **4.87:1 light** and **3.49:1 dark** after estimating the 12% tint over the card. Aim for at least 4.5:1 for this small text. These are samples from computed colors, not a full accessibility certification. Status words, checkmarks, dotted lines, marker shapes and pain numbers generally support color. Overlapping lines still conceal data.

## 5. Arabic and right-to-left review

| Location and evidence | Observation and recommendation |
|---|---|
| [Case header](case-therapist-ux-review-screens/3-progress-1024-ar-dark.png) | “Chronic” remains in English beside شدة متوسطة. Localize the structured case type, for example مزمنة where it describes الحالة. Preserve patient-entered text and case names. |
| [Session on phone](case-therapist-ux-review-screens/4-session-390-ar-dark.png) | The paid badge reads visually as 30.00$ alongside Arabic punctuation. Use one isolated currency string in the agreed local format. Preserve the mirrored pain arrow and add قبل / بعد as visible context. |
| [Compare](case-therapist-ux-review-screens/5-dose-768-ar-light.png) | English exercise names meet Arabic side labels and dose text. Give the name its own line, isolate numeric units and use automatic direction for user-entered paragraphs. The translated Added and Removed labels are useful. |
| [Assessments](case-therapist-ux-review-screens/6-assessments-390-ar-light.png) | The selected tab is reduced to a fragment at the left edge. The blank last-filled value consumes a row. Scroll the active tab fully into view and use لم يُعبّأ بعد for a pending form. |
| [Strength graph](case-therapist-ux-review-screens/3-chart-390-ar-dark.png) | The Arabic legend wraps. The last point has no visible date tick. Chronology runs left to right with a right-to-left interface. Label both endpoints and preserve a consistent time direction across charts. The plotted direction itself was not demonstrably wrong. |
| [ROM form](case-therapist-ux-review-screens/6-rom-390-ar-light.png) | يسار and يمين are clear. Add degrees beside the numbers, keep the side label with the field, and reduce duplicated headings. |

In the sampled dates, counts and scales I saw consistent Western digits, including 9/11 and 2026. I did not reproduce a mixed ١٦ / 16 sequence or a reversed navigation action. Keep numeric groups intact in both directions. Do not automatically translate clinical free text.

## 6. Device results and evidence index

| CSS viewport | Most important problem | Recommendation and screenshots |
|---|---|---|
| 1440 × 900 | The visit list is valuable during browsing but pushes comparison prose into narrow columns. Fill measured 39 × 28 px, Add session 135 × 36, Compare 119 × 38. | [List](case-therapist-ux-review-screens/4-list-1440-en-light.png) · [Compare](case-therapist-ux-review-screens/5-dose-1440-en-dark.png). Hide the list only while comparing. Give compact buttons larger touch areas. |
| 1024 × 768 | The second header line, navigation and case header leave little vertical space. The [two-column comparison](case-therapist-ux-review-screens/5-first-1024-en-light.png) reaches only the start of Notes on the first screen. | Collapse the rail and header when reading. Keep [Back to sessions](case-therapist-ux-review-screens/4-return-1024-en-light.png) and the paired comparison headers visible. |
| 768 × 1024 | With navigation expanded, [Background](case-therapist-ux-review-screens/6-background-768-en-light.png) has roughly 440 px for the card. Some tabs are outside the strip. The [entry grid](case-therapist-ux-review-screens/3-typed-768-en-light.png) makes better use of the full width. | Default to an icon rail or drawer. Recalculate layout on rotate and ensure the soft keyboard leaves the focused cell and Save reachable. |
| 390 × 844 | [Compare](case-therapist-ux-review-screens/5-prev-390-en-light.png) uses a session switch. [Joint filters](case-therapist-ux-review-screens/3-chart-390-en-dark.png) measure 32 px tall. The sticky case header obscures the start of rows while scrolling. | Compress the floating header to one line. Keep 44 px navigation buttons, enlarge chips and pair the two values vertically. [Final session content](case-therapist-ux-review-screens/4-end-390-en-light.png) cleared the bottom bar. |

**Coverage.** Repeated Patients → Sarah → case, session navigation, and both custom comparisons in English and Arabic, White and Dark, at all four widths. The core 160 captures cover ten views in each combination. No document-level horizontal overflow was measured in those captures. The tab strip can still hide items. I did not find a permanently unreachable final action behind the bottom bar in the sampled phone views. These are Chromium viewport simulations. Physical iPad touch, iOS keyboards, browser chrome, device safe areas and actual phone glare remain unverified.

**Timing detail.** Across the 16 runs the automated patient search through the first rendered case panel took about 1.9–2.6 seconds including a 0.95 second search wait. Desktop selection of ten rows took 1.6–1.8 seconds. Compact opening, nine Previous actions and one Next took 2.0–2.2 seconds. These include short scripted delays and do not measure time to finish reading or each network response. The compact run ended on #2 as expected. The first screenshot pass resized a live page, while the repeat runs opened the page at the target width. Sidebar state can therefore differ.

**Reading the evidence.** Open the [screenshots directory](case-therapist-ux-review-screens/). Names use flow, view, width, language and theme. For example, `5-dose-768-ar-light.png` shows the scrolled comparison. Some captures show the same screen at different scroll positions or during chart animation. Use the settled **3-chart** set for final plot values. QA entry screens are separate from Sarah’s read-only views. Two supplemental menu and chart captures use 1280 px. The repository ignores audit PNG files, so keep the directory next to the report when sharing locally.

| View | English light | English dark | Arabic light | Arabic dark |
|---|---|---|---|---|
| Overview | [1440](case-therapist-ux-review-screens/1-overview-1440-en-light.png) | [1440](case-therapist-ux-review-screens/1-overview-1440-en-dark.png) | [1440](case-therapist-ux-review-screens/1-overview-1440-ar-light.png) | [1440](case-therapist-ux-review-screens/1-overview-1440-ar-dark.png) |
| List | [390](case-therapist-ux-review-screens/4-list-390-en-light.png) | [390](case-therapist-ux-review-screens/4-list-390-en-dark.png) | [390](case-therapist-ux-review-screens/4-list-390-ar-light.png) | [390](case-therapist-ux-review-screens/4-list-390-ar-dark.png) |
| Open session | [390](case-therapist-ux-review-screens/4-session-390-en-light.png) | [390](case-therapist-ux-review-screens/4-session-390-en-dark.png) | [390](case-therapist-ux-review-screens/4-session-390-ar-light.png) | [390](case-therapist-ux-review-screens/4-session-390-ar-dark.png) |
| 9 vs 10 | [1440](case-therapist-ux-review-screens/5-prev-1440-en-light.png) | [1440](case-therapist-ux-review-screens/5-prev-1440-en-dark.png) | [1440](case-therapist-ux-review-screens/5-prev-1440-ar-light.png) | [1440](case-therapist-ux-review-screens/5-prev-1440-ar-dark.png) |
| 1 vs 10 | [1024](case-therapist-ux-review-screens/5-first-1024-en-light.png) | [1024](case-therapist-ux-review-screens/5-first-1024-en-dark.png) | [1024](case-therapist-ux-review-screens/5-first-1024-ar-light.png) | [1024](case-therapist-ux-review-screens/5-first-1024-ar-dark.png) |
| Progress | [1024](case-therapist-ux-review-screens/3-progress-1024-en-light.png) | [1024](case-therapist-ux-review-screens/3-progress-1024-en-dark.png) | [1024](case-therapist-ux-review-screens/3-progress-1024-ar-light.png) | [1024](case-therapist-ux-review-screens/3-progress-1024-ar-dark.png) |
| Strength | [768](case-therapist-ux-review-screens/3-chart-768-en-light.png) | [768](case-therapist-ux-review-screens/3-chart-768-en-dark.png) | [768](case-therapist-ux-review-screens/3-chart-768-ar-light.png) | [768](case-therapist-ux-review-screens/3-chart-768-ar-dark.png) |
| Assessments | [1440](case-therapist-ux-review-screens/6-assessments-1440-en-light.png) | [1440](case-therapist-ux-review-screens/6-assessments-1440-en-dark.png) | [1440](case-therapist-ux-review-screens/6-assessments-1440-ar-light.png) | [1440](case-therapist-ux-review-screens/6-assessments-1440-ar-dark.png) |
| Open ROM | [768](case-therapist-ux-review-screens/6-rom-768-en-light.png) | [768](case-therapist-ux-review-screens/6-rom-768-en-dark.png) | [768](case-therapist-ux-review-screens/6-rom-768-ar-light.png) | [768](case-therapist-ux-review-screens/6-rom-768-ar-dark.png) |
| Background | [768](case-therapist-ux-review-screens/6-background-768-en-light.png) | [768](case-therapist-ux-review-screens/6-background-768-en-dark.png) | [768](case-therapist-ux-review-screens/6-background-768-ar-light.png) | [768](case-therapist-ux-review-screens/6-background-768-ar-dark.png) |
| Files | [390](case-therapist-ux-review-screens/6-files-390-en-light.png) | [390](case-therapist-ux-review-screens/6-files-390-en-dark.png) | [390](case-therapist-ux-review-screens/6-files-390-ar-light.png) | [390](case-therapist-ux-review-screens/6-files-390-ar-dark.png) |

## 7. Recommended work order

### Quick wins · estimated under an hour each

These estimates cover a focused UI edit with a local check. They exclude release testing and translation review.

1. Replace the ambiguous pain headline with explicitly labelled endpoints using the already available scores.
2. Suppress the off-filter summary when a single side is selected until it can be recalculated.
3. Replace 9/11 alone with a localized filled / assigned label and pending count.
4. Remove the invitation to revisit Files when upload succeeds on Files. Do the same separately for Assessments.
5. Darken the light table header and brighten selected dark chips. Check both themes.
6. Add ° and /5 to the respective form headings and a Before → After key to the list.
7. Hide empty Weight, Duration and Notes in read-only exercise cards. Keep entered zeros visible.
8. Replace the untranslated case type and suppress the closed-case assignment hint.

### Bigger changes, in priority order

| Priority | Work | Acceptance check |
|---|---|---|
| **Blocking** | Repair numeric matrix submission and success feedback. Check the [survey renderer](../../../resources/js/spa/components/common/canvas/survey/SurveyForm.tsx) and [case submission](../../../resources/js/spa/pages/physio/patients/case/CaseTemplateModals.tsx). | Exact cells survive refresh. Partial and full entries work. One reading yields a baseline, two yield a correct trend. Failed saves preserve typed work. |
| High | Make reassessment date, movement, previous values, filter-aware changes and pending forms part of one workflow. | From Right, only right-sided changes appear. Missing dates and missing values cannot masquerade as measurements. |
| High | Save treatment with the session and offer a reviewable previous exercise plan. | Reuse three exercises, change one dose and omit another before saving. Never copy pain, fees or assessment answers. |
| High | Reorder Overview and Background around diagnosis, warnings, change and next action. | A therapist can locate the four opening answers in 30 seconds in either language and tell unknown safety status from a negative screen. |
| High | Build full-width Compare with sticky dates, aligned dose changes and shortcuts. | A reader can identify both visits at the bottom, find a changed side and return to the same list position. |
| Medium | Improve tablet navigation, touch sizing and file viewing. | Verify on physical devices with a keyboard open. No clipped active tabs, hidden final actions or precision taps. |

## 8. Preserve what already works

- Overview opens first. The patient breadcrumb, active status, last visit and task link are useful anchors.
- The session list pairs date, duration and pain. Keep the list during normal desktop review and the compact Back / Previous / Next controls.
- Keep today’s date, the editable duration, short payment dialog, inline exercise correction and scoped removal confirmation.
- Keep separate ROM and strength templates, bilateral inputs, written statuses, degree and grade axes, explicit sides and selectable joints.
- Keep the closed-case banner, read-only views, downloads and explicit end date.

## 9. QA Astra cleanup inventory

All test writes were made through the local UI on **17 December 2026**. No existing patient was edited. No manual database changes, real messages, reminders, activation links, remote environments, application edits, staging of files or commits were involved. The demo interface was returned to English and Colored after testing. The app displayed automatic in-app notifications. I left them untouched.

| Item | What to find and remove |
|---|---|
| Patient | **QA Astra**, file **P-90000012**, qa.astra@example.com, synthetic +1 202 555 0147. One patient created. |
| Case | **QA Astra Shoulder Review**, Shoulder, start Dec 17. Closed and reopened the same day. Left **active**. The discharge summary begins “QA Astra test discharge.” |
| Session | #1, Dec 17, 40 minutes, pain 6 → 3, synthetic notes, feedback and treatment. |
| Exercise links | Alternate Lateral Pulldown, left, 2 × 8 edited to 2 × 12. Barbell Incline Shoulder Raise, left, 3 × 9. Both once daily, three days per week. 45° Side Bend, left, 4 × 10 was added and already removed. No exercise library entries created. |
| Session assessment | One filled Pain Assessment, worst pain 6 and synthetic free text. |
| Case assessments | Two ROM and two Muscle Strength assignments. Repeated save attempts left all four marked Not filled. No verified numeric baseline. |
| Payment | **$1.00** Session Fees on Dec 17. Check this entry when cleaning up so the test fee does not remain in income totals. |
| Document | **QA-Astra-test.pdf**, Other, displayed as 11.3 KB. |

For cleanup, verify the file number first. Check the payment and attachment before removing the visit, case and patient through the normal local workflow. I did not test cascading deletion or remove the QA record.
