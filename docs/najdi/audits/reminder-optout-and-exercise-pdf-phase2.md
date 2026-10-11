# Phase 2 report: reminder opt-out and exercise program PDF

Source: reminder-optout-and-exercise-pdf-recon.md

## Branch
- Branch: exercise-edit-bugs
- HEAD: 7d02fb7d (nothing committed, pushed or merged; all work is uncommitted in the tree)

## Test results (inside myproject-app-1)
- Scoped run (new reminder tests, new PDF tests, AppointmentReminderTest, SendFixedTimeAppointmentRemindersCommandTest): 117 passed, 631 assertions, 0 failed.
- Full suite, run 1: `php artisan test --parallel --processes=4 --exclude-testsuite=Browser`: 3991 passed, 8 skipped, 0 failed (16333 assertions).
- Full suite, run 2: identical, 3991 passed, 8 skipped, 0 failed (16333 assertions).
- Known PatientProfilePageTest line 368 failure: did not fail in either run. Not touched.

## Migration
- 2026_10_07_000001_add_appointment_reminder_preference_to_patients_table (additive, default true, disabled_by nullable).
- Applied to local dev only. All 39 existing patients rows read appointment_reminders_enabled = true, appointment_reminders_disabled_by = null.

## Files
Created:
- database/migrations/2026_10_07_000001_add_appointment_reminder_preference_to_patients_table.php
- app/Domains/Patients/Actions/Patient/SetPatientAppointmentRemindersAction.php
- app/Domains/Patients/DTO/Patient/SetPatientAppointmentRemindersData.php
- app/Domains/Patients/Events/PatientAppointmentRemindersChanged.php
- app/Domains/Patients/Exceptions/PatientRemindersTurnedOffByPatientException.php
- app/Domains/Appointments/Actions/RearmPatientUpcomingRemindersAction.php
- app/Domains/Appointments/Actions/CancelPatientUpcomingRemindersAction.php
- app/Domains/Appointments/Actions/RearmAppointmentReminderAction.php
- app/Domains/Appointments/Listeners/ApplyPatientReminderPreferenceListener.php
- app/Domains/Exercises/Actions/ExportExerciseProgramAction.php
- app/Domains/Exercises/DTO/ExerciseProgramDocument.php
- app/Domains/Exercises/Exceptions/ExerciseProgramTooLargeException.php
- app/Domains/Exercises/Support/ExerciseImageEmbedder.php
- resources/views/exports/exercise-program.blade.php
- resources/views/exports/partials/text-lines.blade.php
- resources/views/filament/physio/patients/partials/appointment-reminders-confirm-modal.blade.php
- tests/Feature/Domains/Patients/PatientAppointmentRemindersTest.php
- tests/Feature/Domains/Exercises/ExerciseProgramPdfTest.php

Changed: ActivityDescriptionResolver, ActivityLabels, RearmTherapistUpcomingRemindersAction, AppointmentReminderRepository, AppointmentReminderService, AppointmentReminderEligibility, Patient model, PhysioPatientListRepository, Patient panel Profile page and blade and CSS, ManagesAppointmentBooking, ManagesSessionPanelExercises, PatientProfile page and blade, AppointmentDetailPayload, AppServiceProvider, physio icon component, appointment booking modal, appointment detail modal, booking host alpine partial, case-session-panel blade, booking-appointment-form-modal, patientDetails.css.

## Decisions and deviations
- PDF download is a Livewire action (downloadExerciseProgram in ManagesSessionPanelExercises), not a new route. The session panel already holds the patient, case and session context and its guards, so no ids come from the request.
- The audit label for reminder.skipped_patient_opted_out is "Reminder Skipped, Patient Opted Out"; the prompt only asked for a label, no exact text.
- Opt-out and opt-in side effects run through an event and listener (PatientAppointmentRemindersChanged, ApplyPatientReminderPreferenceListener) plus the Cancel and Rearm actions, rather than inline in the Action.
- Other unlabelled reminder.* actions were not labelled, as instructed.

## Arabic spike
Fixtures: Arabic patient and exercise names, a long multi-line Arabic instruction paragraph, one mixed Arabic and English line. Output in storage/app/tmp (gitignored): exercise-program-arabic-spike.pdf plus layout and order text dumps.
- Shaping: text runs are painted as joined presentation forms, so letters are connected, not isolated.
- Line order: the separate logical lines are painted top to bottom in source order (source offsets 4, 154, 284, then the long line), checked from the recorded text runs.
- Not confirmed: the mixed Arabic and English line could not be matched back to the source programmatically, and the very long line wraps into two painted lines whose second half is ambiguous in the analysis.
- I could not view the page. No PDF rasterizer exists in the container or host, so a human should open storage/app/tmp/exercise-program-arabic-spike.pdf and check the mixed line and the wrapped line by eye.
- No font or engine change was attempted.

