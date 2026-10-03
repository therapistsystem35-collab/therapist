# Online Appointment Booking: Feature Spec

Version 1.1, October 2026 (updated after T0 recon, see section 25)
Location in repo: `docs/najdi/specs/online-booking-spec.md`
Recon: `docs/najdi/audits/online-booking-recon.md`

This file is the single source of truth for the Online Appointment Booking feature. Every task in section 24 is built against it. If code and this file disagree, stop and update the file first.

---

## 1. Goal

A patient opens a therapist's public booking link (shared on WhatsApp, Instagram, anywhere), picks a time, verifies their phone, and sends a booking request. The therapist accepts or rejects it from the Appointments page. Accepted requests become normal appointments that flow into the existing calendar and reminder system.

The feature must:

1. Save the therapist time (no back and forth messages to find a slot).
2. Block fake bookings and reduce no-shows.
3. Never corrupt or rewrite existing appointment or patient data.
4. Never book more patients into the same time than the therapist allows (slot capacity).

### Out of scope for v1

1. Deposits or online payment.
2. AI booking assistant.
3. Therapist suggesting an alternative time on reject.
4. Clinic level links with several therapists on one page.
5. Patient self reschedule (patient cancels and books again instead).
6. Overlap checks for manual appointments beyond the capacity warning in section 10.

---

## 2. Non negotiable rules

1. **Booking requests never live on `appointment_schedules`.** They live in `booking_requests`. An appointment row is created only on accept, through `AppointmentService::create()`.
2. **No new appointment status is added.** No "Unconfirmed", no "Pending", no `no_show`. No-shows use the existing `AppointmentStatus::Missed`. The auto-complete rule stays untouched.
3. **Capacity is never exceeded by online booking.** Capacity checks run inside a DB transaction holding a per therapist advisory lock, so parallel submits and accepts can never push a slot over capacity. Application level checks alone are not enough. Nothing else in the codebase protects a slot today, so this lock is a correctness requirement, not an optimisation.
4. **Practice time zone rule stays as is.** Times are stored as practice local date + time. A practice zone change never rewrites a request or appointment.
5. **Nothing is held or created before the phone is verified by OTP** (public flow).
6. **Real patient data is never modified by booking logic.** Booking may only (a) create a new patient, (b) create a new `patients` row linking an existing user to this therapist, or (c) create a dependent with a guardian link. Intake is copied only into a `patients` row this accept just created, never into a returning, linked existing, or restored row.
7. **Every state change is audited** with `actor_type` (`patient`, `therapist`, `system`) and timestamp.
8. Strict DDD: Actions, Services, Repositories, interfaces, ServiceProvider bindings. New code lives in `app/Domains/Booking/` with `Models/`, `Policies/`, `DTO/`, `Enums/`, `Actions/`, `Services/`, `Repositories/`, `Interface/`. Every cross domain import is added to the category E allowlist explicitly in the same diff.
9. **One canonical phone form inside the booking domain:** `PhoneE164Normalizer::comparable()`. See section 15.4.

---

## 3. Glossary

| Term | Meaning |
|---|---|
| Booking link | Public URL `theralink.cloud/book/{slug}` for one therapist |
| Booking request | A patient's request for a slot, stored in `booking_requests` |
| Hold | A verified pending request that takes one place of its slot's capacity |
| Slot capacity | How many patients the therapist accepts at the same time at one location (default 1) |
| Location | One of the therapist's non deleted `therapist_locations`. Every request belongs to exactly one location chosen by the patient |
| Offered location | A location with `booking_location_settings.offered = true` and `deleted_at IS NULL` |
| Working hours | Weekly recurring ranges per location when online booking is allowed |
| Block | A date, date range or partial day when no online booking is allowed |
| Comparable phone | Output of `PhoneE164Normalizer::comparable()`. Same key as `users.phone_normalized` |
| Phone hash | HMAC SHA256 of the comparable phone with `BOOKING_PHONE_HASH_KEY`. Used on booking tables only |
| Phone owner | The existing `users` row whose `phone_normalized` equals the request's comparable phone, if any. At most one exists (`users_phone_unique`) |
| Reminder send time | The instant the existing reminder logic would send the reminder for a given appointment |
| Inside reminder window | Reminder send time is at or before "now" when the request is accepted |
| Strike | One recorded missed online origin appointment for a phone hash with a therapist |
| Manage link | Private URL sent to the patient to view or cancel their request or appointment |

---

## 4. Actors and entry points

| Actor | Entry point |
|---|---|
| Anonymous patient | Public booking link (plain Blade + Tailwind, outside the `{locale}` prefix) |
| Logged in patient | Patient panel, new "Book appointment" page |
| Therapist | Physio panel: new "Booking" tab on Settings (`?section=booking`), Appointments page pending sheet |
| System | Queue jobs and scheduler (expiry, void sweep, notifications, cleanup) |

The whole feature sits behind `config('booking.enabled')` (env `BOOKING_ENABLED`, default false). When false: `/book` and `/booking` routes return 404, the Booking tab and pending sheet are hidden, jobs exit early.

---

## 5. Therapist setup: Booking tab (Physio Settings)

Lives as a fourth tab on `app/Filament/Physio/Pages/Settings.php`, mapped from `?section=booking`. Storage is the `booking_*` tables, not `therapist_profiles` columns. `BookingSettingsRepository` owns defaults and creates the row lazily.

### 5.1 Settings

| Setting | Default | Rules |
|---|---|---|
| Online booking enabled | Off | When off, the public page shows "not accepting online bookings" with the clinic phone |
| Booking link slug | Generated from therapist name | Unique across live and historical slugs, lowercase, 3 to 50 chars, letters, digits, hyphen |
| Locations offered | All non deleted locations | At least one required to enable. Each offered location needs its own working hours |
| Patients per time slot (capacity) | 1 | 1 to 10, set per location. Applies to online and manual appointments together |
| Weekly working hours | Empty | Per location, per weekday, multiple ranges allowed, ranges cannot overlap |
| New patient session length | 60 min | 15 to 180, step 5 |
| Returning patient session length | 45 min | 15 to 180, step 5 |
| Buffer after session | 0 min | 0 to 60 |
| Slot step | Equal to session length | 15, 30, or session length |
| Minimum notice | 3 hours | 0 to 72 hours |
| Booking horizon | 30 days | 1 to 90 days |
| Daily online cap | None | Optional, 1 to 30 per day |
| Approval mode | Manual for all | Manual for all, auto accept returning, auto accept all |
| Request response window | 24 hours | 2 to 72 hours, request expires after this |
| Patient cancel cutoff | 12 hours | 0 to 72 hours before start |
| No-show strike limit | 2 | 1 to 5 |
| Max upcoming online appointments per phone | 2 | 1 to 5 |
| Collect intake step | On | Shows optional medical intake step |

