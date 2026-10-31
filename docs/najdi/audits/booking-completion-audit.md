# Online booking: completion audit (Phase 1, read only)

Date: 2026-10-31. Branch `booking-appointment`, HEAD `0804660c`. Spec: `docs/najdi/specs/online-booking-spec.md` v1.7. No code was changed.

**Status update, 2026-10-31 evening:** Parts A and B are built and approved, Part C is built and waiting for approval, all uncommitted. M1 to M4 are fixed. Section 23 is the Part A fix log; Parts B and C, the env slimming and every test run are in `docs/najdi/audits/booking-changes-report.md` (sections 4, 5, 7 and 11). Line references in sections 1 to 22 are still at `0804660c` and describe the code before Part A.

Line references are at `0804660c`. Paths are under `app/Domains/Booking/` unless they start with `app/`, `resources/`, `routes/`, `config/`, `lang/`, `public/`, `docker/` or `tests/`. `BookingPublicController.php` is `app/Http/Controllers/PublicSite/BookingPublicController.php`. Where the spec and the code disagree, this file says so and does not pick a side.

## 1. Summary

The flow is built end to end, and the parts that protect data hold up. The therapist lock, the re-checks under it, idempotency, the file match, the limits, expiry, the manage link, strikes and the audit trail all work as the spec says, and they are tested. Every booking test passes. Every task in section 24 has code; the gaps are inside tasks, not whole tasks missing.

What stands between this branch and shipping is a short list:

| # | Must fix before shipping | Why | Status |
|---|---|---|---|
| M1 | Edge 35: accepting a request can silently restore a soft deleted patient file, and that restore skips the plan patient limit | Breaks rule 6 and edge 35. The spec decided this in v1.6.4 but the code was never changed (section 9) | **Fixed in Part A** (A1, A2) |
| M2 | The accept re-check sizes the slot with today's session length, but the appointment is booked with the length stored on the request | After the therapist changes a session length, an accept can overbook a slot or run past working hours, or a free slot shows as a conflict. Breaks rule 3 (section 14) | **Fixed in Part A** (A3) |
| M3 | The "you already have a request" screen is not the normal "Request sent" screen. It has no manage link and no length row | A stranger can still tell that a phone already has a request waiting. Breaks 15.4 item 1.1 and edge 55 (section 6) | **Fixed in Part B** (B1) |
| M4 | The phone owner hint is read from the request but checked again at accept | If the owner account appears after the submit, the therapist can only reject. When the owner is only the guardian of a child file here, "Link to existing" books the parent (section 8) | **Fixed in Part A** (A4) |
| M5 | Production settings for the first release (section 20) | Three HMAC keys, the queue worker and scheduler, the Meta keys and the provider switch. A missing key takes every booking page down | Open. Part B adds fail fast checks (B4, B5); the ship checklist comes in Part E |

Each section below gives the status per item, marks the Medium and Low gaps, and names the edge cases no test covers.

### Status by area

| Area | Status | Section |
|---|---|---|
| Therapist booking link | Done | 3 |
| Working hours | Done | 4 |
| Available and blocked days | Done, 2 gaps | 5 |
| New vs returning, phone and file number check | Done, 1 privacy gap (M3) | 6 |
| OTP through Meta `verification_code` | Done behind the flag. 2 optional pieces missing | 7 |
| Pending requests | Done, 2 gaps (M4) | 8 |
| Accept and reject | Partial (M1, M4) | 9 |
| `booking_confirmed` to new patients | Done. Failures are invisible | 10 |
| Cancellations | Done, 4 gaps | 11 |
| Reschedules | Partial. The request row goes stale | 12 |
| Expired or unanswered requests | Done, 2 gaps | 13 |
| Double booking and slot races | Done, 1 High gap (M2) | 14 |
| Fake bookings and no-shows | Done | 15 |
| Rate limits | Done, 3 gaps | 16 |
| Mobile and iPad layout | Phones done. Tablet layout and width tests missing | 17 |
| Emails to the therapist | Done, 2 gaps | 18 |

### How this was checked

1. Four parallel read-only reviews of the code against the spec: the public flow, the request lifecycle, the therapist side with messages, and a re-check of the 47 findings in `online-booking-flow-review.md` (26 October). M1 to M4 and these items were then confirmed again in the code by hand: the patient cancel expiry check, the "clinic has been told" copy, the flood pause order, the English dates in emails, the 640 px column, the replay token, the slot listing limiter and the missing allowlist key. The other references come from the reviews and were not each re-opened.
2. Tests, run in `myproject-app-1` on the isolated test database:

| Path | Result |
|---|---|
| `tests/Feature/Domains/Booking` | 1002 passed, 3 skipped (the two dump and scratch helpers, which skip unless an env var is set) |
| `tests/Feature/Domains/Automation` | 25 passed |
| `tests/Unit/Domains/Booking` | 5 passed |
| Physio booking modal, patient profile and subjective info booking tests | 27 passed |
| `tests/Feature/Security/PestBookingScopeTest.php` | 2 passed |
| `tests/Unit/Architecture/CrossDomainImportTest.php` | 3 passed (review item X1 is fixed) |
| `AppointmentWhatsAppMessageTest`, `AppointmentLinkRoutesTest` | 18 passed |
| `tests/Concurrency/BookingConcurrencyTest.php` | 18 passed, but only with `PEST_DB_DATABASE=therapist_testing_booking` and without `--parallel`. Run any other way, all 18 error out on a database guard |

**`tests/Concurrency` is in no suite in `phpunit.xml`.** The usual full-suite command (`--exclude-testsuite=Browser`) never runs it, so CI never proves the lock. It needs its own CI step.

## 2. Severity key

1. **High:** wrong data, a broken spec rule or a privacy leak in the default flow. Fix before shipping.
2. **Medium:** a real gap a patient or therapist will hit, or a spec mismatch with visible effect. Fix before or right after shipping.
3. **Low:** polish, rare paths, or the spec and code needing to agree on wording.

---

## 3. Therapist booking link

| Item | Status | Evidence | Gap | Untested edge cases |
|---|---|---|---|---|
| Feature flag: `/book` and `/booking` return 404 when off | Done | `app/Http/Middleware/BookingPublicPage.php:27`, `routes/web.php:170,193` | Low: `throttle:booking-public` runs before `BookingPublicPage` (`routes/web.php:170`), although the comment at `:168-169` says the flag check runs first | Covered by `BookingFeatureFlagSurfacesTest` |
| Code `XXXX-XXXX` with no lookalikes, unique across live and retired links, case insensitive | Done | `Services/BookingSlugService.php:17,28-41`, `Repositories/BookingSlugRepository.php:14-30` | None | Covered by `BookingSlugActionsTest:21-69` |
| Reset link: old code and every redirect die (edge 26) | Done | `Actions/ResetBookingLinkAction.php:51-53`, `Actions/ResolveBookingLinkAction.php:44-54` | None | Covered |
| Old name link redirects 301 to the code (edge 25) | Done | `BookingPublicController.php:947-953`, `BookingRegenerateCodesCommand` | Low: a 301 on a POST step URL turns into a GET and drops the form | 301 of a POST sub-path |
| Closed page when booking is off or the subscription is locked out | Done | `Services/BookingOpenGate.php:24-43`, `closed.blade.php` | None | No HTTP test of the closed page for a locked out subscription (engine tests only) |
| Status line with the real reason, copy, WhatsApp share, QR, visits line | Done | `app/Filament/Physio/Livewire/PhysioSettingsBookingTab.php:485-525,902-917` | Low: the visits line wording differs from 5.7.5 | Covered |

