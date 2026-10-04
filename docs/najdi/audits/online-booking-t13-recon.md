# Online Booking T13 Recon: Intake Step and Mapping on Accept

Date: 2026-10-04. Spec v1.2.1 section 7.2 step 6, 11.1 step 6, rule 6, decision 5, 15.4.5, 15.4.6.

## Inputs

1. `booking_settings.intake_enabled`, `booking_requests.intake` (encrypted JSON, already in the schema and purged by T10).
2. The patient step state from T5, `CreateBookingRequestAction`, `BookingPatientResolver` (T7), the pending sheet.

## Design

1. **Step 6 in the public flow**, between identity and review (plain page, no JavaScript). Routes `GET and POST /book/{slug}/intake`. Fields, all optional: main complaint, pain area, pain level 0 to 10, progression (returning patients only), medical history, allergies, current medications. Text capped at 1000 characters. "Skip for now" is a second submit button, always visible. When the therapist turned intake off the step redirects to review, and anything posted is dropped.
2. **Flow state.** `BookingFlowState` keeps the answers and an "intake done" flag (answered or skipped). `resumeStep()` returns `intake` after identity while the step is enabled and not done, so review is unreachable without passing it.
3. **Cleaning** (`BookingIntake::sanitize()`, pure): unknown keys, unknown areas, an out of range or non integer pain level, and progression for a new patient are dropped. Free text keeps its line breaks but loses control characters, trailing spaces and runs of blank lines. An intake with nothing in it becomes null. The Action cleans again server side and stores nothing when intake is off.
4. **Storage**: on the request only (encrypted cast, Eloquent writes), for the pending route and the direct confirm route alike.
5. **Mapping on accept** (`BookingPatientResolver::copyIntake()`): only into a patients row this accept created. Medical history and allergies into `pmh` (allergies under a labelled "Allergies:" line), medications into `referral_medication`, main complaint into `note`, only the parts that were given. Eloquent `forceFill()->save()`, so the encrypted casts apply. Pain area, level and progression never leave the request.
6. **Sheet.** The expandable "View intake" shows labelled lines (main complaint, history, allergies, medications, pain area, pain level, progression) for the therapist. Not in the email, not in the audit payload (spec 12.1.3, 21.3).

## Decisions

1. **Pain area is a checklist of 18 fixed body regions, not a drawn body map.** A body map needs JavaScript and an image asset, and there is no browser here to check it. The stored value is a list of region keys, so a drawn map can fill the same field later.
2. **"Created" is decided before the call for linked users.** `PatientService::createForTherapist()` returns a reloaded row, so `wasRecentlyCreated` is always false. For a new user (no owner, dependent) the row is always new. For "Link to existing" the resolver checks whether any row (trashed or not) existed for that user and therapist first: none means the link row is new and gets the intake, otherwise it is an existing or restored file and is left alone.
3. A returning patient's direct confirm and an accept on an existing file keep the intake on the request and copy nothing (rule 6).
4. Purge needs no change: T10 already nulls `intake` with the name.

## Risks

1. The intake text is health data in the therapist's own patient file after accept. It is encrypted at rest like the other note fields, and the therapist sees it before accepting.
2. Existing T5 flow tests default intake off in their helper so they keep going from identity to review. Intake has its own test file.
