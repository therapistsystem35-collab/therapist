# Flow 1 finish progress

Started 2026-12-16. Branch work/from-play. No commit, no stage. Tests on therapist_testing_booking only.

## Preconditions (checked 2026-12-16)
- MESSAGE_CHANNEL=log: OK.
- .env MAIL_HOST=sandbox.smtp.mailtrap.io (remote, NOT local). Tests force MAIL_MAILER=array, so Phases 1-5 are safe. Phase 6 browser runs must override MAIL_MAILER/MAIL_HOST to the local catcher (127.0.0.1:1025, UI 8025 is listening). .env is not edited for this.
- Unrelated uncommitted work already in tree at start (physio AppointmentsPage, AppointmentRepository, PhysioPatientListRepository, lang appointments, BookingPatientPicker.tsx). Do not touch or revert. AppointmentsPage.test.tsx is in that set: Phase 3.5 must not overwrite it.
- Dev DB backup: not yet taken (needed before the first migration).

## Phases
- [x] Phase 1 booking code (HUS-90, 89)
- [ ] Phase 2 prove what is built
- [ ] Phase 3 remaining gaps
- [ ] Phase 4 booking link (HUS-81)
- [ ] Phase 5 spec
- [ ] Phase 6 full proof
- [ ] Report

## Log

### Phase 1 step 0 (2026-12-16): recon and backup
- Gap confirmed: public returning patients match on phone + `patients.file_no` (`ReturningPatientMatcher::matchFile`, `BookingFileNumber::forms`), file numbers are sequential (`PatientFileNoRepository::generateFileNo`). No booking code column exists.
- Patient creation paths found: `PatientRepository::createPatientRecord` (used by `PatientService` therapist add / booking accept, and `AdminCreatePatientAction`), seeders (`Patient::query()->create` / `firstOrCreate`), one raw insert in `FullDemoDatasetSeeder`, and `PatientFactory` in tests.
- Dev DB backup taken before any migration: `/tmp/claude-1000/s/513073445058/scratchpad/therapist-dev-before-booking-code-20261216-100516.dump` (pg_dump -Fc, 1.27 MB, 100 table-data entries). Baseline: 341 patients (5 soft deleted), md5(id||file_no||updated_at) = da9f3f428b88bbde60e86b81804c1e52.

### Phase 1 step 1: booking code column, generator, backfill
- Test first: `tests/Feature/Domains/Patients/PatientBookingCodeTest.php` (17 cases) ran red (no column), then green after the change: 17 passed.
- Added `config('booking.patient_code_length')` = 8, floor 6 and cap 32 in `PatientBookingCode::length()`. Alphabet `34679ACDEFGHJKMNPQRTUVWXY` (no 0/O, 1/I/L, 2/Z, 5/S, 8/B). `random_int` draws; clash with the same therapist (removed files included) draws again.
- `IPatientBookingCodeGenerator` / `PatientBookingCodeGenerator` (bound in `PatientsServiceProvider`). `Patient::booted()` creating hook fills an empty code, so every Eloquent creation path (repository, admin, booking accept, seeders, factory) gets one. `FullDemoDatasetSeeder` raw insert sets it explicitly. `booking_code` is in `Patient::$hidden`.
- Migration `2026_12_16_000001_add_booking_code_to_patients` adds nullable `booking_code` varchar(32) + unique (therapist_id, booking_code), then runs `BackfillPatientBookingCodesAction`. The action fills only NULL/'' codes with a guarded `DB::table` update (no updated_at change); also `php artisan patients:backfill-booking-codes`. Twice = once is tested.