## 4. Working hours

| Item | Status | Evidence | Gap | Untested edge cases |
|---|---|---|---|---|
| Per location, per weekday, several ranges, no overlap | Done | `Actions/SaveWorkingHoursAction.php:71-130` | Low: the range rules are written twice, also in `PhysioSettingsBookingTab.php:694-816` (review X7) | Covered |
| Session plus buffer must fit one range | Done | `Services/AvailabilityService.php:288-292,389-391` | None | Covered by `AvailabilityRulesTest:40-115` |
| Enabling with no hours is refused (5.4.1) | Done, stricter than the spec | `Services/BookingSetupService.php:74-87` | Low: the code needs hours on **every** offered location; the spec says "any". The spec should say which | Covered |
| Changing hours, lengths or capacity flags pending requests as conflicts (5.4.4, edge 8) | Partial | `Services/BookingRequestSheetService.php:121-143` | See M2: the conflict check uses the current session length, not the request's. A request that is off the current slot step grid also shows as a conflict | Session length change, step change and horizon shrink are untested |
| Slot step: Automatic gives 30, or 15 under 30 minutes | Done | `Models/BookingSettings.php:91-100` | None | Covered |

## 5. Available and blocked days

| Item | Status | Evidence | Gap | Untested edge cases |
|---|---|---|---|---|
| Horizon (today is day 0), no past dates, minimum notice in the practice zone | Done | `AvailabilityService.php:177-186,265,393-395` | None | Covered |
| Blocks: full day, range, partial day, one location or all, no past blocks | Done | `Services/BookingBlockValidator.php:68-97`, `Repositories/BookingOccupancyRepository.php:18-26` | Low: a timed block that spans several dates applies its hours on every day (`AvailabilityService.php:429`). The spec describes only "date plus time range" | Timed block over several days |
| Block over pending requests: "Reject all" or "Keep them" (5.4.2, edge 7) | Done | `Actions/CreateBlockAndRejectRequestsAction.php:27-36` (one transaction) | Low: a request that arrives between the preview and "Reject all" is not rejected. It shows as a conflict later | That race |
| Block over appointments: warning only (5.4.3) | Done | `Services/BookingBlockImpactService.php:29-65` | None | Covered |
| Calendar: days without times disabled, horizon days marked, Morning, Afternoon and Evening groups, length shown | Done | `resources/views/booking/partials/calendar.blade.php`, `times.blade.php:8-11` | None | Covered by `PublicBookingCalendarTest` |
| Zone label in the page language (6.3.2) | Done except one screen | `Support/BookingZoneLabel.php:16-28` | Low: the "This time was just taken" screen shows times with no zone label or length (`resources/views/booking/taken.blade.php:13-20`, 20.4) | Untested |
| DST (edge 13) | Done | `AvailabilityService.php:319-325,374-387` | Low: `isAmbiguousLocal` (6.3.3) is never called. Repeated times show once anyway because times are walked on the wall clock. A session that crosses an offset change is refused, a rule the spec does not list | Covered by `AvailabilityTimeTest` |
| "Next available" on the landing page | Done | `BookingPublicController.php:108-114` | Low: it uses the shorter session length before the type is known, so a new patient can be shown a time they are not offered | Covered |

## 6. New vs returning, phone and file number check

| Item | Status | Evidence | Gap | Untested edge cases |
|---|---|---|---|---|
| Two choices on landing; changing type clears time and details | Done | `resources/views/booking/landing.blade.php:27-39`, `Support/BookingFlowState.php:40-47` | None | Covered |
| libphonenumber, E.164, comparable form, HMAC hash, `PhoneE164Normalizer` unchanged | Done | `Services/BookingPhoneService.php:43-171` | Low: it also refuses landlines and accepts Lebanese mobiles that libphonenumber rejects. Both go beyond the spec | Covered |
| Country allowlist (default `'*'`) | Partial | `config/booking.php:52-56` | Low: `BOOKING_ALLOWED_COUNTRIES` is missing from `.env.example`. Nothing stops `BOOKING_OTP_ENABLED=true` with `'*'`, which 7.2 step 4 item 2 says must not happen | OTP on with `'*'` |
| File number normalisation (trim, any case, `P-` optional) | Done | `Support/BookingFileNumber.php:24-39` | None | Covered |
| File match: this therapist, not soft deleted, owner's own row or guardian linked dependent (edges 44, 48, 49, 50) | Done | `Services/ReturningPatientMatcher.php:22-47` | None | Covered |
| Neutral no-match message, the same for every reason | Done | `Actions/SubmitBookingDetailsAction.php:121-147` | None | Covered at the details step. No HTTP test of a submit-time miss (`BookingPublicController.php:756-761`) |
| Brute-force lock: 5 per phone per therapist and 10 per IP per hour (edge 51) | Done | `Support/BookingRateLimits.php:101-116` | None | Covered by `FileNumberFlowTest:134-176` |
| File match checked again under the lock; a file soft deleted since step 4 counts as a miss (edge 43) | Done | `Actions/CreateBookingRequestAction.php:250-260,403-414` | None | Action level only |
| Strike message shown only after a match | Done | `SubmitBookingDetailsAction.php:142-144` | None | **No test** for "struck phone plus wrong file number gives the neutral miss" |
| Continue as a new patient: phone kept, slot checked at the new length (edge 17) | Done | `BookingPublicController.php:555-578` | None | Covered |
| Masked name on review | Done | `Support/BookingNameMasker.php:13-29` | None | Covered |
| **M3. A second request from the same phone shows the normal "Request sent" screen (15.4 item 1.1, edge 55)** | **Partial, High** | `BookingPublicController.php:737-743` sends ALREADY_PENDING to `botPayload` (`:852-865`): `token` null, `duration` 0, no directions. A real pending request uses `donePayload` (`:828-845`) | The done page shows the manage link box only when there is a token (`resources/views/booking/done.blade.php:27`). Anyone who types a number can tell "this phone already has a request waiting" from "request created". The honeypot answer has the same tell, which matters less | Tests check only the "Request sent" text (`PublicBookingFlowTest:426`, `BookingSubmitLimitsTest:247`). No test compares the duplicate screen with a real one |
| Created-per-phone limit answer | Partial | `CreateBookingRequestAction.php:277-282` | Low: an unproven new patient gets RATE_LIMITED, which tells a stranger the number made 5 bookings today. The spec defines no message for this | Untested |

## 7. OTP through Meta `verification_code`

OTP is off by default (`config/booking.php:35`). Everything below runs only with `BOOKING_OTP_ENABLED=true`.