Warning on the tab when the therapist's `users.phone` is blank: "Add your WhatsApp number in Profile to get new request alerts on WhatsApp."

### 5.2 Blocks

1. Full day block (single date).
2. Date range block (vacation).
3. Partial day block (date + time range).
4. Optional label shown only to the therapist.
5. A block can apply to one location or all locations.
6. A block in the past cannot be created. Past blocks are kept for history but ignored.

### 5.3 Link management

1. **Change slug:** the old slug keeps redirecting (301) to the new one.
2. **Reset link:** generates a new slug and the old one stops working ("link no longer active"). Used when a link is abused.
3. Copy link button and a WhatsApp share button.

### 5.4 Edge cases in setup

1. Enabling online booking with no working hours on any offered location: blocked with a validation message.
2. Creating a block over days that have pending requests: confirmation modal listing them, with "Reject all with message" or "Keep them".
3. Creating a block over days with accepted appointments: warning only. Appointments are never cancelled automatically.
4. Changing working hours, durations or capacity: existing requests and appointments are never moved. Conflicts are flagged in the pending sheet.
5. Soft deleting a location, or setting it to not offered, while it has pending requests: those requests are flagged as conflict. Accept is blocked, reject is allowed.
6. Every location id coming from the client is checked to belong to this therapist through the `therapistProfile` hop, same as `AppointmentService::assertLocationBelongsToTherapist()`. `therapist_locations` keys on `therapist_profile_id`, booking tables key on `users.id`, so no composite FK can enforce this.

---

## 6. Availability engine

`AvailabilityService` computes slots for (therapist, location, date, patient type). The same service is used by the public page, the patient panel, the submit re-check and the accept re-check, so the rules are written once.

### 6.1 A slot is offered only if all of these are true

1. `config('booking.enabled')`, the therapist has booking enabled, and `! TherapistSubscriptionGuard::isLockedOut($therapist)` (the 3 day grace still counts as active, same as reminders).
2. The location is offered and not soft deleted.
3. The date is within the booking horizon and not in the past.
4. Slot start is at least minimum notice after now (practice time zone).
5. `[start, start + duration + buffer]` fits fully inside one working range for that weekday and location.
6. It does not overlap any block for that location or for all locations.
7. It does not overlap any `scheduled` or `completed` appointment, or active hold, of the therapist at a **different** location, including buffers. Private (home) appointments count as a different location. The therapist cannot be in two places at once.
8. **Capacity check at the chosen location:** at every moment inside `[start, start + duration + buffer]`, the number of overlapping `scheduled` or `completed` appointments (manual and online) plus active holds at that location is below the location's capacity. Counted at every moment, not per slot start.
9. The daily online cap is not reached (accepted online origin appointments + active holds for that date).

`cancelled` and `missed` appointments never occupy capacity. Existing data may already contain overlaps (there has never been an overlap check). The engine treats an over capacity moment as simply full and never assumes the invariant held before.

### 6.2 Duration

1. New patient: new patient session length.
2. Returning patient: returning session length.
3. The duration is snapshotted on the request. Later setting changes do not change it.

### 6.3 Time handling

1. All computation uses the practice time zone wall clock via `IAppointmentClock`.
2. Displayed times include the zone label, for example "12:00 PM (Beirut time)".
3. DST: reuse `AppointmentClock::isNonexistentLocal()` and `isAmbiguousLocal()`. Non existent times are skipped, a repeated time is offered once. No DST logic is reimplemented in the booking domain.
4. The practice time zone is snapshotted on the request as a display label only, same as `appointment_schedules.timezone`.

### 6.4 Calendar display

1. Days with zero slots are disabled.
2. Slots grouped as Morning, Afternoon, Evening.
3. Session duration shown next to the time list.

---

## 7. Public patient flow (booking link)

### 7.1 Step order

| Step | Screen | Notes |
|---|---|---|
| 1 | Landing | Therapist name and photo. Location card with "Get directions" when there is one location, or "Available at N locations" when there are more. Choice: New patient or Returning patient |
| 2 | Location | Shown when more than one location is offered, skipped and auto selected when there is only one |
| 3 | Date and time | Slots computed for the chosen patient type and location |
| 4 | Phone and OTP | Phone input with country code, Turnstile check, OTP sent via WhatsApp |
| 5 | Identity | New: full name, date of birth, gender, email optional, how did you hear (optional). Returning: pick from masked matches or "Someone new" |
| 6 | Intake (optional) | Main complaint, pain area (body map), pain level, progression (returning only), medical history, allergies, current medications. "Skip for now" always visible |
| 7 | Review | Date, time, duration, therapist, location, patient name, cancellation policy line, consent checkbox |
| 8 | Submit | Hold and request are created atomically |
| 9 | Request sent | Status "waiting for approval", WhatsApp confirmation with manage link |

### 7.2 Step rules and validation

**Step 2: location**

1. Each location is a card with name, address, "Get directions" link and the next available day at that location.
2. A location with no slots in the booking horizon is shown disabled with "No online times available".
3. Selection is required before the calendar loads.
4. Changing the location clears the selected date and time and reloads slots.
5. The selected location is validated server side on every later step (section 5.4.6).
6. The location name and address appear on the review screen, the request sent screen, the manage link page and every WhatsApp message about this booking.

**Step 1 to 3**

1. The selected slot is not held yet. If it is gone by step 8, the patient sees "This time was just taken" and the next 3 available slots for that day.
2. Back navigation keeps entered data in the session.
3. UTM parameters in the link are captured on first visit and stored on the request.

**Step 4: phone and OTP**