### Phase 1 step 2: phone + booking code on the public page, file number refused
- Tests updated first (helpers post `booking_code`; `ReturningPatientMatcherTest` now tests `matchCode`, the file number and partial codes never match, 3 queries for hit and miss; `FileNumberFlowTest` gained "refuses the file number field ... never reaches a URL", audit `verification` = `booking_code`, code absent from audit rows and the request row; `CreateBookingRequestTest` validation datasets on `booking_code`; `BookingExtrasTest`/`BookingScenarioGapsTest` file number shape tests replaced by code input shape tests; `BookingMessageCostTest` accepted message carries the code, not the file number). The new flow test ran red before the matcher change was finished.
- Server: `ReturningPatientMatcher::matchCode` (equality on `booking_code`, same 3 queries per call). `BookingCodeInput::normalize` (upper case, Arabic digits, spaces/dashes dropped; empty or > 32 chars = typing error, not counted). `BookingFileNumber` deleted (dead). DTO fields `fileNumber` -> `bookingCode`, `INVALID_FILE_NUMBER` -> `INVALID_BOOKING_CODE`, flow state key `file_number` -> `booking_code`, request input `booking_code`, error key `booking_code`. Per phone / per IP limits, Turnstile, honeypot and the single NO_MATCH answer are unchanged.
- Secrecy: code not in OLD_INPUT (never flashed back), `dontFlash(['booking_code'])` in bootstrap/app.php, `booking_code` added to `ActivityPresenterRegistry::BOOKING_REDACTED_FIELDS`, `Patient::$hidden`. Redirects carry no code (tested). The therapist booking email has no file number or code (unchanged, `BookingTherapistMail.tsx`). WhatsApp body parameters are already masked in the log channel and redacted from Meta error text (`WhatsAppParameterRedactor`).
- Copy (en + ar): details title/lead, label "Booking code" / "رمز الحجز", hint (WhatsApp message or portal home), no-match next step, "Don't know your booking code?", error, therapist settings `enabled_info`.
- Run: `tests/Feature/Domains/Booking` serial, therapist_testing_booking: 1426 passed, 4 skipped, 0 failed.

### Phase 1 step 3: where the code is shown
- `PatientProfileResource` adds `booking_code` (treating therapist only, the route already refuses others). `PatientHomeResource` relationships add `bookingCode` and `bookingFor` (ward first name, null on own file).
- Tests: `PhysioPatientProfileTest` "shows the treating therapist the patient booking code", `PatientHomeTest` "shows the patient their own booking code". Written before the resource change, but I did not run them red first. Now: 38 passed together with PatientBookingCodeTest.

### Phase 1 step 4: file number still shown to therapists (coordinator note)
- Checked: `file_no` generation (`PatientFileNoRepository`), storage, the add-patient flow (POST /api/physio/patients answers `data.id`, the SPA opens the profile), the profile `file_no`, recent patients and admin views are unchanged by this work.
- Test `PhysioTemplatesPatientsProfileTest` "keeps the sequential file number when a therapist creates a patient, and never shows the therapist the booking code": two creates give P-n and P-(n+1), each has a booking code, the profile answers `file_no` and has no `booking_code`. Passed.