| Item | Status | Evidence | Gap | Untested edge cases |
|---|---|---|---|---|
| Off: no code step, no send, no route reachable | Done | `BookingPublicController.php:969-978` | None | Covered by `FileNumberFlowTest:240` |
| Meta: `verification_code`, always `en`, code in the body and the copy-code button | Done | `Jobs/SendBookingOtpJob.php:71`, `app/Domains/Automation/DTO/WhatsAppTemplateMessage.php:31-34`, `app/Domains/Automation/Channels/MetaWhatsAppChannel.php:96-117` | None | Covered by `MetaWhatsAppBookingTest:24-64` |
| Twilio rollback with EN and AR SIDs; booking stays open under Meta without a SID | Done | `Services/BookingOtpService.php:54-62`, `config/services.php:82-83` | None | Covered |
| 6 digits, 5 minutes, hashed, 5 tries, 60 s cooldown, 3 per phone per hour, 6 per day, 10 per IP per hour | Done | `BookingOtpService.php:76-135`, `BookingRateLimits.php:136-165` | None | Covered |
| A failed send retries, lands in `failed_jobs` and scrubs the code | Done | `SendBookingOtpJob.php:74-86` | Medium, not proven: `MetaWhatsAppChannel.php:47-56` reports `whatsapp.send_failed` with the raw exception **before** the job scrubs it. If Graph echoes the parameters in an error, the 6 digit code reaches `system_errors` | The Meta failure path (tests use a fake channel) |
| Strike limit answered before proof | Partial | `BookingOtpService.php:64-66` | Low: with OTP on, a struck phone gets BLOCKED at send, before any code is proved. 15.4 item 1.4 says OTP on means nothing is answered before proof. `BookingOtpSendTest:110` asserts the current behaviour | None |
| Holds count only while OTP is on (6.1) | Partial | `BookingOccupancyRepository.php:39-54` | Low: a row with `phone_verified = true` holds whatever the current flag. This matters only for rows made while OTP was on, if it is later turned off | Flag off with a verified row |
| 7.4.4 "Verify by code instead" and the masked candidate list | Missing | No route or view | The spec says "may". Decide whether it is in scope | None |
| `SendBookingOtpAction` (7.4.5, 17) | Missing | Sending lives in `SubmitBookingDetailsAction` and `BookingOtpService::issue` | Spec text only. The docblock at `BookingOtpService.php:43` still names the class | None |

## 8. Pending requests (therapist sheet)

| Item | Status | Evidence | Gap | Untested edge cases |
|---|---|---|---|---|
| Toolbar button with count, its own Livewire component, 60 s poll | Done | `app/Filament/Physio/Livewire/BookingRequestsSheet.php:304-321` | None | Covered |
| Sorted by slot start, time left shown | Done | `Services/BookingRequestSheetService.php:56-58,184-203` | None | Same-day sort and the "under 2 hours" highlight are not asserted |
| Row: name, New or Returning, date, time, length, location, phone, strikes | Done | `BookingRequestSheetService.php:187-203` | None | Covered |
| "This number already has a file here: P-xxxx" | Done | `BookingRequestSheetService.php:175-177,214` | None | Covered by `PhoneHasFileTest` |
| **M4. Phone owner hint** | **Partial, High** | Hint from the stored `phone_owner_user_id` (`BookingRequestSheetService.php:152`). Accept looks the owner up live (`Services/BookingPatientResolver.php:67`). Names come from `reachableFileNames`, which includes guardian linked dependents (`ReturningPatientMatcher.php:67-84`) | 1. If the owner account was created after the submit, the row offers no choice. Accept answers CHOICE_REQUIRED as a toast (`BookingRequestsSheet.php:163-171`), the dialog never opens, and the therapist can only reject. 2. If the owner is only the guardian of a child file here, the hint says "This number belongs to your patient {child}". "Link to existing" then links the **parent** (blade `:138`) | Both untested |
| "Same time" note | Done | `BookingRequestSheetService.php:90-105` | None | Only exact same time at the same location is tested. Partial overlap and the other-location exclusion are not |
| Live conflict flags, Accept disabled | Done | `BookingRequestSheetService.php:121-143` | See M2 | Covered |
| WhatsApp `wa.me` prefill in the request locale, first name, display name; Call | Done | `BookingRequestSheetService.php:225-238`, `Support/BookingContactLinks.php` | Low: it uses its own whitespace collapse and a 500 character cap, not `WhatsAppVariableSanitizer` (12.1.5 says "same"). In the Arabic text the title stays Latin ("Dr.") | Covered for both locales |
| Placeholders on the calendar, hidden under filters, click opens the sheet | Done | `app/Filament/Physio/Pages/Appointments.php:289-337` | None | The click is JS only and untested |

## 9. Accept and reject

| Item | Status | Evidence | Gap | Untested edge cases |
|---|---|---|---|---|
| Lock, `lockForUpdate`, "already handled", accept refused after expiry (edges 4, 5, 6) | Done | `Actions/AcceptBookingRequestAction.php:53-71` | None | Edge 6 (accept against the expiry job) is tested only one after the other, never in parallel |
| Slot re-check before any patient is created, "This time is now full" (edge 53) | Done, but see M2 | `AcceptBookingRequestAction.php:75-86`, `Services/BookingConfirmationService.php:157-168` | Low: a location that was deleted or is no longer offered also answers "This time is now full" | Covered |
| Returning: file still reachable | Done | `BookingPatientResolver.php:46-59` | None | None |
| Link to existing (user row untouched) | Done, but see M1 and M4 | `BookingPatientResolver.php:93-105` | Medium: the dialog preselects "Link to existing" (`BookingRequestsSheet.php:56,123`), while 11.1 says the modal "requires a choice" | Phone owner who is a therapist or admin account |
| Create as dependent | Done | `BookingPatientResolver.php:110-131` | Low: the relationship is free text (`maxlength=40`). The spec says "picked" | Covered |
| **M1. Edge 35: soft deleted file, "Restore old file", "Create new file" or Reject, no default** | **Missing, High** | The Auto path returns UNRESOLVABLE (`BookingPatientResolver.php:53-58`). Link to existing goes through `PatientService::createForTherapist`, whose `findOrRestoreTherapistLink` **restores** the row (`app/Domains/Patients/Services/PatientService.php:124-141`). `BookingAcceptResolution::CreateNew` exists but nothing uses it | 1. Restores the file silently, against rule 6 and edge 35. 2. The restore returns at `:139`, before `assertCanAddPatient` (`:143`), so a therapist at the plan limit goes over it (edge 36). 3. The name field is required even for Link. Tests assert the restore (`AcceptBookingRequestTest.php:142-153,230-235`), so they must change with the fix | Plan limit together with restore. Soft deleted child file |
| Plan patient limit aborts (edge 36) | Done except the restore path | `BookingPatientResolver.php:136-145` | See M1 | Covered for new files |
| `AppointmentService::create`, clinic, `online_booking` | Done | `BookingConfirmationService.php:210-230` | Low, question: every booking, new patients included, is created as `AppointmentType::FollowUp` (`:220`). The spec says nothing. New patients probably want the first session type | None |
| Reject: lock, pending only, four reasons, Other up to 200 characters, audit, nothing sent | Done | `Actions/RejectBookingRequestAction.php:45-117` | Low: reject does not check `expires_at`, so a request that is past expiry but not yet swept can still be rejected (section 13) | Covered |
| Bulk reject | Done | `BookingRequestsSheet.php:182-232` | None | Covered |

## 10. `booking_confirmed` WhatsApp to new patients