## Follow-ups
- AppointmentReminderService::send() skips the plan and lockout checks (pre-existing, not fixed).
- The fixed-time batch eligibility gap (pre-existing, not fixed).
- Visual check of the Arabic spike PDF.
- Alpine 3 dots menu state and the new confirm modal are not covered by Pest; they need the jsdom harness.

---

# Phase 2b: exercise program PDF redesign

Same branch and tree, nothing committed.

## Test results (inside myproject-app-1)
- Scoped run (Exercises folder plus PatientAppointmentRemindersTest): 48 passed, 183 assertions.
- Full suite run 1 and run 2 (`php artisan test --parallel --processes=4 --exclude-testsuite=Browser`): identical, 4001 passed, 8 skipped, 0 failed (16379 assertions).

## Files
Created:
- app/Domains/Exercises/Support/ExerciseVideoQr.php (QR data URI, bare host, short link)
- resources/views/filament/physio/patients/partials/exercise-program-confirm-modal.blade.php
- public/fonts/inter/Inter-Regular.ttf, Inter-SemiBold.ttf, LICENSE.txt (SIL OFL)

Rewritten or changed:
- resources/views/exports/exercise-program.blade.php (new design)
- app/Domains/Exercises/Actions/ExportExerciseProgramAction.php (new row data, clinic block, hasDose, steps, humanize, page-number geometry)
- app/Domains/Exercises/Support/ExerciseImageEmbedder.php (placeholder deleted, returns null when there is no usable image)
- app/Filament/Physio/Patients/Concerns/ManagesSessionPanelExercises.php (exercisesWithoutDoseCount)
- resources/views/filament/physio/patients/livewire/case-session-panel.blade.php (warning wiring)
- tests/Feature/Domains/Exercises/ExerciseProgramPdfTest.php
ExerciseProgramDocument was not changed. No schema changes.

## Deviations from the prompt
- Font location: Inter is in public/fonts/inter and loaded with @font-face like Amiri, not in storage/fonts, because storage/fonts is gitignored and would be missing after a deploy. Only Regular and SemiBold are used: dompdf maps weight 600 and above to bold, so the bold face is the SemiBold file. No font cache problem occurred; DejaVu Sans remains the fallback.
- QR library: no composer change. chillerlan/php-qrcode 5.0.5 is already in composer.lock as a dependency of filament/filament, so it is used directly. If Filament ever drops it, this needs to become a direct requirement.
- Card page breaks: page-break-inside: avoid applies to the card head always, and to the whole card only when its text is short (about 14 printed lines or fewer). A long card is allowed to break, because forcing it whole left a blank first page in the Arabic sample.
- Layout mechanics: the image and QR are absolutely positioned inside a relative body with a min-height, not floated. dompdf pushed inline content beside a float a second time and broke the dose strip. The image box height is computed from the embedded JPEG.
- Colors: the dose strip tint is #E6F4F2, a teal tint chosen by eye (no value was given); brand blue is the existing export accent #1a6b9e.
- Dev image check: the dev storage disk is the real R2 bucket, so nothing was uploaded and no dev rows were kept. The attach test ran in a database transaction that was rolled back, with a faked local disk holding the jpg and library WebP (verified: zero documents left, same audit-log count before the transaction rolled back).
- hasDose treats weight 0 and duration 0 as no value, consistent with what the card prints.
- Typed numbers or bullets at the start of an instruction line ("1.", "-") are stripped, since the card numbers steps itself.

## Clamshell image check
Clamshell (exercise 4) is a seeded library exercise with no source_exercise_id and no exercise_documents rows, so it has no cover image. The embedder ran, found no image document, and returned the old placeholder; nothing is read from R2 in that case. Tetsing and Testo only have PDF documents, which are not images. With a static jpg attached to Tetsing and the library animated WebP (0001.webp) attached to Clamshell, both appeared in the PDF. The jpg took the static path (GD decode, resize, JPEG). The WebP took the animated path (first ANMF frame rewrapped as a still WebP, then GD decode). Viewed as rendered pages, not just asserted.

## Samples in storage/app/tmp (gitignored, not committed)
- exercise-program-sample-full.pdf (3 pages: images, video QR, all dose fields, note, equipment, empty exercise)
- exercise-program-sample-dev-session.pdf and exercise-program-sample-dev-session-with-images.pdf (the real dev session: Tetsing, Testo, Clamshell)
- exercise-program-arabic-spike.pdf (Arabic fixture)
- render-dev-samples.php is the throwaway script that produced the dev samples; delete it when finished.
All were rasterized with pdf.js in headless Chromium and looked at page by page.