1. Phone is parsed and validated with libphonenumber at the booking boundary only. Invalid numbers are rejected. The existing `PhoneE164Normalizer` is not changed.
2. Allowed country codes come from `config('booking.allowed_country_codes')` (default: LB plus a configurable list) to prevent OTP pumping.
3. After validation the number is converted once: E.164 for sending, comparable form for every lookup, phone hash for booking table keys.
4. Turnstile (existing `VerifyTurnstileTokenAction`) must pass before an OTP is sent.
5. OTP: 6 digits, valid 5 minutes, stored hashed, max 5 wrong attempts then the code is invalidated.
6. Resend cooldown 60 seconds. Max 3 OTP sends per phone per hour, max 10 per IP per hour.
7. Successful verification issues a short lived verified session (30 minutes) bound to that phone hash and that therapist.
8. A blocked phone (strike limit or therapist blocklist) gets the same generic message: "Online booking is not available for this number. Please contact the clinic directly." with the clinic phone. No reason is revealed.

**Step 5: identity**

1. The page never reveals whether a phone exists before OTP is verified.
2. Returning: candidates are the phone owner's `patients` row for this therapist (at most one, because phones are unique per user) plus patients of this therapist reachable from the phone owner through active guardian links. Shown as masked names (for example "Ah***d N."). Patient picks one or "Someone new". Never shows patients of other therapists.
3. Returning, no candidates: "We couldn't find a previous visit for this number. Continue as a new patient?" Duration switches to new patient length and the slot is re-validated. If it no longer fits, back to step 3.
4. New, or "Someone new", on a phone that already has a phone owner: allowed. The request stores the phone owner hint. The therapist resolves it at accept (section 11.1 step 4). No auto merge, and never a second user with the same phone.
5. Name: 2 to 100 chars, letters, spaces, Arabic allowed. DOB: in the past, age 0 to 120. Patients under 18 are allowed (parent books) with the note "Booking for a child? Enter the child's details."
6. All free text is trimmed, newline sanitized where it reaches WhatsApp variables, and length capped.

**Step 6: intake**

1. Every field optional. Text fields capped at 1000 chars.
2. Stored encrypted on the request.

**Step 7 and 8: review and submit**

1. Consent checkbox: agrees to the clinic's cancellation policy and to share the entered details with the therapist.
2. Submit carries an idempotency key. A double click or refresh never creates two requests.
3. Submit runs the limits in section 15.3 and the slot re-check inside the locked transaction (section 11.1 steps 1 and 3).

### 7.3 Language and layout

1. Arabic and English, full RTL support. The booking routes sit outside the `{locale}` prefix, so the switch uses the `tl_locale` cookie and `PublicLocale`, with `dir` set from the locale like the other public pages.
2. Mobile first. Most traffic comes from Instagram and WhatsApp in-app browsers.
3. `noindex` on every booking page.

---

## 8. Patient panel flow (logged in patients)

1. A "Book appointment" page in the Patient panel.
2. Bookable patients come from `PatientPortalRepository::listVisiblePatientsForViewer()` (own rows plus guardian reachable rows), filtered to therapists with booking enabled. If more than one therapist, the patient picks the therapist first.
3. Skips OTP and identity. Uses the selected patient record and the viewer's phone.
4. Same availability engine, limits, strikes, holds and approval mode as the public flow.
5. The patient sees their pending, accepted, rejected and expired requests, with cancel where allowed.

---

## 9. Booking request lifecycle

### 9.1 Statuses

| Status | Holds slot | Meaning |
|---|---|---|
| `pending` | Yes | Verified and waiting for the therapist |
| `accepted` | No (appointment exists) | Appointment created, `appointment_schedule_id` set |
| `rejected` | No | Therapist rejected |
| `expired` | No | Response window passed or slot time passed |
| `cancelled_by_patient` | No | Patient cancelled before a decision |
| `void` | No | Closed by the system (subscription locked out) |

### 9.2 Allowed transitions

| From | To | Actor |
|---|---|---|
| `pending` | `accepted` | therapist or system (auto accept) |
| `pending` | `rejected` | therapist |
| `pending` | `expired` | system |
| `pending` | `cancelled_by_patient` | patient |
| `pending` | `void` | system |

All other transitions are rejected by the domain layer (`BookingRequestStatus::canTransitionTo()`). Final statuses never change again. Cancelling an accepted appointment is an appointment action, not a request transition.

### 9.3 Expiry

A pending request expires at the earliest of:

1. `created_at + response window`.
2. Slot start time.

---

## 10. Therapist review: pending sheet (Appointments page)

1. A "Booking requests" button in the Appointments page toolbar with a count badge. It opens a side sheet, built as its own Livewire component so the calendar island does not re-render.
2. Sorted by slot start, soonest first. Shows time left before expiry.
3. Each row shows patient name, age, new or returning badge, requested date, time, duration and location, phone, strike count, intake summary (expandable), how they heard about you, and the phone owner hint.
4. Conflict flag when the slot now fails the availability check (manual appointment, block, capacity change, location not offered or deleted). Conflicts are computed live with the availability engine, not stored. Accept is disabled on conflicted rows.
5. Actions: Accept, Reject (with reason), View intake.
6. Reject reasons: "Time no longer available", "Not taking new patients right now", "Please contact the clinic", "Other" (free text, max 200 chars, sanitized). The reason is sent to the patient.
7. Bulk reject for selected rows with one reason.
8. Pending requests show on the calendar as faded, non draggable placeholders (extra events from `getCalendarEvents()`, a `--pending` colour block and a legend entry). They are not appointments.
9. In-app notification for every new request.
10. Capacity warning in the manual booking modal: `saveAppointmentFromClient()` and `submitEditAppointmentFromClient()` probe capacity and pending holds. If saving would exceed capacity, the therapist gets a confirm step ("Save anyway"). Never a hard block. If saved, pending requests that no longer fit show as conflicts.

---

## 11. Accept flow

### 11.1 Accept transaction (same logic for manual and auto accept)

Inside one DB transaction:

1. Take the per therapist advisory lock: `SELECT pg_advisory_xact_lock(hashtext('booking_therapist:' || :therapistId))`. Key derived in SQL, never PHP, same convention as `PatientFileNoRepository`. No-op guard for non pgsql drivers. Submit uses the same lock.
2. Reload the request with `lockForUpdate`. If it's not `pending`, abort with "This request was already handled".
3. Re-check the slot with the availability engine at the request's location, ignoring this request's own hold. If it fails, abort with "This time is now full" and the row shows as conflict.
4. Resolve the patient:
    1. **Returning with chosen patient id:** verify the `patients` row belongs to this therapist and is not soft deleted. If soft deleted, abort and offer "Reject" or "Create new" (edge 35).
    2. **Phone has a phone owner** (new or "Someone new"): the accept modal requires a choice:
        1. "Link to existing": `PatientService::createForTherapist()` with `existingUserId` = phone owner. This creates or restores the `patients` row for this therapist. The user row is untouched.
        2. "Create as dependent": a new patient user with no own phone, linked to the phone owner as guardian through the existing guardian mechanism. Guardian relationship picked in the modal.
    3. **No phone owner:** `PatientService::createForTherapist()` creates the user and patient, with the request's phone, name, DOB, gender and email.
    4. `is_clinic_patient = true` for every booking created patient (online booking is clinic only).
    5. If `assertCanAddPatient()` rejects (plan patient limit), abort with "You've reached your plan's patient limit. Upgrade or reject this request." (edge 36).