| Item | Status | Evidence | Gap | Untested edge cases |
|---|---|---|---|---|
| New patients only, after commit, to the request phone | Done | `AcceptBookingRequestAction.php:134-136`, `Jobs/SendBookingConfirmedWhatsAppJob.php:79,95-107` | Low: it is addressed to the typed name. For a dependent that is the child, at the parent's phone | Covered by `MetaWhatsAppBookingTest:80-102` |
| Template, parameters and buttons (same builder as the reminder) | Done | `app/Domains/Appointments/Support/AppointmentWhatsAppMessageBuilder.php:113-157` | Low: `booking_requests.locale` is not used, because the template is bilingual. Decision 16 says every patient message uses it | Covered |
| Skipped under Twilio and when admin WhatsApp messages are off | Done | Job `:66,85-89` | None | "Admin WhatsApp off" is **untested** |
| Skipped when the appointment was cancelled or the request purged before the job ran | Done | Job `:76-83` | None | **Untested** |
| Audit `booking_request.confirmation_whatsapp_sent` | Partial | Job `:110-121` | Medium: no `actorType`, so it is stored as null (21.1 asks for it on every event). It means "Meta accepted it", not "delivered" | Untested |
| Failure handling | Partial, Medium | Send error: 3 tries with 10 s and 30 s backoff, then `failed()` reports `booking.confirmation_whatsapp_failed` (job `:43,57,123-134`). A failure reported later by the webhook sets the `whatsapp_messages` row to failed and fires `WhatsAppMessageFailed` with context `booking_request` (`app/Domains/Automation/Actions/ProcessWhatsAppStatusAction.php:24-41`) | Only the `appointment` context has a listener (`app/Domains/Appointments/Listeners/RecordFailedReminderDeliveryListener.php:22`). A failed booking confirmation leaves the "sent" audit standing, and nobody is told. The therapist never learns the patient did not get it. Permanent errors such as a bad number are retried 3 times | Webhook failure for a booking confirmation |
| Normal reminder still armed | Done | `AppointmentService::create` | Low: the test title in `BookingNotificationsTest:176` ("sends the patient nothing on a therapist accept") holds only under Twilio | Accept close to the appointment (reminder and confirmation together) |
| Spec text | Stale | Edges 27 and 28 still say "No booking message". v1.7 sends `booking_confirmed` on accept | Spec only | None |

## 11. Cancellations

| Item | Status | Evidence | Gap | Untested edge cases |
|---|---|---|---|---|
| Patient cancels a pending request from the manage link | Done | `Actions/CancelBookingRequestByPatientAction.php:61-80` | Low: no `expires_at` check (`:74` checks only the status). A request that is past expiry but not yet swept (up to 5 minutes) becomes `cancelled_by_patient` instead of `expired` | Cancel after `expires_at`. A cancel racing an accept (tested only in sequence) |
| Patient cancels an appointment before the cutoff, through the patient variant of `cancel()` | Done | `Actions/CancelAppointmentByPatientAction.php:65-112`, `app/Domains/Appointments/Services/AppointmentService.php:386-399` | None | Covered |
| Inside the cutoff: no button, contact the clinic (edge 23) | Done | `Services/BookingManageLinkService.php:122-125` | None | Covered |
| Confirm step, idempotent | Done | `app/Http/Controllers/PublicSite/BookingManageController.php:54-88` | Low: the patient POSTs after the therapist has already cancelled. The action returns `wasAlreadyCancelled` (`CancelAppointmentByPatientAction.php:82-84`), but the controller ignores it (`BookingManageController.php:85-87`). The patient reads "Your appointment is cancelled. The clinic has been told." (`lang/en/booking.php:238`), though nothing was sent | Untested |
| `clearJobIdUnlessClaimed()` on both cancel paths (edge 38) | Done | `AppointmentService.php:378,398` | None | Covered |
| Therapist told (email if on, plus in-app) | Done | `Services/BookingTherapistNotifier.php:50-53,83-135` | Medium: the text uses the **request's** date, time, location and patient (`:150-162`), so after a reschedule or a patient change it names the old values. Low: the in-app text for a cancelled **request** reuses the appointment copy and says "cancelled the appointment" (`lang/en/booking_mail.php:24-27`) | Cancel after a reschedule |
| Therapist cancels an online booked appointment | Done | `AppointmentService.php:365-379`. Manage page shows "This appointment was cancelled", no actions | Low: the text is the same whether the patient or the therapist cancelled. The spec (13.4) has no state for this. Low: the link goes dead 7 days after the appointment row was last **updated** (`BookingManageLinkService.php:107-113`), while 13.3 sets no end date for accepted links | Only the heading is tested. Untested: no cancel button after a therapist cancel, a POST after it, and `revertToScheduled` reopening cancel |
| Therapist "cancels" a pending request | Done as reject | `RejectBookingRequestAction` | The spec defines no other path | None |

## 12. Reschedules

Patient self reschedule is out of scope (spec 1, item 5). This section covers what happens when the therapist moves an online booked appointment.

| Item | Status | Evidence | Gap | Untested edge cases |
|---|---|---|---|---|
| "Online booked" badge stays and `source` cannot change (edge 47) | Done | `app/Domains/Appointments/Repositories/AppointmentRepository.php:219-227` | None | Covered |
| Manage page date, time, length and cutoff follow the appointment | Done | `BookingManageController.php:131-153`, `BookingManageLinkService.php:115-124` | None | **No manage page test after a reschedule** |
| **The request row goes stale** | Partial, Medium | `booking_requests.date`, `start_time`, `duration_min` and `therapist_location_id` are never updated. Booking listens only to `AppointmentStatusChanged` (`BookingServiceProvider.php:102`) | Still shows the old values: the manage page location, directions and clinic phone (`BookingManageLinkService.php:55-57`, `BookingManageController.php:138,158`); the "Add to calendar" location (`BookingManageLinkService.php:154`); the portal "Your bookings" list (`resources/views/filament/patient/pages/book-appointment.blade.php:106`); and the therapist's cancel notice (section 11). The ICS has a stable UID but no `SEQUENCE`, so some calendars will not replace an entry imported before the move | All untested |
| Patient changed on an online booked appointment | Missing (the spec says nothing), Medium | The edit modal always sends `updatePatient: true` (`app/Filament/Physio/Livewire/Concerns/ManagesAppointmentBooking.php:702`) | The original requester's manage link still shows the appointment and **can cancel it**. Upcoming counts and strikes stay on their phone | Untested |
| Capacity warning when moving by drag or resize on the calendar | Missing, Medium | `Appointments.php:507,522` skip `BookingCapacityProbeService` | The spec names only the two modal methods (10.13), so a drag can fill a slot past capacity with no warning | Untested |
| Upcoming limit and strikes follow the appointment, keyed by the request phone | Done | `Repositories/BookingRequestRepository.php:59-77`, `Actions/SyncStrikeForAppointmentAction.php:75-117` | None | After a reschedule |

## 13. Expired or unanswered requests