## Arabic result (2b)
- Shaping and joining: correct in names, headings, steps and the note. Amiri is used for Arabic, Inter for Latin.
- Mixed Arabic and English line ("... 3 sets مع Resistance band ..."): reads correctly on one line.
- Defect, not fixed (out of scope, needs a shaper change): when one Arabic step is longer than a line, its wrapped lines are in the wrong order. The start of the sentence ends up on the lower line, below the continuation. Single-line Arabic text is fine. This affects any Arabic instruction over roughly 90 characters. It comes from the shaper reversing the whole string before dompdf wraps it, so the fix is in ArabicTextShaper (wrap before reversing), not in this view.

## Follow-ups
- Arabic wrapped-line order (above). Highest priority for Arabic-speaking patients.
- Dev session data has no sets, reps or duration, so its PDF shows only names and instructions; the new warning modal will appear for it.
- Alpine confirm modal behavior (Download anyway, Cancel) is asserted only as rendered markup in Pest; click behavior still needs the jsdom harness.

---

# Phase 2c: Arabic wrap fix and two small fixes

Same branch and tree, nothing committed.

## Test results (inside myproject-app-1)
- Scoped run (Exercises folder, PracticeTimezoneChangeRearmTest, PatientAppointmentRemindersTest): 67 passed, 288 assertions.
- Full suite run 1 and run 2: identical, 4008 passed, 8 skipped, 0 failed (16397 assertions).

## 1. Already in the diff, nothing added
- (a) Opted-out exclusion in RearmTherapistUpcomingRemindersAction: present. Settings re-arm uses the filtered unsentScheduledQuery; the timezone path uses findReminderEligibleScheduledOnOrAfterDate plus a separate findOptedOutUnsentScheduledOnOrAfterDate that only counts. The summary carries skipped_opted_out, and the arm() gate stays as the safety net. Test exists (PracticeTimezoneChangeRearmTest: 3 opted-out appointments, no skip audit rows, skipped_opted_out = 3).
- (b) The 60 cap counts only assignments whose exercise row exists (whereHas('exercise')). Test exists ("does not count an assignment whose exercise row is missing toward the cap").

## 2. Arabic wrap
- ArabicTextShaper::shape() and render() take an optional maxCharsPerLine. Null keeps the old behavior (ar-php limit 200); a test compares the default output with a direct ar-php call, and Latin text is unchanged.
- New directive @arabicTextWrapped($text, $chars). @arabicText is untouched. The shared text-lines partial takes an optional $chars.
- Safety guard: ar-php drops text when a word is longer than the line limit, so such text keeps the default limit.
- exercise-program.blade.php uses it for steps, description and notes only. Chars per line come from the column: 609 px inside a card, minus 186 for an image, minus 99 for a QR, minus the step number or note padding, divided by 6.3 px per character. Amiri 10.5pt measures 5.1 to 5.4 px per character on real sentences; at 5.6 a 53-character line in the narrowest card still got re-wrapped by dompdf, so 6.3 is the value kept. That gives roughly 105, 72, 87 and 54 characters for steps in the four column cases.
- Rasterized and checked by eye: a long Arabic step reads top to bottom, right to left, sentence start on the first line, in both the full-width card and the card with image and QR. A long mixed step (Arabic with "sets", "Resistance band", "Foam roller") also reads correctly across its lines.
- Small extra: the therapist note callout no longer splits across pages.
- New tests: wrapped line count and order, mixed line, default path identical, Latin unchanged, long-word guard.

## 3. Same problem in the other PDFs (report only, not fixed)
- Yes. patient-record (28 uses) and therapist-export-case-report (29 uses) print free text such as diagnosis, family history, notes, activities and medical history through plain @arabicText inside normal-width boxes. Any Arabic value longer than about one line (roughly 120 characters at full width, less inside table cells) is reversed and then wrapped by dompdf, so its first printed line holds the end of the sentence. Confirmed with a small harness using the same markup and a 190-character Arabic paragraph: the first printed line starts at the sentence-ending full stop. The harness showed placeholder glyphs instead of letters (a font setup problem in the harness itself), so only the line order was confirmed there, not the letter shapes.
- The fix would be the same: @arabicTextWrapped with a per-field chars value.
- case-report, patient-case-report and patient-session-report have no @arabicText at all; I did not check whether they print Arabic any other way.
- Short fields (names, titles) are unaffected.

## 4. Cleanup
- storage/app/tmp/render-dev-samples.php deleted, along with two scratch scripts I made for measuring.
- The four sample PDFs and the Arabic spike dumps remain in storage/app/tmp (gitignored).