### Phase 1 step 5: spec replaced (coordinator), therapist never sees the code
- REVERSED: `booking_code` removed from `PatientProfileResource`, the physio profile type, the profile identity row and the physio lang keys. Those files are back to their committed state. Profile tests now assert absence (`PhysioPatientProfileTest` "shows the therapist the file number and never the patient booking code", vitest "never shows a booking code, even if one were sent").
- Code shown only in: patient portal home (`PatientHomeResource.relationships[].bookingCode` / `bookingFor`, guardian sees dependents, test "shows a guardian the booking code of each dependent") and admin patient view (`AdminPatientDetailResource.therapists[].booking_code`, `PatientDetail.tsx` with copy button, en + ar keys).
- Server enforcement: `Patient::$hidden = ['booking_code']`; the only resources naming the column are the portal home and admin detail resources. Grep found no `patients.*` raw selects, `getAttributes()` dumps or other `booking_code` reads. The therapist ZIP export writes a fixed CSV column list without it.
- New `tests/Feature/Domains/Booking/BookingCodeNeverForTherapistTest.php`: sweeps every GET route under api/physio with no params or only {patient} (incl. booking-requests sheet, profile, list) plus patient search, asserting no code value and no `booking_code`/`bookingCode` key; patient record and case report PDF props through a capturing IRenderer; Patient toJson/toArray; and the accept test below.
- WhatsApp: `booking_accepted` no longer carries the file number or a code: 12 body variables (6 per half). `BookingPatientMessageBuilder` and `docs/whatsapp-booking-templates.md` updated (both halves now say the code is in the patient portal). M01 and the cost test assert 12 variables and neither value. Earlier "accepted carries the code" test change reverted. booking_confirmed (reminder builder) and verification_code never carried either.
- Copy: returning screen hint = "Find your booking code in your patient portal. No code? Book as a new patient." / "تجد رمز الحجز في بوابة المريض. ليس لديك رمز؟ احجز كمريض جديد." The "Don't know your booking code? Call the clinic" line and key removed.
- Existing patient booking as new: accept with no choice is refused (422, nothing created); `book_file:<id>` links the request and appointment to the existing file, patient count unchanged. Already the behaviour (BookingPatientResolver offers BookFile), no fix needed. Test "links a request from an existing patient who booked as new to the existing file on accept, with no duplicate".
- Dev DB: second backup `/tmp/claude-1000/s/513073445058/scratchpad/therapist-dev-before-migrate-20261216-103756.dump` (1.27 MB, 100 data entries) right before `php artisan migrate --force` (only pending migration was this one). After: 341/341 patients have an 8 char code, 341 distinct (therapist, code), md5(id||file_no||updated_at) unchanged (da9f3f42...). `patients:backfill-booking-codes` run twice: 0 and 0, codes md5 identical.

### Phase 2 step 1 (HUS-169): accept dialog
- New vitest file `resources/js/spa/pages/physio/AppointmentsPage.requests.test.tsx` (kept apart from AppointmentsPage.test.tsx, which holds unrelated uncommitted hunks and the 7 Phase 3 week tests). 18 tests: dialog opens for a needs-choice row; each choice (auto, link_existing, restore_file, create_new) posts its value with its hint and asks for a name only when needed; create_dependent with name, relationship (parent/son/daughter) and note; guardian name prefilled from the booker when the phone has no account; one phone with two files offers one "Book for" per file and posts `book_file:f2`; "Other options" opens the dialog; field errors; `request` alert.
- Red first: 3 failed (relationship, full_name, guardian_name/relationship_note errors never showed: the dialog read only `errors.request`). 15 passed.
- BUG FIXED: `AppointmentsPage.tsx` dialog now passes the 422 bag's `full_name`, `guardian_name`, `relationship`, `relationship_note` to their Fields (`error=`), `request` stays the alert. Toasts unchanged (no `form: true`, so the one-click accept failure toast is as before). Then 18 passed.
- Backend `tests/Feature/Domains/Booking/BookingAcceptDialogHttpTest.php` (10 cases): sheet row for one phone with two files offers both files + create_dependent and names both, accept `book_file:<child>` books into the child file with no new patient; create_dependent over HTTP with mother/son/daughter/other; too long relationship/full_name/guardian_name/note come back on that field key, never `request`, nothing saved; missing relationship comes on `request` with the pick message. Not red first (server already right): 10 passed.

### Phase 2 step 2 (HUS-170): Back from Review
- Back from review lands on details (BookingScreenParts::progress). That is the real previous step: the code screen only proves the phone; a verified phone is never asked again, and a changed phone is sent to the code step (tested).
- New `tests/Feature/Domains/Booking/BookingBackFromReviewTest.php` (4): codes off, details keep name / booking for / booker / phone and resubmit reaches review; codes on, review back is details (not /code), details keep the answers, the same phone resubmits straight to review with no second code, also after 2 minutes; codes on, a changed phone goes to the code step; returning patient: back to details with the phone kept, the booking code never in the response, retyping the code reaches review.
- Red first: "codes on ... same phone goes straight back to review" failed with `phone: A code was just sent. Please wait 60 seconds` .
- BUG FIXED: `SubmitBookingDetailsAction` issued a new WhatsApp code on every new-patient details submit, even for the phone this session had just verified. After Back the patient was blocked for 60 s, and after 60 s was sent a paid code they did not need. Now a phone matching `BookingOtpService::verifiedPhone` returns ACCEPTED (same as codes off); the submit still checks block and limits under the lock (`CreateBookingRequestAction`). Then 4 passed; regression set (BookingFlowUx, BookingOtp* x4, FileNumberFlow, PublicBookingFlow, PublicBookingRedesign, EdgeCaseSweep): 182 passed.
- Vitest: `details.test.ts` new describe "details screen after Back from the review (HUS-170)" (3: fields prefilled from state, posted unchanged, Arabic) and `review.test.ts` "has a Back link to the details step, not the code step (HUS-170)". 18 passed in the two files. Not red first: the screens were already right.