| Item | Status | Evidence | Gap | Untested edge cases |
|---|---|---|---|---|
| Expiry at the earlier of the response window and the slot start (9.3) | Done | `CreateBookingRequestAction.php:442-446` | None | Covered |
| `ExpireBookingRequestsJob` every 5 minutes, `withoutOverlapping()->onOneServer()` | Done | `routes/console.php:122-126` | Ops: it needs the scheduler **and** a queue worker. The mutex guards only the dispatch; the queued job has no overlap middleware. That is safe because of the row locks | Covered |
| Void sweep for locked out subscriptions (edge 10) | Done | `Actions/ExpireBookingRequestsAction.php:91-104` | Low: one `User::find` per therapist with pending requests, every 5 minutes | Covered |
| Purge daily at 03:15: name and phone after 30 days, OTPs after 24 hours | Done | `routes/console.php:129-133`, `Actions/PurgeBookingRequestDataAction.php:83-104` | Low: accepted requests are never purged (as specified), so their `phone_e164` stays forever, even after the appointment is cancelled | Covered |
| Expired request: manage page says "The clinic couldn't confirm this time" (edge 54) | Done | `BookingManageLinkService.php:93-95` | Low: expiry does not set `decided_at`, so the 7 day window counts from `updated_at` | Covered |
| Accept, reject or patient cancel on a request that is past expiry but not yet swept | Partial | Accept refuses (`AcceptBookingRequestAction.php:69`) | Reject and patient cancel do not check `expires_at` | Untested |
| Therapist told about requests nearing expiry, or expired unanswered | Not built, and the spec does not ask | An expired request simply leaves the sheet (`BookingRequestSheetService.php:54`). The only signal is a highlight under 2 hours left | Product question: should the therapist get a nudge before a request expires, or a note after one expires unanswered? Today an unanswered new patient just disappears | None |

## 14. Double booking and slot races

| Item | Status | Evidence | Gap | Untested edge cases |
|---|---|---|---|---|
| Per therapist advisory lock, key built in SQL, taken first in every decision | Done | `Services/BookingLockService.php:109-151`, called first in submit, accept, reject, expire, void and both patient cancels | Low: a therapist edit or reschedule takes no booking lock. That matches the spec (10.13 asks only for a warning) | A reschedule racing a direct confirm into the same slot |
| Capacity counted at every moment, overlaps across locations, existing overlaps treated as full (edges 1b, 1c, 1f, 37) | Done | `AvailabilityService.php:209-216,406-408,460-483` | Low: the buffer is added to existing appointments **and** to the new one, which is stricter than 6.1.8 reads | Buffer together with capacity at one location |
| Parallel direct confirms and accepts give exactly `capacity` appointments (edges 1, 45, 52) | Done | Lock plus `BookingConfirmationService.php:68,166` | None | Covered by `BookingConcurrencyTest` (18 tests, see 1) |
| Idempotent submit (edge 2) | Done, one gap | Key kept in the session (`BookingFlowState.php:216-226`), hashed and looked up under the lock (`CreateBookingRequestAction.php:268-273`) | Medium: a replay builds the done screen with `token: null` (`BookingPublicController.php:752`). If two submits race in one session, the done screen can lose the manage link and the calendar buttons, and the manage link is only ever shown there (13.1). The token could be derived again from the uuid (`BookingTokenService.php:26-37`) | The HTTP double-submit test (`PublicBookingFlowTest:396`) never reaches the replay. No test of racing submits in one session |
| **M2. Accept re-check uses the request's own session length** | **Broken, High** | The re-check builds `SlotQueryData` from the patient type only (`BookingConfirmationService.php:157-164`). The engine then takes the length from **current settings** (`AvailabilityService.php:188-190`), but the appointment is created with `$input->durationMin`, the length stored on the request (`BookingConfirmationService.php:219`) | Spec 6.2.3: "The duration is snapshotted on the request. Later setting changes do not change it." If the therapist shortens the new patient length after a request comes in, the re-check passes a shorter span and the accept books the longer one. That can exceed capacity (rule 3) or run past the working range. If the length grows, a free request shows as a conflict and cannot be accepted. The sheet's conflict flag has the same flaw | Untested: change a session length between submit and accept |
| "This time was just taken" with the next 3 times (edge 42) | Partial | `CreateBookingRequestAction.php:507-515`, `AvailabilityService.php:95-106` | Low: only times **after** the taken one are offered, so earlier free times that day are left out. No zone or length on that screen | The returning-path HTTP taken screen and the "no other times" case |

## 15. Fake bookings and no-shows

| Item | Status | Evidence | Gap | Untested edge cases |
|---|---|---|---|---|
| Nothing is created before Turnstile, honeypot and phone validation (rule 5) | Done | `CreateBookingRequestAction.php:88-114`, `SubmitBookingDetailsAction.php:54-62` | None | Covered |
| A bot sees "Request sent" | Done | `BookingPublicController.php:737-743` | See M3 (no manage link) | Covered |
| 1 pending request per phone per therapist | Done | `Services/BookingPhoneLimits.php:32` | None | Covered |
| Upcoming limit per patient (default 2), checked at submit | Done | `BookingRequestRepository.php:59-77` | None | A past appointment |
| Strikes: `Missed` within 7 days after the end of an online origin appointment; removed when it leaves Missed (edge 40) | Done | `SyncStrikeForAppointmentAction.php:77-117` | Low: not synced while `BOOKING_ENABLED` is off (`Listeners/SyncBookingStrikeListener.php:21`). A hard delete removes strikes with no `booking_strike.removed` audit. Strikes are audited as System even when the therapist marked the no-show | Covered |
| At the strike limit: generic message, no direct confirm (edge 22) | Done | `CreateBookingRequestAction.php:262-264` | None | Covered |
| Reset strikes from the profile and the sheet | Done | `Actions/ResetStrikesAction.php:30-50` | Low: `booking_strike.reset` has a null entity, while 21.1 asks for one | Covered |
| Flood pause at 30 pending per link (edge 33) | Partial | `CreateBookingRequestAction.php:68,315-319` | Medium: 30 is a class constant, not in `config/booking.php` (15.2 says every number lives there), and the in-app text hardcodes "Thirty". The check runs **before** the direct confirm branch (`:315` vs `:328`), so a paused link also refuses verified returning patients. The spec says "new submissions", which leaves this open. The pause shows only at submit, not on landing | Direct confirm during a pause. The second notice after 6 hours |

## 16. Rate limits

| Limit (15.2) | Status | Evidence | Gap |
|---|---|---|---|
| Failed file match: 5 per phone per therapist and 10 per IP per hour | Done | `BookingRateLimits.php:101-116` | None |
| Created: 10 per IP per day and 5 per phone per day, taken atomically and given back | Done | `BookingRateLimits.php:178-250`, `CreateBookingRequestAction.php:171-211,277-284` | Low: `refund()` reads, then decrements (`BookingRateLimits.php:245-249`), so it is not atomic. The effect is bounded |
| Attempts: 30 per IP per hour | Done | `CreateBookingRequestAction.php:173` | None |
| Slot listing: 60 per IP per minute | Partial, Medium | Only `/time` and `/times` call `attemptSlots` (`BookingPublicController.php:272`) | The landing and location pages run the engine over the whole horizon for every offered location (`BookingPublicPageService.php:42-64`) with no listing limit. Only the 120 per minute route throttle bounds them. The 26 October review measured 61 queries for one landing page (P2, still open). This is the costliest page on the link |
| Route throttle: 120 per IP per minute | Done | `BookingServiceProvider.php:105-106` | Low: keyed on the raw IP. 15.1 item 3 says keys use a hashed IP |
| OTP limits | Done | Section 7 | None |
| Client IP | Ops check | `bootstrap/app.php:25-31` trusts `X-Forwarded-For` from any proxy | Every per-IP limit depends on it. If the origin can be reached without going through Cloudflare, the header is client controlled and every IP limit can be bypassed. Confirm the origin is locked to Cloudflare |

## 17. Mobile and iPad layout