5. Create the appointment through `AppointmentService::create()` with `therapistLocationId`, date, time, duration, `locationType = clinic`, and `source = online_booking`.
6. Copy intake only if step 4 created the `patients` row (`wasRecentlyCreated`, not restored). Mapping: medical history and allergies into `pmh` (allergies under a labeled "Allergies:" line), current medications into `referral_medication`, main complaint into `note`. Eloquent only, encrypted casts respected, never a query builder `update()`. Pain area, pain level and progression stay on the request only.
7. Mark the request `accepted`, set `appointment_schedule_id`, `patient_id`, `decided_by`, `decided_at`.
8. Write the audit event.

After commit: dispatch notifications per section 12. Nothing is sent inside the transaction. `create()` arms the reminder inside its own transaction, and the reminder job dispatch is `afterCommit()`.

### 11.2 Auto accept

1. Runs the same transaction right after submit, with actor `system`.
2. "Auto accept returning" applies only when the patient picked an existing `patients` row of this therapist and the phone hash has zero strikes.
3. Requests that need a choice at step 4.2 are never auto accepted.
4. If auto accept fails (conflict, plan limit), the request stays `pending` for manual review.

### 11.3 Reject

1. Lock the request, verify `pending`, set `rejected`, store the sanitized reason, audit.
2. After commit, send the rejection message.

---

## 12. Notifications

### 12.1 Messages

| Event | Recipient | Channel | Template |
|---|---|---|---|
| OTP requested | Patient | WhatsApp | `booking_otp` (Authentication category, `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` slot already exists) |
| Request created (pending) | Patient | WhatsApp | `booking_request_received` (includes manage link) |
| Request created (pending) | Therapist | WhatsApp + in-app | `therapist_booking_request` ("New booking request from {name} for {day} at {time}. Review it now.") |
| Auto accepted | Therapist | In-app only | none |
| Accepted | Patient | WhatsApp | per 12.2 |
| Rejected | Patient | WhatsApp | `booking_rejected` (with reason) |
| Expired | Patient | WhatsApp | `booking_rejected` with reason "The clinic couldn't confirm in time. Please book another time." |
| Voided | Patient | WhatsApp | `booking_rejected` with reason "The clinic isn't accepting online bookings right now." |
| Patient cancelled request | Therapist | In-app only | none |
| Patient cancelled appointment | Therapist | In-app + WhatsApp | `therapist_booking_cancelled` |

1. All templates go through `IMessageChannel`. Template SIDs are env driven in `config/services.php`, like the existing ones.
2. All variables go through `WhatsAppVariableSanitizer` (extracted from the private `sanitizeReminderVariables()` into `app/Domains/Automation/Support/`, reminders switched to it with identical output, plus a per variable length cap, default 200 chars).
3. In-app notifications go through the existing `NotificationService` (not Filament database notifications). System notices use the therapist's id as both `from_user_id` and `to_user_id`.
4. Therapist WhatsApp is `users.phone`. When blank, in-app only.
5. Booking message sends follow the reminder job pattern: retries, then final failure into `failed_jobs`. Never swallowed silently.

### 12.2 Accept message and the reminder window rule

When a request is accepted, compute the reminder send time for the new appointment with the existing reminder logic, through a new public read only method on `AppointmentReminderService` that follows the same branching as `arm()` and `armFixedTime()`.

| Case | What the patient receives |
|---|---|
| Reminder send time is in the future (outside the window) | `booking_accepted` now. The normal reminder fires later as usual |
| Reminder send time is now or already passed (inside the window) | Only the reminder template, sent immediately. No `booking_accepted` message |
| Reminders would not send at all (automation off, subscription locked out, global WhatsApp reminders off) | `booking_accepted` only |
| Rejected | Only `booking_rejected` |

Rules that make this safe:

1. Inside the window, the accept flow calls a new `AppointmentReminderService::sendNowAndMarkSent()` that reuses the job's claim mechanism: `setJobId`, `claimForSend`, send, `markSentIfCurrent`. Because `arm()`, `queueForFixedTimeBatch()`, `claimForSend()` and `markSentIfCurrent()` all skip rows with `reminder_sent_at` set, the +10 min fallback and the fixed time batch skip it automatically. One appointment, one reminder.
2. Template and variables come from the existing resolver and `buildReminderVariables()`, so the message is identical to a normal reminder.
3. Outside the window, the reminder is armed exactly like any manually created appointment.
4. Existing reschedule and restore window rules apply unchanged.
5. Tests cover both reminder modes, both cases, and the boundary (send time equal to now).

### 12.3 Staging and template approval

Production sending depends on Meta business verification and template approval. Until then:

1. `BOOKING_ENABLED=true` on staging only.
2. `MESSAGE_CHANNEL=log` binds a new `LogMessageChannel implements IMessageChannel`, which logs recipient (masked), template SID and sanitized variables instead of sending. Default stays `whatsapp`. The binding in `AutomationServiceProvider` reads this config.

---

## 13. Manage link (patient)

1. Sent in `booking_request_received`. Format: `theralink.cloud/booking/{token}`.
2. Token: 40+ random chars, stored hashed, scoped to one request, no login required.
3. Valid until the appointment end time, or 7 days after a final non accepted status.
4. Shows current status, date, time, location, directions and the clinic phone.
5. Actions:
    1. Pending: "Cancel request", which moves it to `cancelled_by_patient` and releases the hold.
    2. Accepted and before the cancel cutoff: "Cancel appointment". A patient variant of the cancel path on `AppointmentService` reuses `cancel()`'s steps (clear `close_job_id`, transition, status event with actor patient, reminder invalidation), writes the `appointment.cancelled_by_patient` audit, and notifies the therapist.
    3. Accepted and inside the cutoff: no cancel button. Shows "Please contact the clinic" with the phone.