### Phase 2 step 3 (HUS-171): rejected message
- New `tests/Feature/Domains/Booking/BookingRejectedMessageTest.php` (7): reason is body variable 5 in English and the same slot of the Arabic half (10 variables) for time_unavailable, not_taking_new, other (other = "Please contact the clinic", the therapist's words never sent); a returning patient's waiting request (public link and patient portal source) rejected sends nothing and queues no job; flag off + reject through `POST /api/physio/booking-requests/reject` sends nothing; the default is off (config default `false` and `.env.example` read as text, because phpunit.xml forces the env).
- Vitest: AppointmentsPage.requests.test.tsx "reject dialog says whether the patient is told" (2: messagesPatient true/false). 20 passed in the file.
- Not red first: all already correct. Spec decision 7 still says "no reason to the patient"; that is Phase 5 (spec).

## Choices
- Booking code alphabet `34679ACDEFGHJKMNPQRTUVWXY` (also drops 2/Z, 5/S, 8/B), default length 8, floor 6, cap 32. Not an env key, a config number.
- Codes are generated in a `Patient::creating` hook (calls the bound generator) so every creation path gets one, rather than editing each caller.
- The migration runs the backfill itself so a deploy needs no manual step; the artisan command exists for reruns. The backfill writes through `DB::table` so `updated_at` and every other column stay untouched.
- Wrong-format input (e.g. a file number in the code field) counts as a miss with the generic answer; only empty or > 32 chars is a typing error that does not count (same rule as before).
- Internal names kept: rate limit keys/config `file_match_*`, `FILE_NOT_FOUND`, `setFileMatch`. Renaming them would touch many files for no behaviour change. Test file `FileNumberFlowTest.php` kept its name (content now booking code).
- The matched code stays in the server side session for the re-match at submit (as the file number did); never flashed, never in a URL.
- Portal home hides declined relationships (unchanged), so a patient who declined reports access does not see that file's code there; they can still book as new and the therapist links the file on accept.
- Admin ar lang file mirrors English by convention; the new admin keys were given real Arabic as the brief requires.
- Returning screen no longer shows the "call the clinic" line under the form (the spec sentence replaces it); the no-match and locked panels are unchanged.
- `copyText` moved from BookingStatus.tsx into `resources/js/spa/lib/clipboard.ts`, shared by the new `BookingCodeValue` component.
- Removed the unused `$strikeLimit` parameter from the renamed `SubmitBookingDetailsAction::matchCode`.

### Phase 1 final runs (2026-12-16)
- Backend `tests/Feature/Domains/Booking` serial, therapist_testing_booking: 1430 passed, 4 skipped (fixture recorders), 0 failed.
- Backend outside the folder (PatientBookingCodeTest, PatientHomeTest, AdminPatientsTest, PhysioPatientProfileTest, PhysioTemplatesPatientsProfileTest, PatientTherapistDetailTest): 67 passed, 0 failed.
- Vitest (lib/booking, patient HomePage, physio PatientProfilePage, admin PatientDetail, physio settings): 30 files, 344 passed, 0 failed.
- tsc --noEmit -p . (host): 1 error, `calendarDefaults.tsx(14,7) 'narrow' is declared but never read`. That file is not modified in the working tree, so the error was already there before this work. No errors in files touched here.
- `graphify update .` run.
- [x] Phase 1 done (not committed).