| Item | Status | Evidence | Gap |
|---|---|---|---|
| Phone, 360 to 430 px | Done | Days about 47 by 44 px, chips 3 per row at 48 px tall, inputs 48 px at a 16 px font, Turnstile fits (`resources/css/booking-public.css:785-801,881,950-954,585-597`) | Low: at 320 px, days are 41 px wide, under the 44 px target (acknowledged at `:783-784`) |
| Safe areas, `100dvh`, sticky action bar, footer pinned | Done | `booking-public.css:129-136,454-485`, `layout.blade.php:5,98` | None |
| In-app browsers (Instagram, WhatsApp) | Mostly done | No fixed overlays, `overflow-x: clip`, clipboard and storage fallbacks, submit once (`resources/js/booking-public.js:157,239,518-540`) | Low: `.ics` in a WebView is not handled beyond `Content-Disposition: inline` |
| **Tablet (iPad 768, 820 and 1024 px)** | **Partial, Medium** | The only breakpoints are 360, 414, 600, 640 and 768 (chips only). There are no `md:` or `lg:` classes in the booking views. The page column is capped at **640 px** (`resources/views/booking/layout.blade.php:28,48,98`) | Spec 7.3.4 says one content card "up to about 960px". On an iPad the page is a narrow 640 px column with a sparse calendar (days capped at 48 px in about 77 px cells). Nothing changes between 768 and 1024. `MobileBookingPagesTest:197-203` asserts the 640 cap, so the test codifies the mismatch. The spec or the code must change |
| Landscape phones (about 667 to 932 by 375 to 430) | Partial, Low | The breakpoint is width only (`min-width: 40rem`, `booking-public.css:473`) | Landscape phones get the tablet layout: no sticky bar, so on a 390 px tall screen the primary button can sit below the fold |
| Width tests | **Missing in the suite, Medium** | `MobileBookingPagesTest` checks markup and CSS strings only. `MobileScreensDumpTest:100` skips unless `BOOKING_SCREENS_DIR` is set | Spec 7.3.2 ("checked at 360px") is checked only by `/home/user/playwright-verify/booking-mobile.mjs`, which is outside the repo, not in Pest and not in CI. No layout check runs automatically at any width |
| Physio panel on iPad (Booking tab, pending sheet, accept dialog) | Not reviewed in depth | Panel CSS uses raw `@media` and `@container` (review part A) | A tablet pass of the sheet and the accept dialog belongs in the staging QA checklist |

## 18. Emails to the therapist

| Event | Email | In-app | Spec | Status |
|---|---|---|---|---|
| New pending request | `BookingRequestMail` | Yes | Email and in-app | Done |
| Returning patient confirmed directly | `BookingConfirmedMail` | Yes | Email and in-app | Done |
| Patient cancelled an appointment | `BookingCancelledByPatientMail` | Yes | Email and in-app | Done |
| Patient cancelled a request | No | Yes | In-app only | Done |
| Link paused at 30 pending | No | Yes, at most every 6 hours | "Therapist notified" | Done |
| Request expired unanswered, voided, conflict appeared, `booking_confirmed` failed, strike added | No | No | Nothing asked | Not built. See section 13 for the product question |

| Item | Status | Evidence | Gap | Untested edge cases |
|---|---|---|---|---|
| Queued, 3 tries with backoff, then `failed_jobs`, never breaks the booking (edge 30) | Done | `Mail/BookingConfirmedMail.php:20-30`, `Listeners/BookingNotificationSubscriber.php:39-46` | None | Only the properties are asserted. No real queue failure is run |
| After commit | Done | `config/queue.php` `after_commit = true`, `DB::afterCommit` in the Actions | None | Covered |
| `notify_email` off: no email, in-app still sent (edge 46) | Done | `BookingTherapistNotifier.php:95-108` | None | Covered |
| No phone in the body | Done | `resources/views/mail/booking-therapist.blade.php:6-14` | None | Covered |
| Language (decision 17: the app locale) | Partial, Medium | `BookingTherapistNotifier.php:92` | The date and time use `format('D, M j')` and `g:i A` (`:159-160`), so an Arabic email shows English dates. The test feeds English labels into the Arabic mail | Arabic date output |
| Button target: the sheet for requests, the calendar day for confirmed (12.1.1.3) | Partial, Low | `BookingTherapistNotifier.php:130` | It always opens the bare Appointments page | None |
| After a reschedule | Partial | Section 11 | Shows the old date and time | Untested |

## 19. Spec items not built, and spec text to update

### Not built

1. Edge 35 restore dialog: M1.
2. 7.4.4 "Verify by code instead" and the masked candidate list (OTP on only, optional "may").
3. `SendBookingOtpAction` (7.4.5, 17). The behaviour exists under other names.
4. Link pause threshold in `config/booking.php` (15.2).
5. Content card up to about 960 px (7.3.4). The code uses 640 px.
6. `isAmbiguousLocal` (6.3.3). The behaviour is right, by another route.
7. 8.2 says the portal uses `PatientPortalRepository::listVisiblePatientsForViewer()`. `Services/BookingPortalService.php:37-75` uses its own query.
8. Actor type on `booking_request.confirmation_whatsapp_sent`, and an entity on `booking_strike.reset` (21.1).

### Spec text out of date or self-contradicting

1. Edges 27 and 28 say "No booking message", but v1.7 sends `booking_confirmed` on accept.
2. Edge 3 says the warning comes when a save "fills or exceeds" capacity; 10.13 says "exceed". The code warns only on exceed.
3. 5.4.1 says hours on "any" offered location; the code needs every one.
4. 13.2 says the token is "random"; decision 19 and the code use an HMAC of the uuid.
5. 17 still lists `ChangeBookingSlugAction`, which no longer exists.
6. The T15 row in 24 still says "3 submits per IP per day".
7. 13.4 has no state for an appointment the therapist cancelled, which the code shows.
8. 16.5 does not list `booking_requests.locale`, which exists (`2026_10_04_000002`).

## 20. Before the first production deploy

These are settings and operations, not code. Each one breaks or silently disables something if it is missing.

1. `BOOKING_PHONE_HASH_KEY`, `BOOKING_MANAGE_TOKEN_KEY` and `BOOKING_IP_HASH_KEY` set. Each throws when missing, and without `BOOKING_IP_HASH_KEY` every booking page fails (spec v1.6.3 item 5).
2. A queue worker and the scheduler running in production. Expiry, void, purge, therapist emails, `booking_confirmed` and reminders are all queued jobs.
3. Booking migrations run by hand over SSH, plus `whatsapp_messages` and `appointment_link_codes` from `0804660c`. Then the Vite build (`booking-public.css`).
4. Turnstile site and secret keys for the production domain.
5. Mail configured for the therapist emails.
6. `WHATSAPP_PROVIDER=meta` before new patients get `booking_confirmed`. With `twilio` (the `.env.example` default) the job is skipped. The Meta keys must be filled in and the webhook verified, per `whatsapp-meta-cloud-api-migration.md` section 8.
7. The origin reachable only through Cloudflare (section 16, client IP).
8. `BOOKING_ENABLED=true` last. Run `online-booking-staging-qa-checklist.md` first. This audit did not check whether it has been signed off.
9. CI: add a step for `tests/Concurrency` with `PEST_DB_DATABASE=therapist_testing_booking` (section 1).

## 21. 26 October flow review: what is still open

Of its 47 findings: 25 are fixed, 5 are superseded by the spec, 2 are partly fixed and 15 are still open. Its one High item, X1 (the failing architecture test), is fixed: the test passes.