6. Cancel requires a confirm step. It's idempotent.
7. The page never shows intake data or other patients. No tracking scripts, `Referrer-Policy: no-referrer`.
8. Reminder invalidation on cancel switches to `clearJobIdUnlessClaimed()`, so a cancel racing an in-flight send can't wipe the claim. This fix applies to the therapist cancel path too.

---

## 14. No-shows and strikes

1. No-shows use the existing `AppointmentStatus::Missed` and `AppointmentService::markNoShow()`. Their behavior for therapists is unchanged.
2. A strike is recorded when an online origin appointment moves to `missed` within 7 days after its end time. Moving it off `missed` removes the strike. Strike sync listens to an appointment status changed event (added in T11 if none exists), so the Appointments domain never imports Booking.
3. At the strike limit, the phone hash is blocked from online booking for this therapist only.
4. The therapist can view and reset strikes from the patient profile or the pending sheet.
5. Therapist blocklist: block any phone manually, with an optional note. Same generic message as section 7.2.
6. Strikes and blocks never affect manual booking by the therapist.

---

## 15. Security and anti abuse

### 15.1 Bots and spam

1. Cloudflare Turnstile (existing `VerifyTurnstileTokenAction` and components) before OTP send and before submit.
2. Honeypot field on forms, same pattern as `ProtectContactForm`.
3. Laravel rate limiters (Redis backed via `CACHE_STORE=redis`), defined like `PublicIntakeServiceProvider`, keyed by hashed IP, phone hash and therapist.

### 15.2 Rate limits

| Action | Limit |
|---|---|
| OTP send | 3 per phone per hour, 10 per IP per hour, 60 s cooldown |
| OTP verify | 5 attempts per code |
| Slot listing | 60 requests per IP per minute |
| Submit | 5 per IP per hour |
| Global per link | When pending requests on one link exceed 30, new submissions are paused, the therapist is notified, and the page shows "not accepting new requests right now" |

### 15.3 Booking limits (checked at submit, inside the transaction)

1. Max 1 pending request per phone hash per therapist.
2. Max N upcoming online origin appointments per phone per therapist (setting, default 2).
3. Phone hash not at the strike limit and not on the blocklist.
4. Booking enabled, subscription not locked out.

### 15.4 Privacy and phone handling

1. No phone enumeration: identical responses whether a phone exists or not before OTP.
2. Masked names only, and only after OTP.
3. Phones in `users` are plain and already indexed by `users.phone_normalized`. Patient matching uses `phone_normalized = comparable(phone)` joined to `patients.therapist_id`. No new index on existing tables.
4. Booking tables never store a plain phone. They store `phone_hash` (HMAC SHA256 of the comparable phone, key `BOOKING_PHONE_HASH_KEY`) for lookups and, on `booking_requests` only, `phone_e164` encrypted for sending.
5. Intake fields encrypted at rest.
6. Rejected, expired, cancelled and void requests: intake and identity fields are purged 30 days after the final status. The status row and phone hash stay for stats and strikes.
7. Manage tokens and OTPs stored hashed only.
8. Booking pages send `noindex`, no referrer leakage of tokens, and no tracking scripts on the manage link page.

### 15.5 Integrity

1. Every write goes through Actions and Eloquent (casts respected). No query builder `update()` on encrypted columns.
2. Authorization: therapists see and act only on their own requests (Filament policies in `Booking/Policies`). Patient panel users only on their own.
3. All public endpoints validate that the slug, location and patient belong to the same therapist.
4. `AppointmentRepository::update()` strips `source`, so no edit path can rewrite provenance.

---

## 16. Data model

Precondition: migration `2026_09_29_000001_drop_appointment_confirmation_columns` is applied in every environment before any booking migration runs, so `appointment_schedules` never carries both `status_source` and `source`.

All `therapist_id` columns below are FK `users.id` ON DELETE CASCADE. All `therapist_location_id` columns are FK `therapist_locations.id` ON DELETE CASCADE, with ownership validated in Actions (section 5.4.6) — **except `booking_requests.therapist_location_id`, which is nullable and ON DELETE SET NULL** (see 16.5).

### 16.1 `booking_settings` (one per therapist)

`id`, `therapist_id` (unique), `enabled`, `slug` (unique), `new_duration_min`, `returning_duration_min`, `buffer_min`, `slot_step_min` (nullable means equal to session length), `min_notice_hours`, `horizon_days`, `daily_cap` (nullable), `approval_mode` (`manual`, `auto_returning`, `auto_all`), `response_window_hours`, `cancel_cutoff_hours`, `strike_limit`, `max_upcoming_per_phone`, `intake_enabled`, timestamps.

### 16.2 `booking_slug_history`

`id`, `therapist_id`, `slug` (unique), `mode` (`redirect`, `dead`), `created_at`.

### 16.2b `booking_location_settings`

`id`, `therapist_id`, `therapist_location_id`, `offered` (bool), `capacity` (1 to 10, default 1), timestamps. Unique (`therapist_id`, `therapist_location_id`).

### 16.3 `booking_working_hours`

`id`, `therapist_id`, `therapist_location_id`, `weekday` (0 to 6, 0 = Sunday), `start_time`, `end_time`, timestamps. Check `start_time < end_time`. No overlap per therapist + location + weekday, validated in the Action.

### 16.4 `booking_blocks`

`id`, `therapist_id`, `therapist_location_id` (nullable means all locations), `start_date`, `end_date`, `start_time` (nullable), `end_time` (nullable), `label` (nullable), timestamps. Check `start_date <= end_date`, and both times null or both set.

### 16.5 `booking_requests`

`id`, `uuid` (unique), `therapist_id`, `therapist_location_id` (nullable, FK `therapist_locations.id` ON DELETE SET NULL), `patient_id` (nullable, FK `patients.id` ON DELETE SET NULL), `phone_owner_user_id` (nullable, FK `users.id` ON DELETE SET NULL, hint only), `source` (`public_link`, `patient_portal`), `patient_type` (`new`, `returning`), `date`, `start_time`, `duration_min`, `timezone_snapshot`, `status`, `phone_e164` (encrypted text), `phone_hash` (char 64), `full_name` (encrypted text, nullable after purge), `dob` (encrypted text, nullable after purge), `gender` (nullable), `email` (encrypted text, nullable), `heard_from` (nullable), `intake` (encrypted JSON, nullable), `utm` (JSON, nullable), `reject_reason` (nullable, 200), `manage_token_hash` (unique), `idempotency_key` (unique), `expires_at`, `decided_by` (nullable, FK `users.id` ON DELETE SET NULL), `decided_at` (nullable), `appointment_schedule_id` (nullable, unique, FK ON DELETE SET NULL), `purged_at` (nullable), `ip_hash`, timestamps.