| ID | Sev | Still open | Where |
|---|---|---|---|
| B3 | Med | Edge 35 restore (M1 here) | `BookingPatientResolver.php:45-58,93-95` |
| S1 | Med | Partly fixed: the checks moved to submit, but the duplicate screen differs (M3 here) | `BookingPublicController.php:737-743,852-865` |
| C7 | Low | Partly fixed: landing and location use the same choice card | `resources/views/booking/location.blade.php:17` |
| P1 | Med | The English page downloads the 299 KB Arabic font for the language menu label | `booking-public.css:33-40`, `resources/views/partials/public-locale-switcher.blade.php:59` |
| P2 | Med | 61, 39 and 43 queries per page with no memoisation. Likely worse now, since the location page runs `slotsForDate` per location | `BookingPublicPageService.php:42-64` |
| P3 | Low | `/times` rebuilds the whole horizon | `BookingPublicController.php:231-245,281` |
| P4 | Low | A 61 KB details page, because every country is listed | `BookingPublicPageService.php:146-170` |
| P5 | Low | No gzip or brotli in `docker/nginx/*.conf`. Production may compress at a proxy; check | `docker/nginx/production.conf` |
| P6 | Low | `upper(file_no)` cannot use an index | `ReturningPatientMatcher.php:31` |
| A4 | Low | `--bk-primary` falls back to off-brand `#1a6b9e` | `public/css/filament/Physio/Pages/booking-settings.css:7` |
| C16 | Low | Uppercase, tracked language switch | `booking-public.css:234-236,362-363` |
| S3 | Low | Flag images load from flagcdn, a third party | `resources/views/booking/details.blade.php:53,59` |
| X3 to X7 | Low | Structure: Actions read `Auth::user()`, `CreateBookingRequestAction` is 584 lines with two entry points, flow state and phone parsing sit in the controller, Eloquent inside Livewire, hour rules written twice | See the review |

New small items from the same pass:

1. The location step ignores the stored choice. The controller passes `selected` (`BookingPublicController.php:192`), but `location.blade.php` never uses it, so Back marks no card.
2. Middle-dot meta lines are still on the pending sheet (`resources/views/filament/physio/livewire/booking-requests-sheet.blade.php:43,50`).
3. A scratch test that says "Deleted after use" was committed in `b32f5499` (`tests/Feature/Domains/Booking/Scratch/PanelDumpScratchTest.php`).
4. Two stale entries in `tests/Unit/Architecture/Support/cross-domain-category-e-allowlist.php` (`:18`, `:28`).
5. The header initials avatar is white on `--tl-blue`, about 4.3:1 (`resources/views/booking/layout.blade.php:55`, `aria-hidden`).
6. Switching language on a screen rendered straight from a POST (taken, notices) loses that screen.
7. UTM is captured on the landing page only. A deep link with UTM straight to a later step is not captured.

## 22. Test gaps worth closing

These matter for shipping. Section 19 of the spec asks for a test per edge case.

1. M1 to M4: each fix needs its test. The current edge 35 tests assert the wrong behaviour.
2. Accept after a session length change (M2).
3. The duplicate-pending done screen compared with a real one (M3).
4. Racing submits in one session reaching the replay branch.
5. Parallel accept against the expiry job, and accept against a patient cancel (edge 6 is tested only one after the other).
6. Cancel or reject on a request that is past expiry but not yet swept.
7. The manage page, calendar links and therapist notice after a reschedule, a location change and a patient change.
8. The manage page after a therapist cancel: no cancel button, no calendar links, and the POST answer.
9. `booking_confirmed`: skipped when admin WhatsApp is off, skipped when the appointment was cancelled first, and a webhook failure.
10. An Arabic therapist email with Arabic dates.
11. A struck phone with a wrong file number gives the neutral miss.
12. A direct confirm while the link is paused.
13. An accept that would pass the daily cap is refused and shows as a conflict (edge 31).
14. Layout checks at 360, 390, 768, 820 and 1024 px inside the repo (Pest browser tests or a CI Playwright step), in place of the off-repo script.
15. `tests/Concurrency` in CI (section 1).

---

## 23. Part A fix log (correctness and data integrity)

Built 2026-10-31 by three parallel lanes, approved by Najdi the same day. Not committed. Line references below are to the working tree after Part A.

### 23.1 Items

| Item | Closes | Status | What changed | Tests |
|---|---|---|---|---|
| A1 Edge 35, removed file | M1, section 9 | Done | The accept dialog offers Restore old file, Create new file or Reject, with no default. `PatientService::restoreForTherapist()` takes the file number lock, checks `assertCanAddPatient`, restores and audits `patient.restored`. The booking path calls `createForTherapist(..., restoreRemovedFile: false)`, so it never restores by accident; other callers are unchanged. `BookingAcceptResolution::CreateNew` and `RestoreFile` are wired in `BookingPatientResolver` | `AcceptBookingRequestTest`: restore only on pick, new file next to the removed one, plan limit on restore and create new, removed child file, returning request with a removed file, restore refused while a live file exists |
| A2 No preselected choice | Section 9 | Done | `acceptChoice` starts empty, Accept is disabled until a pick, the server refuses an empty choice. Relationship is a pick list from `StorePhysioPatientRules::GUARDIAN_RELATIONSHIPS` plus an optional note | `BookingRequestsSheetTest`, `AcceptBookingRequestTest` |
| A3 Booked length on every re-check | M2, sections 4 and 14 | Done | `SlotQueryData::$durationMin`. Accept, direct confirm, the sheet conflict flag and the submit re-check pass the request's `duration_min`. A re-check tests the exact start, not the current step grid | `BookingRecheckSnapshotTest` (length shorter and longer, step, horizon, buffer) |
| A4 Phone owner worked out live | M4, section 8 | Done | `BookingPatientResolver::options()` on render and again under the lock at accept. CHOICE_REQUIRED opens the dialog. Guardian only: book the child file or create a dependent. Staff or admin phone: create new only, no phone on the patient | `AcceptBookingRequestTest`, `BookingRequestsSheetTest` |
| A5 Expiry on every decision path | Section 13 | Done | New `BookingRequestExpiry`. Reject, patient cancel and accept close a request past `expires_at` as expired, with the same audit as the sweep. Expiry and void set `decided_at` | `RejectBookingRequestTest`, `ManageLinkTest`, `BookingJobsTest`, 3 new concurrency races against the sweep |
| A6 Appointment as source of truth | Sections 11, 12, 18 | Done | `ManageLinkView` carries the appointment's date, time, length, location and zone. Manage page, done page, portal list, ICS and Google links, therapist emails and in-app notices read from it. ICS `SEQUENCE` grows on every change. Arabic notices use `LevantineArabicDate` | `AppointmentSourceOfTruthTest`, `BookingNotificationsTest` |
| A7 Patient changed on an online appointment | Section 12 | Done | New Appointments event `AppointmentPatientChanged`, Booking listener and `SyncBookingHolderAction`. New nullable `holder_phone_hash` and `holder_changed_at`. Upcoming counts and strikes follow the holder. The requester's link becomes view only. Audit `booking_request.holder_changed`, no phone in the payload | `AppointmentSourceOfTruthTest` |
| A8 Who cancelled | Section 11 | Done | Manage page states `CLINIC_CANCELLED` and patient cancelled, from `appointment_status_events.source`. `revertToScheduled` restores the confirmed state. A late patient cancel gets the right notice and never "The clinic has been told" when nothing was sent | `ManageLinkTest` |
| A9 Manage link lifetime | Sections 11, 13 | Done | `booking.manage_link_days` (env `BOOKING_MANAGE_LINK_DAYS`, 7). Counted from the decision, the appointment end, or the later of cancel and end. Never `updated_at` | `ManageLinkTest` (time travel at each edge) |
| A10 Appointment type | Section 9 | Done | New patients get `AppointmentType::Initial`, returning and portal get `FollowUp` | `BookingRecheckSnapshotTest` |
| A11 Replay keeps the manage link | Section 14 | Done | The token is derived again from the request uuid and returned only if it still matches the stored hash | `PublicBookingFlowTest` (a double submit that reaches the replay), concurrency race in one session |
| A12 Flood pause | Section 15 | Done | `booking.link_pause_at` and `link_pause_notice_hours` in config. New patients only; returning and portal direct confirms still book. The landing page disables the new patient card. In-app copy in lang with the number | `BookingLinkPauseTest` |
| A13 Daily cap on accept | Section 14, edge 31 | Done | Refused and shown as a conflict, on the request's length | `BookingRecheckSnapshotTest` |
| A14 Drag and resize warning | Section 12 | Done | `Appointments::persistCalendarReschedule()` runs `BookingCapacityProbeService` and asks "Save anyway". Never a hard block | `AppointmentsCalendarCapacityTest` |
| A15 Timed blocks over several dates | Section 5 | Done | One continuous stretch from start date and time to end date and time. Validator, engine, impact preview and tab updated | `BookingTimedBlockTest` |
| A16 Reject all under the lock | Section 5 | Done | `CreateBlockAndRejectRequestsAction` takes the lock and recounts the pending requests | `BookingRequestsSheetTest` |
| A17 "This time was just taken" | Sections 5, 14 | Done | `AvailabilityService::nearestSlots()`: nearest times that day, then the next days, up to `booking.taken_alternatives`. Length and zone shown, Levantine Arabic dates | `BookingTakenAndNextAvailableTest` |
| A18 Next available per type | Section 5 | Done | `AvailabilityService::firstSlotByType()`, one load per location for all types. Each landing card shows its own time | `BookingTakenAndNextAvailableTest`, `AvailabilityContractTest` |

Cleanup in the same part: Eloquent left `BookingRequestsSheet` and `PatientBookingStrikes`. `CreateBlockAndRejectRequestsData`, `LINK_PAUSE_AT`, `FINAL_VALID_DAYS`, the strike `WINDOW_DAYS` constant and `nextSlots()` / `nextAvailableDate()` are gone.

### 23.2 Decisions (approved 2026-10-31)

1. **Patients unique index.** One live file per person per therapist, not one file ever, so Create new file can sit next to a removed one. Restoring is refused while the same person has a live file with that therapist (guard in `PatientService::restoreForTherapist()`, test added). Rolling the migration back fails on purpose while such a pair exists.
2. **Relationship vocabulary.** The existing list (mother, father, legal guardian, grandparent, sibling, other) plus an optional note stored as `other (note)`. Spouse goes in as other with a note.
3. **Removed owner file.** Exactly Restore old file, Create new file or Reject. Create as dependent is not offered there.
4. **Re-check rules.** A re-check ignores the minimum notice and a horizon that shrank after the request. It applies the current buffer, hours, blocks, capacity and daily cap.
5. **Reassigned link.** View only, with no date, time or patient shown (spec 13.7).
6. **Cancelled appointment link.** Lives 7 days after the later of the cancel and the appointment end.
7. **ICS `SEQUENCE`.** Seconds between the appointment's `created_at` and `updated_at`. No schema change.

Added to later parts by the same approval:

1. Part B: the accept audit row records the therapist's choice (restore, create new, link existing, create dependent, book for child).
2. Part C: the remaining hard coded English in the pending sheet, the settings tab and the portal page moves into `lang/en` and `lang/ar`. The portal "Your bookings" list shows the appointments of every patient the viewer can access (own and guardian linked), not matched by phone, so a reassigned holder sees theirs.

Added to Part C from Najdi's browser testing (2026-10-31):

1. **Turnstile timing.** On the review page the submit button can be pressed before the token arrives, so the first press shows "We are still checking that you are a person" and only the second works. The button stays disabled with a "Checking…" label until the token arrives. An early press is remembered and submits by itself when the callback fires, with no error. The error shows only on a real failure or a timeout, with a Try again action. Same on every page that uses Turnstile. Tested.
2. **Online bookings on the Physio calendar.** Online booked appointments get a globe icon on the chip, a distinct left border colour, a legend entry and an "Online booked" option in the calendar filter. Pending requests show as dashed, faded placeholders on their slot in the month, week and day views. A pending request on 18 November at 12:30 did not show on the calendar at all: find the cause and fix it.
3. **Done page contact button.** "Call the clinic: +961 70 111 111" wraps the number onto two lines. The number never breaks: restructure the button, or stack the contact buttons on narrow widths.
4. **Review page check mark.** A stray check mark shows in the top right corner of the consent box, apart from the checkbox. Remove it.

### 23.3 Migrations to run by hand

Each changes the schema only, rewrites no row, and has a `down()`.

1. `2026_10_31_100001_scope_patients_user_therapist_unique_to_live_rows` (non booking table).
2. `2026_10_31_200001_allow_timed_booking_blocks_across_dates`.
3. `2026_10_31_300001_add_holder_to_booking_requests_table`.

Tunables added in Part A (`manage_link_days`, `strike_window_days`, `link_pause_at`, `link_pause_notice_hours`, `taken_alternatives`, `accept_files_listed`, `sheet_owner_names_shown`, `relationship_note_max_length`) were env keys at first; after the owner's correction they are plain defaults in `config/booking.php` with no env key (change report section 7).

### 23.4 Combined test run after Part A

All three lanes' code together, on one database (`therapist_testing_iso`, `--parallel --processes=4`), 2026-10-31:

| Path | Result |
|---|---|
| `tests/Feature/Domains/Booking` | 1110 passed, 3 skipped |
| `tests/Feature/Domains/Appointments` | 102 passed |
| `tests/Feature/Domains/Patients` | 95 passed |
| `tests/Feature/Domains/Automation` | 25 passed |
| `tests/Feature/Filament/Physio` | 523 passed |
| `tests/Feature/Filament/Patient` | 79 passed |
| `tests/Feature/Security` | 81 passed |
| `tests/Feature/Architecture` | 2 passed |
| `tests/Unit` | 2211 passed, 4 skipped |
| `tests/Concurrency/BookingConcurrencyTest.php` (`PEST_DB_DATABASE=therapist_testing_booking`, no `--parallel`) | 23 passed (18 existing, 5 new) |
| Restore guard test added after approval (`AcceptBookingRequestTest`, "refuses to restore a removed file while the same person has a live file") | 1 passed |

Total: 4,251 passed, 7 skipped, 0 failed. Pint is clean on every file Part A changed.

### 23.5 Not part of Part A

These files changed in the same working tree from another source and are left untouched: `database/migrations/2026_10_31_400001_extend_free_trial_to_fourteen_days.php`, `app/Domains/Subscriptions/Support/SubscriptionPlanFeatureCatalog.php`, `database/seeders/SubscriptionPlanSeeder.php`, `tests/Unit/Core/Seeds/RunCatalogSeederActionTest.php`, `docker/nginx/default.conf`.