Indexes: (`therapist_id`, `status`, `date`), (`phone_hash`, `therapist_id`, `status`), (`expires_at`, `status`).

`therapist_location_id` is SET NULL rather than CASCADE because a hard location delete must never erase request history — strikes, stats and the audit trail all read these rows. The column is nullable only so the FK can release; **a location is required at creation**, enforced in `CreateBookingRequestAction`, not by the column. Null therefore means "the location was hard deleted", never "never set". Deactivating a location is a soft delete (decision 9), which leaves the column intact. The `booking_settings` children — `booking_location_settings`, `booking_working_hours`, `booking_blocks` — stay CASCADE: they are configuration, not history.

### 16.6 `booking_strikes`

`id`, `therapist_id`, `phone_hash`, `appointment_schedule_id` (unique, FK ON DELETE CASCADE), `created_at`. Index (`therapist_id`, `phone_hash`).

### 16.7 `booking_blocklist`

`id`, `therapist_id`, `phone_hash`, `note` (nullable), `created_by` (FK `users.id` ON DELETE SET NULL), `created_at`. Unique (`therapist_id`, `phone_hash`).

### 16.8 `booking_otps`

`id`, `therapist_id`, `phone_hash`, `code_hash`, `attempts` (default 0), `expires_at`, `verified_at` (nullable), `invalidated_at` (nullable), `created_at`. Index (`phone_hash`, `therapist_id`, `expires_at`). Rows older than 24 hours are deleted by the daily purge job. Cooldowns and send quotas live in Redis rate limiters, not here.

### 16.9 Changes to existing tables

1. `appointment_schedules.source varchar(20) NOT NULL DEFAULT 'manual'` (`manual`, `online_booking`). Existing rows take the default, nothing else is rewritten.
2. `audit_logs.actor_type varchar(20) NULL` (`patient`, `therapist`, `system`, `admin`). Existing rows stay null. `AuditLogService::log()` gets an optional `actorType` parameter; existing callers are unchanged.
3. No new appointment status.

All migrations additive and reversible. Production migrations are run manually over SSH (known CI gap).

---

## 17. Architecture mapping

| Layer | Items |
|---|---|
| Actions | `UpdateBookingSettingsAction`, `ChangeBookingSlugAction`, `ResetBookingLinkAction`, `SaveWorkingHoursAction`, `SaveLocationSettingsAction`, `CreateBookingBlockAction`, `DeleteBookingBlockAction`, `SendBookingOtpAction`, `VerifyBookingOtpAction`, `CreateBookingRequestAction`, `AcceptBookingRequestAction`, `RejectBookingRequestAction`, `CancelBookingRequestByPatientAction`, `CancelAppointmentByPatientAction`, `ExpireBookingRequestsAction`, `VoidBookingRequestsAction`, `SyncStrikeForAppointmentAction`, `ResetStrikesAction`, `BlockPhoneAction`, `UnblockPhoneAction`, `PurgeBookingRequestDataAction` |
| Services | `AvailabilityService`, `BookingLimitService`, `BookingOtpService`, `BookingNotificationService` (includes the reminder window rule), `BookingPhoneService` (libphonenumber validation, allowlist, E.164, comparable, hash), `BookingTokenService`, `BookingLockService` |
| Repositories | `BookingSettingsRepository`, `LocationSettingsRepository`, `WorkingHoursRepository`, `BookingBlockRepository`, `BookingRequestRepository`, `BookingOtpRepository`, `StrikeRepository`, `BlocklistRepository` |
| DTO | `SlotQueryData`, `SlotData`, `CreateBookingRequestData`, `AcceptBookingRequestData`, `RejectBookingRequestData` |
| Enums | `BookingRequestStatus`, `ApprovalMode`, `BookingRequestSource`, `BookingPatientType`, `AppointmentSource` (in Appointments), `AuditActorType` (in Core Audit) |
| Shared additions | `WhatsAppVariableSanitizer`, `LogMessageChannel`, `AppointmentReminderService::sendNowAndMarkSent()` and the read only send time method, patient variant of the cancel path, `source` on `CreateAppointmentData` |
| Reused | `AppointmentService`, `PatientService::createForTherapist()`, guardian link mechanism, `IAppointmentClock`, `PhoneE164Normalizer::comparable()`, `PatientSearchService::userByNormalizedPhone()`, `NotificationService`, `IMessageChannel`, reminder claim mechanism, `AuditLogService`, `TherapistSubscriptionGuard`, `VerifyTurnstileTokenAction` |

Every interface bound in `BookingServiceProvider`.

---

## 18. Scheduled jobs

| Job | Schedule | Behavior |
|---|---|---|
| `ExpireBookingRequestsJob` | Every 5 min, `withoutOverlapping()->onOneServer()` | Moves `pending` past `expires_at` to `expired`. Also voids pending requests of therapists whose subscription is locked out (there is no subscription end event). Claims rows before notifying, idempotent |
| `PurgeBookingRequestDataJob` | Daily 03:15, `withoutOverlapping()->onOneServer()` | Purges identity and intake on final non accepted requests older than 30 days, deletes `booking_otps` older than 24 hours |
| Location and settings listeners | Event driven | Booking disabled: existing pending stay actionable. Location soft deleted or set not offered: pending requests show as conflict (computed live, no write needed) |

---

## 19. Edge case catalogue

| # | Case | Expected behavior |
|---|---|---|
| 1 | Several patients submit the same slot at the same moment | Allowed up to the location's capacity. Lock + re-check: the first N succeed, the next sees "this time is now full" and the next available slots |
| 1b | Capacity lowered while a slot already has more bookings than the new capacity | Existing bookings untouched, slot stops being offered. Pending requests over the new capacity show as conflict |
| 1c | Sessions of different lengths partially overlap at a location with capacity 2 | Counted at every moment, a third overlapping booking is refused only where three would overlap |
| 1d | Patient changes location after picking a time | Date and time cleared, slots reloaded for the new location |
| 1e | Patient tampers with the location id | Rejected server side unless it belongs to the therapist and is offered |
| 1f | Therapist booked at location A at 10:00, patient picks location B at 10:00 | Slot not offered at B, regardless of B's capacity |
| 2 | Double click or refresh on submit | Idempotency key returns the same request |
| 3 | Therapist adds a manual appointment that fills or exceeds a slot's capacity while requests are pending | Confirm step in the booking modal. If saved anyway, pending requests that no longer fit show as conflict and accept is disabled |
| 4 | Therapist accepts after the slot time passed | Request is already expired, accept blocked |
| 5 | Therapist clicks accept twice or in two tabs | Second call sees non pending, shows "already handled" |
| 6 | Accept and expiry job run at the same time | Row lock: only one wins |
| 7 | Block created over pending requests | Prompt to reject them in bulk or keep them |
| 8 | Working hours changed after requests exist | Requests unchanged, shown as conflict if outside new hours |
| 9 | Location soft deleted or set not offered with pending requests | Shown as conflict, accept blocked, reject allowed |
| 10 | Subscription locked out with pending requests | Expiry job voids them, patients told the clinic isn't accepting online bookings |
| 11 | Online booking disabled with pending requests | Existing requests stay actionable, page closed to new ones |
| 12 | Practice time zone changed | Requests and appointments keep their date and time, labels unchanged |
| 13 | DST gap or overlap day | Non existent times skipped, duplicate times shown once |
| 14 | Family members share one phone | One user per phone. Candidates are the phone owner's own patient row plus guardian linked dependents with this therapist. "Someone new" goes to accept as Link to existing or Create as dependent |
| 15 | Returning patient whose number changed | Not matched, continues as new. No phone owner hint |
| 16 | New patient whose phone already belongs to a user | Accept modal requires Link to existing or Create as dependent. Never a second user with that phone |
| 17 | Patient changes from returning to new mid flow | Duration changes, slot re-validated, back to step 3 if it no longer fits |
| 18 | Slot fits for returning duration but not new | Only valid slots for the chosen type are listed |
| 19 | OTP not delivered | Resend after cooldown, the clinic phone shown as fallback |
| 20 | OTP pumping attack | Country allowlist, libphonenumber validation, Turnstile, per phone and per IP limits |
| 21 | Patient at the upcoming appointment limit | Clear message with the clinic phone |
| 22 | Phone at strike limit or blocklisted | Generic message, no reason revealed |
| 23 | Patient cancels inside the cutoff | No button, contact clinic message |
| 24 | Manage link opened after the appointment | Shows "This appointment has passed" |
| 25 | Old slug after a slug change | 301 to the new slug |
| 26 | Old slug after a link reset | "Link no longer active" page |
| 27 | Accept inside the reminder window | Only the reminder is sent, immediately, marked sent so no second reminder |
| 28 | Accept outside the reminder window | Accepted message now, reminder later |
| 29 | WhatsApp send fails after accept | Appointment stays accepted, failure goes to `failed_jobs`, in-app note to the therapist to call the patient |
| 30 | Therapist has no WhatsApp number set | In-app notification only, warning on the Booking tab |
| 31 | Daily cap reached by pending holds then some rejected | Slots reappear immediately on release |
| 32 | Request for a minor | Allowed, the therapist sees age in the sheet |
| 33 | Pending request flood on one link | Link paused at 30 pending, therapist notified |
| 34 | Portal patient books with a therapist who disabled online booking | Therapist not listed |
| 35 | Chosen patient soft deleted between request and accept | Accept blocked for that patient id, therapist can reject or create new |
| 36 | Therapist at plan patient limit when accepting a new patient | Accept aborted with a plan limit message, request stays pending |
| 37 | Existing data already has overlapping appointments | Treated as full where over capacity, no error, nothing rewritten |
| 38 | Patient cancels while the reminder is being delivered | Claim survives (`clearJobIdUnlessClaimed()`), no stuck or duplicate reminder |
| 39 | Appointment created from a booking is hard deleted | `booking_requests.appointment_schedule_id` set null, request stays `accepted` for history |
| 40 | Accepted online appointment marked missed 10 days after it ended | Status changes as today, no strike recorded |

---

## 20. UI and copy notes

1. Plain, human tone. No emojis.
2. Every error has a next step (another time, the clinic phone, or retry).
3. The request sent page says the confirmation comes on WhatsApp, not email.
4. Times always show duration and zone label.
5. Physio panel CSS follows panel conventions: scoped `<style>` blocks, raw `@media` and `@container`, page prefixed class names.
6. Public pages: Blade + Tailwind, RTL ready.

---

## 21. Audit events

`booking_request.created`, `booking_request.auto_accepted`, `booking_request.accepted`, `booking_request.rejected`, `booking_request.expired`, `booking_request.cancelled_by_patient`, `booking_request.voided`, `booking_request.purged`, `booking_settings.updated`, `booking_link.slug_changed`, `booking_link.reset`, `booking_block.created`, `booking_block.deleted`, `appointment.cancelled_by_patient`, `booking_strike.added`, `booking_strike.removed`, `booking_strike.reset`, `booking_blocklist.added`, `booking_blocklist.removed`.

1. Each event sets `actor_type`, actor id (null for system and patient), entity (the request or appointment) and changed fields.
2. Each action is registered in `AuditActionCatalog::ACTIONS` with a presenter in `ActivityPresenterRegistry`, using whatever shape the System Activity refactor lands with. Re-check that API before the first task that writes audit events.
3. The presenter redacts `phone`, `phone_e164`, `phone_hash`, intake and identity fields.
4. The System Activity actor filter shows patient actions as "Patient", not "System".

---

## 22. Testing plan

1. Pest feature tests for every row of section 19.
2. Availability engine unit tests: ranges, buffers, blocks, holds, capacity, cross location, cap, minimum notice, horizon, DST.
3. Concurrency test: a second DB connection holds `pg_advisory_xact_lock(hashtext('booking_therapist:' || id))` and proves the lock is taken, same technique as `PatientFileNoGenerationTest`. Parallel submits produce exactly `capacity` requests with capacity 1 and 3.
4. Multi location tests: per location slots, cross location overlap, location change resets the slot, tampered location id rejected.
5. Time travel tests (`travelTo`): expiry job, response window, slot start expiry, void sweep, strike window.
6. Reminder window tests: relative and fixed modes, inside, outside and boundary, reminders disabled, and no duplicate reminder.
7. Security tests: enumeration (identical responses), rate limits, OTP attempts, token scope, cross therapist access denied.
8. Encrypted columns: round trip tests on all encrypted booking fields and on intake copied into `patients`.
9. Existing data safety: tests proving returning and linked patients are never modified, and `source` can't be changed by update.
10. STOP gate runs: full suite excluding Browser, twice, against an isolated database (`PEST_DB_DATABASE=therapist_testing_booking`), identical counts both times. Baseline failures recorded at the start of each task are expected, not fixed.

---

## 23. Decisions (closed after T0)

| # | Decision | Final |
|---|---|---|
| 1 | Pending requests hold the slot | Yes, after OTP, until expiry |
| 2 | OTP channel while Meta verification is stuck | WhatsApp only. Feature behind `BOOKING_ENABLED`, staging uses `MESSAGE_CHANNEL=log` |
| 3 | No-show status | Reuse `AppointmentStatus::Missed`. Strike only for online origin within 7 days after end |
| 4 | Portal activation on accept | No, therapist uses the existing manual activation |
| 5 | Intake mapping | Only into a `patients` row created by this accept: medical history and allergies to `pmh`, medications to `referral_medication`, main complaint to `note`. Everything else stays on the request |
| 6 | OTP storage | `booking_otps` table for code, attempts, expiry. Redis rate limiters for cooldowns and quotas |
| 7 | Reject reason to patient | Yes, through `WhatsAppVariableSanitizer` with a 200 char cap |
| 8 | Phone handling | Canonical form `comparable()`. Patient matching via `users.phone_normalized`. HMAC `phone_hash` on booking tables only. libphonenumber at the booking boundary |
| 9 | Location active state | Soft delete means inactive. Booking availability per location via `offered` |
| 10 | Audit actor | New nullable `audit_logs.actor_type` |
| 11 | System in-app notifications | Therapist id as sender and recipient |

---

## 24. Delivery plan

Each task follows the usual workflow: scoped implementation, two identical Pest runs on the isolated test database, STOP gate, Najdi reviews the diff and commits. Work happens on `booking-appointment`. The branch stays isolated and is never merged into `play` or `dev` until Najdi decides to release. `dev` is merged into it periodically with a merge, never a rebase. Never `main`, never `play` into `dev`.

| Task | Scope | Done when |
|---|---|---|
| T0 Recon (read only) | Done, `docs/najdi/audits/online-booking-recon.md` | Closed |
| T1 Data model and foundations | Section 16 migrations, models, enums, factories (incl. `TherapistLocationFactory`), `source` plumbing, `audit_logs.actor_type`, `config/booking.php` flag, Booking domain skeleton and provider | Migrations up and down cleanly, no existing rows changed, suite baseline unchanged |
| T2 Booking tab UI | Settings, per location offered and capacity, working hours, blocks, link management (section 5) | All section 5.4 cases handled |
| T3 Availability engine | `AvailabilityService` (section 6) | Unit tests green incl. DST and capacity |
| T4 Phone, OTP and anti abuse | libphonenumber, `BookingPhoneService`, OTP service, `LogMessageChannel` and channel config, Turnstile, honeypot, rate limiters (sections 7.2, 12.3, 15) | Security tests green |
| T5 Public booking flow | Steps 1 to 9 (section 7), without intake | Full flow works on staging |
| T6 Request creation | Locked transaction, capacity check, limits, holds, idempotency (sections 6.1, 11.1, 15.3) | Concurrency tests green with capacity 1 and 3 |
| T7 Pending sheet and accept | Sheet, accept and reject, patient resolution incl. phone owner and dependents, conflict flags, calendar placeholders, booking modal capacity warning (sections 10, 11) | Edge cases 3 to 11, 14, 16, 35, 36 green |
| T8 Notifications | `WhatsAppVariableSanitizer` extraction, templates, dispatcher wiring, reminder window rule, `sendNowAndMarkSent()` (section 12) | Window tests green in both modes, reminder output byte identical |
| T9 Manage link | Token, page, patient cancel paths, `clearJobIdUnlessClaimed()` fix (section 13) | Edge cases 23, 24, 38 green |
| T10 Jobs | Expiry, void sweep, purge (section 18) | Time travel tests green |
| T11 Strikes | Status changed event, strike sync, blocklist (section 14) | Strike limit enforced end to end, edge 40 green |
| T12 Patient portal booking | Section 8 | Portal flow green |
| T13 Intake step | Section 7.2 step 6 and mapping on accept | Encrypted round trip green, existing patients untouched |
| T14 Hardening | Full section 19 sweep, audit presentation, Arabic and RTL pass, staging QA checklist | All edge case tests green, staging sign off |

---

## 25. Changelog

### v1.1 (after T0 recon)

1. No `no_show` status. Reuse `Missed`, strikes scoped to online origin within 7 days.
2. Phone premise corrected: phones are plain, `phone_normalized` already indexes them. `phone_hash` kept only on booking tables, defined over `comparable()`. libphonenumber added at the booking boundary.
3. One user per phone: accept links the existing user or creates a dependent, never a second user. Edge cases 14 and 16 rewritten.
4. Intake copied only into a `patients` row this accept created.
5. Locations: soft delete means inactive, `offered` controls booking. Ownership validated through the profile hop.
6. `audit_logs.actor_type` added. Audit events registered in `AuditActionCatalog`. `appointment.marked_no_show` replaced by `booking_strike.added` and `booking_strike.removed`.
7. Feature flag `BOOKING_ENABLED` and `LogMessageChannel` added, since neither existed.
8. `sanitizeReminderVariables()` extracted to a shared sanitizer with a length cap.
9. Subscription void is a sweep in the expiry job, there is no subscription end event.
10. Conflicts computed live, not stored. `possible_patient_ids` replaced by `phone_owner_user_id`.
11. Plan patient limit, pre existing overlaps, cancel vs reminder race, appointment hard delete and late missed marks added as edge cases 36 to 40.
12. Precondition: `2026_09_29_000001` applied before any booking migration.
13. STOP gate runs use an isolated test database. Work branches from `dev`.
14. `booking_requests.therapist_location_id` is SET NULL, not CASCADE, so a hard location delete never erases request history.
15. Branching: work happens on `booking-appointment`. The branch stays isolated and is never merged into `play` or `dev` until Najdi decides to release. `dev` is merged into it periodically with a merge, never a rebase.
