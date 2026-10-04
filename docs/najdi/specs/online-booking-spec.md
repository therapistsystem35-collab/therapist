# Online Appointment Booking: Feature Spec

Version 1.5, October 2026 (brand, calendar flow, therapist title, start time spacing, see section 25)
Location in repo: `docs/najdi/specs/online-booking-spec.md`
T0 recon findings were folded into v1.1.

This file is the single source of truth for the Online Appointment Booking feature. Every task in section 24 is built against it. If code and this file disagree, stop and update the file first.

---

## 1. Goal

A patient opens a therapist's public booking link (shared on WhatsApp, Instagram, anywhere), picks a time and verifies their phone. What happens next depends on who they are:

1. **Returning patient with a file at this therapist:** if the slot still has a free place, the appointment is confirmed directly. No waiting for the therapist. The therapist gets an email: "{name} booked an appointment on {day} at {time}."
2. **New patient:** the patient only leaves their name and phone. They don't create an account. The request stays pending and the therapist gets an email: "{name} wants to book an appointment on {day} at {time}." The therapist accepts or rejects it from the Appointments page.

Confirmed appointments (direct or accepted) appear in the calendar right away, marked "Online booked", and flow into the existing reminder system. The therapist can turn booking emails off in settings.

The feature must:

1. Save the therapist time (no back and forth messages to find a slot, no approving patients they already know).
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
7. New patients creating their own account or portal login during booking.

---

## 2. Non negotiable rules

1. **Booking requests never live on `appointment_schedules`.** They live in `booking_requests`. An appointment row is created only on confirm or accept, through `AppointmentService::create()`.
2. **No new appointment status is added.** No "Unconfirmed", no "Pending", no `no_show`. No-shows use the existing `AppointmentStatus::Missed`. The auto-complete rule stays untouched.
3. **Capacity is never exceeded by online booking.** Capacity checks run inside a DB transaction holding a per therapist advisory lock, so parallel submits, direct confirms and accepts can never push a slot over capacity. Application level checks alone are not enough. Nothing else in the codebase protects a slot today, so this lock is a correctness requirement, not an optimisation.
4. **Practice time zone rule stays as is.** Times are stored as practice local date + time. A practice zone change never rewrites a request or appointment.
5. **Nothing is held or created before the phone is verified by OTP** (public flow).
6. **Real patient data is never modified by booking logic.** Booking may only (a) create a new patient, (b) create a new `patients` row linking an existing user to this therapist, or (c) create a dependent with a guardian link. Intake is copied only into a `patients` row this accept just created, never into a returning, linked existing, or restored row. A new patient never creates their own account: the patient record is created by the therapist's accept, from the name and phone they entered.
7. **Every state change is audited** with `actor_type` (`patient`, `therapist`, `system`) and timestamp.
8. Strict DDD: Actions, Services, Repositories, interfaces, ServiceProvider bindings. New code lives in `app/Domains/Booking/` with `Models/`, `Policies/`, `DTO/`, `Enums/`, `Actions/`, `Services/`, `Repositories/`, `Interface/`. Every cross domain import is added to the category E allowlist explicitly in the same diff.
9. **One canonical phone form inside the booking domain:** `PhoneE164Normalizer::comparable()`. See section 15.4.
10. **Only a verified returning patient is confirmed without the therapist.** Verified returning means: the phone passed OTP, and the patient picked a `patients` row that belongs to this same therapist and is reachable from that phone (the phone owner's own row, or a guardian linked dependent). Everything else goes to pending.

---

## 3. Glossary

| Term | Meaning |
|---|---|
| Booking link | Public URL `theralink.cloud/book/{slug}` for one therapist |
| Booking request | A patient's request for a slot, stored in `booking_requests` |
| Hold | A verified pending request that takes one place of its slot's capacity |
| Direct confirm | A verified returning patient's booking that becomes an appointment right at submit, without therapist review |
| Online booked | Any appointment with `source = online_booking`. Shown with an "Online booked" badge in the calendar |
| Slot capacity | How many patients the therapist accepts at the same time at one location (default 1) |
| Location | One of the therapist's non deleted `therapist_locations`. Every request belongs to exactly one location chosen by the patient |
| Offered location | A location with `booking_location_settings.offered = true` and `deleted_at IS NULL` |
| Working hours | Weekly recurring ranges per location when online booking is allowed |
| Block | A date, date range or partial day when no online booking is allowed |
| Comparable phone | Output of `PhoneE164Normalizer::comparable()`. Same key as `users.phone_normalized` |
| Phone hash | HMAC SHA256 of the comparable phone with `BOOKING_PHONE_HASH_KEY`. Used on booking tables only |
| Phone owner | The existing `users` row whose `phone_normalized` equals the request's comparable phone, if any. At most one exists (`users_phone_unique`) |
| Reminder send time | The instant the existing reminder logic would send the reminder for a given appointment |
| Inside reminder window | Reminder send time is at or before "now" when the appointment is confirmed or accepted |
| Strike | One recorded missed online origin appointment for a phone hash with a therapist |
| Manage link | Private URL sent to the patient to view or cancel their request or appointment |

---

## 4. Actors and entry points

| Actor | Entry point |
|---|---|
| Anonymous patient | Public booking link (plain Blade + Tailwind, outside the `{locale}` prefix) |
| Logged in patient | Patient panel, new "Book appointment" page |
| Therapist | Physio panel: new "Booking" tab on Settings (`?section=booking`), Appointments page pending sheet, booking emails |
| System | Direct confirm, queue jobs and scheduler (expiry, void sweep, notifications, cleanup) |

The whole feature sits behind `config('booking.enabled')` (env `BOOKING_ENABLED`, default false). When false: `/book` and `/booking` routes return 404, the Booking tab and pending sheet are hidden, jobs exit early.

---

## 5. Therapist setup: Booking tab (Physio Settings)

Lives as a fourth tab on `app/Filament/Physio/Pages/Settings.php`, mapped from `?section=booking`. Storage is the `booking_*` tables, not `therapist_profiles` columns. `BookingSettingsRepository` owns defaults and creates the row lazily.

### 5.1 Settings

| Setting | Default | Rules |
|---|---|---|
| Online booking enabled | Off | When off, the public page shows "not accepting online bookings" with the clinic phone |
| Booking link code | Random code `XXXX-XXXX` | Uppercase letters and digits without lookalikes (no 0, O, 1, I, L), for example `K7PQ-4X2M`. Never derived from a name. Unique across live and retired links. Looked up case insensitively. Created on first setup and on Reset link. Not editable |
| Locations offered | All non deleted locations | At least one required to enable. Each offered location needs its own working hours |
| Patients per time slot (capacity) | 1 | 1 to 10, set per location. Applies to online and manual appointments together |
| Weekly working hours | Empty | Per location, per weekday, multiple ranges allowed, ranges cannot overlap |
| New patient session length | 60 min | 15 to 180, step 5 |
| Returning patient session length | 45 min | 15 to 180, step 5 |
| Buffer after session | 0 min | 0 to 60 |
| Slot step (start time spacing) | Automatic | 15, 30, or Automatic. Automatic offers a start every 30 minutes, every 15 when the session is under 30 minutes, so a 45 minute session gives 9:00, 9:30, 10:00 (not 9:00, 9:45, 10:30). Overlapping starts are fine: capacity still decides what fits |
| Minimum notice | 3 hours | 0 to 72 hours |
| Booking horizon | 30 days | 1 to 90 days |
| Daily online cap | None | Optional, 1 to 30 per day |
| Request response window | 24 hours | 2 to 72 hours, a pending request expires after this |
| Patient cancel cutoff | 12 hours | 0 to 72 hours before start |
| No-show strike limit | 2 | 1 to 5 |
| Max upcoming online appointments per phone | 2 | 1 to 5 |
| Collect intake step | On | Shows optional medical intake step |
| Email me about online bookings | On | See section 5.5 |

There is no approval mode setting. The rule is fixed: verified returning patients are confirmed directly, new patients always wait for the therapist (section 11).

### 5.2 Blocks

1. Full day block (single date).
2. Date range block (vacation).
3. Partial day block (date + time range).
4. Optional label shown only to the therapist.
5. A block can apply to one location or all locations.
6. A block in the past cannot be created. Past blocks are kept for history but ignored.

### 5.3 Link management

1. **Reset link:** generates a new code and the old one stops working ("link no longer active", the same page as an unknown link). Every redirect of that therapist dies too. A confirm modal says: "Your old link will stop working. Anyone with it will see that the link is no longer active." Used when a link is abused. There is no "Change link": links are never custom names.
2. **Older name based links.** A therapist whose link is not a code yet (for example `rana-haddad` or `therapist-xdxih7`) gets a code on the next save of the Booking tab, or from the one time command `php artisan booking:regenerate-codes`. The command only touches `booking_settings` rows whose link is not already a code, writes the old link to `booking_slug_history` as `redirect` (301 to the code), and refuses to run in production without `--force`. The audit event is the existing `booking_link.slug_changed`.
3. Copy link button and a WhatsApp share button.
4. **Your booking page status line** sits in the status card, visible only to the therapist. It says the real reason the public page is open or closed, from what is saved: "Live, patients can book", "Off, turn on Accept online bookings", "No hours set for any offered location", "No location is offered online", "Your subscription has ended", or "Changes not saved yet" (the form differs from what is saved, and the public page only follows what is saved). Each reason links to where it is fixed. Patients never see the reason, only the generic closed page.
5. **Descriptions** of settings live in a small (i) button next to the label, not under the field. Desktop: tooltip on hover and keyboard focus. Touch: a tap opens a popover, a tap outside closes it. The button has `aria-label="More info about <label>"` and the text is its `aria-describedby`. Validation errors, the status line, the Reset link warning and section titles stay inline. "Copy to all days" and "Weekdays 9 to 5" sit in one "Quick fill" menu on each location card.

### 5.4 Edge cases in setup

1. Enabling online booking with no working hours on any offered location: blocked with a validation message.
2. Creating a block over days that have pending requests: confirmation modal listing them, with "Reject all with message" or "Keep them".
3. Creating a block over days with accepted appointments: warning only. Appointments are never cancelled automatically.
4. Changing working hours, durations or capacity: existing requests and appointments are never moved. Conflicts are flagged in the pending sheet.
5. Soft deleting a location, or setting it to not offered, while it has pending requests: those requests are flagged as conflict. Accept is blocked, reject is allowed.
6. Every location id coming from the client is checked to belong to this therapist through the `therapistProfile` hop, same as `AppointmentService::assertLocationBelongsToTherapist()`. `therapist_locations` keys on `therapist_profile_id`, booking tables key on `users.id`, so no composite FK can enforce this.

### 5.5 Notification settings

1. A "Notifications" card on the Booking tab with one toggle: **"Email me about online bookings"**, default on. Stored as `booking_settings.notify_email`.
2. When on, the therapist gets an email for: a returning patient booked (direct confirm), a new patient booking request, and a patient cancelling a confirmed appointment (section 12.1).
3. When off, no booking emails are sent. In-app notifications still show, since that is where requests are reviewed.
4. The toggle only affects therapist emails. Messages to patients never depend on it.
5. Emails go to the therapist's `users.email`. Changing the toggle is audited as `booking_settings.updated`.

---

## 6. Availability engine

`AvailabilityService` computes slots for (therapist, location, date, patient type). The same service is used by the public page, the patient panel, the submit re-check, the direct confirm re-check and the accept re-check, so the rules are written once.

### 6.1 A slot is offered only if all of these are true

1. `config('booking.enabled')`, the therapist has booking enabled, and `! TherapistSubscriptionGuard::isLockedOut($therapist)` (the 3 day grace still counts as active, same as reminders).
2. The location is offered and not soft deleted.
3. The date is within the booking horizon and not in the past.
4. Slot start is at least minimum notice after now (practice time zone).
5. `[start, start + duration + buffer]` fits fully inside one working range for that weekday and location.
6. It does not overlap any block for that location or for all locations.
7. It does not overlap any `scheduled` or `completed` appointment, or active hold, of the therapist at a **different** location, including buffers. Private (home) appointments count as a different location. The therapist cannot be in two places at once.
8. **Capacity check at the chosen location:** at every moment inside `[start, start + duration + buffer]`, the number of overlapping `scheduled` or `completed` appointments (manual and online) plus active holds at that location is below the location's capacity. Counted at every moment, not per slot start. This is the "visible seats" check: a returning patient is confirmed directly only when it passes under the lock.
9. The daily online cap is not reached (accepted online origin appointments + active holds for that date).

`cancelled` and `missed` appointments never occupy capacity. Existing data may already contain overlaps (there has never been an overlap check). The engine treats an over capacity moment as simply full and never assumes the invariant held before.

### 6.2 Duration

1. New patient: new patient session length.
2. Returning patient: returning session length.
3. The duration is snapshotted on the request. Later setting changes do not change it.
4. Start times (v1.5): every slot step from the start of each working range. With the step unset (Automatic) the step is 30 minutes, or 15 when the session is under 30 minutes, never the session length. A start is offered only if the whole session (plus buffer) fits the range and capacity.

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
| 1 | Landing | Header: therapist initials circle (there is no therapist photo in the data model yet), name and an "Online booking" subtitle, the location card with "Get directions" when there is one location or "Available at N locations" when there are more, and the language switch. Body: "Are you a new or returning patient?" with two equal whole-card choices |
| 2 | Location | Shown when more than one location is offered, as cards; choosing a card goes straight on. Skipped and auto selected when there is only one |
| 3 | Date and time | One screen: a month calendar (Monday first, previous arrow off on the current month, next arrow off past the horizon, days without times greyed and not links, today marked, first day with times picked) and under it "Available times, <day>" as chips by Morning, Afternoon, Evening. Picking a day loads its times in place (`GET /book/{code}/times?date=`, refused with 422 for a day without times). Continue shows once a time is picked |
| 4 | Phone and OTP | Phone input with country code, Turnstile check, OTP sent via WhatsApp |
| 5 | Identity | New: full name only. Returning: pick from masked matches or "Someone new" |
| 6 | Intake (optional) | Main complaint, pain area (body map), pain level, progression (returning only), medical history, allergies, current medications. "Skip for now" always visible |
| 7 | Review | Date, time, duration, therapist, location, patient name, cancellation policy line, consent checkbox |
| 8 | Submit | Returning (verified): appointment confirmed directly if the slot has room. New: hold and pending request created atomically |
| 9 | Done | Returning: "Your appointment is confirmed". New: "Request sent, waiting for approval". Both show the manage link and say the details come on WhatsApp |

### 7.2 Step rules and validation

**Step 2: location**

1. Each location is a card with name, address, "Get directions" link and the next available day at that location.
2. A location with no slots in the booking horizon is shown disabled with "No online times available".
3. Selection is required before the calendar loads.
4. Changing the location clears the selected date and time and reloads slots.
5. The selected location is validated server side on every later step (section 5.4.6).
6. The location name and address appear on the review screen, the done screen, the manage link page and every WhatsApp message about this booking.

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
2. **Returning, phone check:** this step is where the patient's file is confirmed. Candidates are the phone owner's `patients` row for **this therapist** (at most one, because phones are unique per user) plus patients of this therapist reachable from the phone owner through active guardian links. Not soft deleted. Shown as masked names (for example "Ah***d N."). Patient picks one or "Someone new". Patients of other therapists are never shown and never count as a match.
3. Returning, no candidates (the phone isn't linked to any patient of this therapist): "We couldn't find a previous visit for this number. Continue as a new patient?" The booking becomes a new patient booking (pending). Duration switches to new patient length and the slot is re-validated. If it no longer fits, back to step 3.
4. **New, or "Someone new":** the patient enters their full name only. The phone is the one verified in step 4. No account, password, DOB, gender or email is asked for. The booking is always pending.
5. New, or "Someone new", on a phone that already has a phone owner: allowed. The request stores the phone owner hint. The therapist resolves it at accept (section 11.1 step 4). No auto merge, and never a second user with the same phone.
6. Name: 2 to 100 chars, letters, spaces, Arabic allowed. Children are allowed (parent books) with the note "Booking for a child? Enter the child's name."
7. All free text is trimmed, newline sanitized where it reaches WhatsApp or email variables, and length capped.

**Step 6: intake**

1. Every field optional. Text fields capped at 1000 chars.
2. Stored encrypted on the request.

**Step 7 and 8: review and submit**

1. Consent checkbox: agrees to the clinic's cancellation policy and to share the entered details with the therapist.
2. Submit carries an idempotency key. A double click or refresh never creates two requests or two appointments.
3. Submit runs the limits in section 15.3 and the slot re-check inside the locked transaction (section 11.1 steps 1 and 3).
4. Verified returning: the direct confirm runs in the same transaction (section 11.2). New: a pending request with a hold is created.

### 7.3 Language and layout

1. Arabic and English, full RTL support. The booking routes sit outside the `{locale}` prefix, so the switch uses the `tl_locale` cookie and `PublicLocale`, with `dir` set from the locale like the other public pages.
2. Mobile first, checked at 360px. Most traffic comes from Instagram and WhatsApp in-app browsers.
3. `noindex` on every booking page.
4. Layout (v1.5): a white top bar with the TheraLink logo (to the public home page) and the public site's language switcher (same markup, same `tl_locale` cookie, keeps the step), a blue to green brand rule, a therapist card (initials, the therapist display name, "Online booking", the location card), one white content card up to about 960px on the public site's section tint, and a white footer bar pinned to the bottom ("© <year> TheraLink", Terms, Privacy, the logo). All colours, radii, shadows and fonts are the public site's tokens. Every step after the first shows "Step N of M" (the location step counts only when more than one location is offered, the intake step only when the therapist collects it), a thin progress bar, a Back link, one title and one primary button, full width on a phone.
5. Date and time: see 7.1 step 3. The session length and the zone are shown once under the times title. An empty day says "No times left this day. Try another day." with the next available day as a button.
6. Phone: country code select (default +961 with its flag), number field, bot check, "We'll send a code on WhatsApp". Code: six digit boxes with auto advance and paste, a resend countdown, the clinic phone as a fallback. Without JavaScript a single code field is used.
7. Closed, inactive, limit and error pages, and the manage page, use the same header, footer and summary card. Clinic phones are shown in libphonenumber INTERNATIONAL format as a `tel:` button.
8. Footer: see item 4. Terms and Privacy link to the public policies page.
9. Therapist name: everywhere a patient sees the therapist (booking pages, booking messages, WhatsApp reminders variable 4) it is `TherapistProfilePresenter::reminderDisplayName`: the custom reminder display name when set, otherwise the optional title (None, Dr., Mr., Ms., Mrs., `therapist_profiles.title`, set in Profile settings) and the account name. With no title the text is unchanged.

---

## 8. Patient panel flow (logged in patients)

1. A "Book appointment" page in the Patient panel.
2. Bookable patients come from `PatientPortalRepository::listVisiblePatientsForViewer()` (own rows plus guardian reachable rows), filtered to therapists with booking enabled. If more than one therapist, the patient picks the therapist first.
3. Skips OTP and identity. Uses the selected patient record and the viewer's phone.
4. Portal patients already have a file with the therapist, so they are treated as verified returning: confirmed directly when the slot has room (section 11.2).
5. Same availability engine, limits, strikes and capacity rules as the public flow.
6. The patient sees their pending, accepted, rejected and expired requests, with cancel where allowed.

---

## 9. Booking request lifecycle

### 9.1 Statuses

| Status | Holds slot | Meaning |
|---|---|---|
| `pending` | Yes | New patient (or a returning booking that fell back), verified and waiting for the therapist |
| `accepted` | No (appointment exists) | Appointment created, `appointment_schedule_id` set. Either confirmed directly (actor `system`) or accepted by the therapist |
| `rejected` | No | Therapist rejected |
| `expired` | No | Response window passed or slot time passed |
| `cancelled_by_patient` | No | Patient cancelled before a decision |
| `void` | No | Closed by the system (subscription locked out) |

### 9.2 Allowed transitions

| From | To | Actor |
|---|---|---|
| (new) | `accepted` | system (direct confirm, created and accepted in one transaction, never sits in `pending`) |
| (new) | `pending` | patient |
| `pending` | `accepted` | therapist |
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

## 10. Therapist review: pending sheet and calendar (Appointments page)

1. A "Booking requests" button in the Appointments page toolbar with a count badge. It opens a side sheet, built as its own Livewire component so the calendar island does not re-render.
2. The sheet holds pending requests only, so mostly new patients. Directly confirmed returning bookings never appear here, they go straight to the calendar.
3. Sorted by slot start, soonest first. Shows time left before expiry.
4. Each row shows patient name, new or returning badge, requested date, time, duration and location, phone, strike count, intake summary (expandable), and the phone owner hint.
5. Conflict flag when the slot now fails the availability check (manual appointment, block, capacity change, location not offered or deleted). Conflicts are computed live with the availability engine, not stored. Accept is disabled on conflicted rows.
6. Actions: Accept, Reject (with reason), View intake.
7. Reject reasons: "Time no longer available", "Not taking new patients right now", "Please contact the clinic", "Other" (free text, max 200 chars, sanitized). The reason is sent to the patient.
8. Bulk reject for selected rows with one reason.
9. Pending requests show on the calendar as faded, non draggable placeholders (extra events from `getCalendarEvents()`, a `--pending` colour block and a legend entry). They are not appointments.
10. **Confirmed online appointments appear on the calendar immediately** (direct confirm and therapist accept alike) as normal appointment events with an **"Online booked"** badge. The badge is driven by `appointment_schedules.source = online_booking`, shown on the calendar event, in the appointment detail modal, and as a legend entry. It stays for the life of the appointment, including after reschedule.
11. In-app notification for every new pending request and every direct confirm.
12. Capacity warning in the manual booking modal: `saveAppointmentFromClient()` and `submitEditAppointmentFromClient()` probe capacity and pending holds. If saving would exceed capacity, the therapist gets a confirm step ("Save anyway"). Never a hard block. If saved, pending requests that no longer fit show as conflicts.

---

## 11. Confirm and accept flow

### 11.1 Accept transaction (same logic for direct confirm and therapist accept)

Inside one DB transaction:

1. Take the per therapist advisory lock: `SELECT pg_advisory_xact_lock(hashtext('booking_therapist:' || :therapistId))`. Key derived in SQL, never PHP, same convention as `PatientFileNoRepository`. No-op guard for non pgsql drivers. Submit uses the same lock.
2. Therapist accept: reload the request with `lockForUpdate`. If it's not `pending`, abort with "This request was already handled". (Direct confirm creates the request inside this transaction, so there is nothing to reload.)
3. Re-check the slot with the availability engine at the request's location, ignoring this request's own hold. If it fails, abort with "This time is now full" and the row shows as conflict.
4. Resolve the patient:
    1. **Returning with chosen patient id:** verify the `patients` row belongs to this therapist, is not soft deleted, and is still reachable from the verified phone (own row or active guardian link). If soft deleted, abort and offer "Reject" or "Create new" (edge 35).
    2. **Phone has a phone owner** (new or "Someone new"): the accept modal requires a choice:
        1. "Link to existing": `PatientService::createForTherapist()` with `existingUserId` = phone owner. This creates or restores the `patients` row for this therapist. The user row is untouched.
        2. "Create as dependent": a new patient user with no own phone, linked to the phone owner as guardian through the existing guardian mechanism. Guardian relationship picked in the modal.
    3. **No phone owner:** `PatientService::createForTherapist()` creates the user and patient from the request's name and phone only. DOB, gender and email stay empty for the therapist to complete on the patient profile. T7 confirms these columns accept null today; if one doesn't, stop and raise it, never change the column silently.
    4. `is_clinic_patient = true` for every booking created patient (online booking is clinic only).
    5. If `assertCanAddPatient()` rejects (plan patient limit), abort with "You've reached your plan's patient limit. Upgrade or reject this request." (edge 36).
5. Create the appointment through `AppointmentService::create()` with `therapistLocationId`, date, time, duration, `locationType = clinic`, and `source = online_booking`. The appointment shows in the calendar with the "Online booked" badge from this point.
6. Copy intake only if step 4 created the `patients` row (`wasRecentlyCreated`, not restored). Mapping: medical history and allergies into `pmh` (allergies under a labeled "Allergies:" line), current medications into `referral_medication`, main complaint into `note`. Eloquent only, encrypted casts respected, never a query builder `update()`. Pain area, pain level and progression stay on the request only.
7. Mark the request `accepted`, set `appointment_schedule_id`, `patient_id`, `decided_by` (null for direct confirm), `decided_at`.
8. Write the audit event.

After commit: dispatch notifications per section 12. Nothing is sent inside the transaction. `create()` arms the reminder inside its own transaction, and the reminder job dispatch is `afterCommit()`.

### 11.2 Direct confirm (verified returning patients)

1. Runs at submit, in the submit transaction, with actor `system`. It uses section 11.1 steps 1, 3, 4.1, 5, 7 and 8.
2. Applies only when:
    1. Public flow: the patient chose Returning and picked a candidate in step 5 (an existing `patients` row of this therapist, reachable from the OTP verified phone).
    2. Patient panel: always, for the selected patient (section 8).
    3. The submit limits pass (section 15.3), including strike limit and blocklist.
3. If the capacity re-check fails under the lock, nothing is created. The patient sees "This time was just taken" and the next 3 available slots.
4. If the chosen patient can't be resolved (for example soft deleted since step 5), the request is saved as `pending` for the therapist instead, and the patient sees "Request sent, waiting for approval".
5. New patients, "Someone new", and returning bookings with no matching file are never confirmed directly.
6. On success: patient gets the confirmation per section 12.2, therapist gets the "booked" email (if enabled) and an in-app notification.

### 11.3 Reject

1. Lock the request, verify `pending`, set `rejected`, store the sanitized reason, audit.
2. After commit, send the rejection message.

---

## 12. Notifications

### 12.1 Messages

| Event | Recipient | Channel | Template / content |
|---|---|---|---|
| OTP requested | Patient | WhatsApp | `booking_otp` (Authentication category, `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` slot already exists) |
| Returning patient confirmed directly | Patient | WhatsApp | per 12.2 |
| Returning patient confirmed directly | Therapist | Email + in-app | `BookingConfirmedMail`: "{name} booked an appointment on {day} at {time} at {location}. It's in your calendar." |
| New patient request (pending) | Patient | WhatsApp | `booking_request_received` (includes manage link) |
| New patient request (pending) | Therapist | Email + in-app | `BookingRequestMail`: "{name} wants to book an appointment on {day} at {time} at {location}. Review the request." |
| Accepted by therapist | Patient | WhatsApp | per 12.2 |
| Rejected | Patient | WhatsApp | `booking_rejected` (with reason) |
| Expired | Patient | WhatsApp | `booking_rejected` with reason "The clinic couldn't confirm in time. Please book another time." |
| Voided | Patient | WhatsApp | `booking_rejected` with reason "The clinic isn't accepting online bookings right now." |
| Patient cancelled request | Therapist | In-app only | none |
| Patient cancelled appointment | Therapist | Email + in-app | `BookingCancelledByPatientMail` |

1. WhatsApp templates go through `IMessageChannel`. Template SIDs are env driven in `config/services.php`, like the existing ones.
2. All WhatsApp variables go through `WhatsAppVariableSanitizer` (extracted from the private `sanitizeReminderVariables()` into `app/Domains/Automation/Support/`, reminders switched to it with identical output, plus a per variable length cap, default 200 chars).
3. **Therapist emails:**
    1. Sent to `users.email` through Laravel Mail as queued Mailables, dispatched after commit.
    2. Sent only when `booking_settings.notify_email` is on (section 5.5). In-app notifications are sent either way.
    3. Content: patient name, date, time, duration, location, new or returning, and a button to the Appointments page (pending sheet for requests, the calendar day for confirmed). No phone, intake or other identity data in the email body.
    4. Arabic or English following the therapist's panel locale.
    5. Retries, then final failure into `failed_jobs`, same as the reminder job. Never swallowed silently.
4. In-app notifications go through the existing `NotificationService` (not Filament database notifications). System notices use the therapist's id as both `from_user_id` and `to_user_id`.
5. Therapists no longer get WhatsApp messages about bookings. The `therapist_booking_request` and `therapist_booking_cancelled` WhatsApp templates are dropped.
6. Patient message sends follow the reminder job pattern: retries, then final failure into `failed_jobs`.

### 12.2 Confirmation message and the reminder window rule

When an appointment is confirmed directly or accepted, compute the reminder send time for the new appointment with the existing reminder logic, through a new public read only method on `AppointmentReminderService` that follows the same branching as `arm()` and `armFixedTime()`.

| Case | What the patient receives |
|---|---|
| Reminder send time is in the future (outside the window) | `booking_accepted` now (includes manage link). The normal reminder fires later as usual |
| Reminder send time is now or already passed (inside the window) | Only the reminder template, sent immediately. No `booking_accepted` message |
| Reminders would not send at all (automation off, subscription locked out, global WhatsApp reminders off) | `booking_accepted` only |
| Rejected | Only `booking_rejected` |

Rules that make this safe:

1. Inside the window, the flow calls a new `AppointmentReminderService::sendNowAndMarkSent()` that reuses the job's claim mechanism: `setJobId`, `claimForSend`, send, `markSentIfCurrent`. Because `arm()`, `queueForFixedTimeBatch()`, `claimForSend()` and `markSentIfCurrent()` all skip rows with `reminder_sent_at` set, the +10 min fallback and the fixed time batch skip it automatically. One appointment, one reminder.
2. Template and variables come from the existing resolver and `buildReminderVariables()`, so the message is identical to a normal reminder.
3. Outside the window, the reminder is armed exactly like any manually created appointment.
4. Existing reschedule and restore window rules apply unchanged.
5. Tests cover both reminder modes, both cases, and the boundary (send time equal to now), for direct confirm and therapist accept.

### 12.3 Staging and template approval

Production sending depends on Meta business verification and template approval. Until then:

1. `BOOKING_ENABLED=true` on staging only.
2. `MESSAGE_CHANNEL=log` binds a new `LogMessageChannel implements IMessageChannel`, which logs recipient (masked), template SID and sanitized variables instead of sending. Default stays `whatsapp`. The binding in `AutomationServiceProvider` reads this config.
3. Staging uses `MAIL_MAILER=log` (or the existing staging mail setup, whichever recon finds) so booking emails can be checked without reaching real inboxes.

---

## 13. Manage link (patient)

1. Shown on the done screen (step 9) and sent in `booking_request_received` (pending) or `booking_accepted` (confirmed). Format: `theralink.cloud/booking/{token}`. When only the reminder is sent (inside the window), the done screen is where the patient gets it.
2. Token: 40+ random chars, stored hashed, scoped to one request, no login required.
3. Valid until the appointment end time, or 7 days after a final non accepted status.
4. Shows current status, date, time, location, directions and the clinic phone.
5. Actions:
    1. Pending: "Cancel request", which moves it to `cancelled_by_patient` and releases the hold.
    2. Accepted and before the cancel cutoff: "Cancel appointment". A patient variant of the cancel path on `AppointmentService` reuses `cancel()`'s steps (clear `close_job_id`, transition, status event with actor patient, reminder invalidation), writes the `appointment.cancelled_by_patient` audit, and notifies the therapist (email if enabled, plus in-app).
    3. Accepted and inside the cutoff: no cancel button. Shows "Please contact the clinic" with the phone.
6. Cancel requires a confirm step. It's idempotent.
7. The page never shows intake data or other patients. No tracking scripts, `Referrer-Policy: no-referrer`.
8. Reminder invalidation on cancel switches to `clearJobIdUnlessClaimed()`, so a cancel racing an in-flight send can't wipe the claim. This fix applies to the therapist cancel path too.

---

## 14. No-shows and strikes

1. No-shows use the existing `AppointmentStatus::Missed` and `AppointmentService::markNoShow()`. Their behavior for therapists is unchanged.
2. A strike is recorded when an online origin appointment moves to `missed` within 7 days after its end time. Moving it off `missed` removes the strike. Strike sync listens to an appointment status changed event (added in T11 if none exists), so the Appointments domain never imports Booking.
3. At the strike limit, the phone hash is blocked from online booking for this therapist only. This also stops direct confirm for that phone.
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
2. Max N upcoming online origin appointments per phone per therapist (setting, default 2). Direct confirmed appointments count toward this.
3. Phone hash not at the strike limit and not on the blocklist.
4. Booking enabled, subscription not locked out.

### 15.4 Privacy and phone handling

1. No phone enumeration: identical responses whether a phone exists or not before OTP.
2. Masked names only, and only after OTP.
3. Phones in `users` are plain and already indexed by `users.phone_normalized`. Patient matching uses `phone_normalized = comparable(phone)` joined to `patients.therapist_id`. No new index on existing tables.
4. Booking tables never store a plain phone. They store `phone_hash` (HMAC SHA256 of the comparable phone, key `BOOKING_PHONE_HASH_KEY`) for lookups and, on `booking_requests` only, `phone_e164` encrypted for sending.
5. Intake fields encrypted at rest.
6. Rejected, expired, cancelled and void requests: intake and name are purged 30 days after the final status. The status row and phone hash stay for stats and strikes.
7. Manage tokens and OTPs stored hashed only.
8. Booking pages send `noindex`, no referrer leakage of tokens, and no tracking scripts on the manage link page.
9. Therapist emails carry no phone, intake or identity data beyond the patient name (section 12.1.3).

### 15.5 Integrity

1. Every write goes through Actions and Eloquent (casts respected). No query builder `update()` on encrypted columns.
2. Authorization: therapists see and act only on their own requests (Filament policies in `Booking/Policies`). Patient panel users only on their own.
3. All public endpoints validate that the slug, location and patient belong to the same therapist.
4. `AppointmentRepository::update()` strips `source`, so no edit path can rewrite provenance or remove the "Online booked" badge.

---

## 16. Data model

Precondition: migration `2026_09_29_000001_drop_appointment_confirmation_columns` is applied in every environment before any booking migration runs, so `appointment_schedules` never carries both `status_source` and `source`.

All `therapist_id` columns below are FK `users.id` ON DELETE CASCADE. All `therapist_location_id` columns are FK `therapist_locations.id` ON DELETE CASCADE, with ownership validated in Actions (section 5.4.6) — **except `booking_requests.therapist_location_id`, which is nullable and ON DELETE SET NULL** (see 16.5).

### 16.1 `booking_settings` (one per therapist)

`id`, `therapist_id` (unique), `enabled`, `slug` (unique), `new_duration_min`, `returning_duration_min`, `buffer_min`, `slot_step_min` (nullable means equal to session length), `min_notice_hours`, `horizon_days`, `daily_cap` (nullable), `response_window_hours`, `cancel_cutoff_hours`, `strike_limit`, `max_upcoming_per_phone`, `intake_enabled`, `notify_email` (bool, default true), timestamps.

### 16.2 `booking_slug_history`

`id`, `therapist_id`, `slug` (unique), `mode` (`redirect`, `dead`), `created_at`.

### 16.2b `booking_location_settings`

`id`, `therapist_id`, `therapist_location_id`, `offered` (bool), `capacity` (1 to 10, default 1), timestamps. Unique (`therapist_id`, `therapist_location_id`).

### 16.3 `booking_working_hours`

`id`, `therapist_id`, `therapist_location_id`, `weekday` (0 to 6, 0 = Sunday), `start_time`, `end_time`, timestamps. Check `start_time < end_time`. No overlap per therapist + location + weekday, validated in the Action.

### 16.4 `booking_blocks`

`id`, `therapist_id`, `therapist_location_id` (nullable means all locations), `start_date`, `end_date`, `start_time` (nullable), `end_time` (nullable), `label` (nullable), timestamps. Check `start_date <= end_date`, and both times null or both set.

### 16.5 `booking_requests`

`id`, `uuid` (unique), `therapist_id`, `therapist_location_id` (nullable, FK `therapist_locations.id` ON DELETE SET NULL), `patient_id` (nullable, FK `patients.id` ON DELETE SET NULL), `phone_owner_user_id` (nullable, FK `users.id` ON DELETE SET NULL, hint only), `source` (`public_link`, `patient_portal`), `patient_type` (`new`, `returning`), `confirmed_directly` (bool, default false), `date`, `start_time`, `duration_min`, `timezone_snapshot`, `status`, `phone_e164` (encrypted text), `phone_hash` (char 64), `full_name` (encrypted text, nullable after purge), `intake` (encrypted JSON, nullable), `utm` (JSON, nullable), `reject_reason` (nullable, 200), `manage_token_hash` (unique), `idempotency_key` (unique), `expires_at` (nullable, null for direct confirm), `decided_by` (nullable, FK `users.id` ON DELETE SET NULL), `decided_at` (nullable), `appointment_schedule_id` (nullable, unique, FK ON DELETE SET NULL), `purged_at` (nullable), `ip_hash`, timestamps.

Indexes: (`therapist_id`, `status`, `date`), (`phone_hash`, `therapist_id`, `status`), (`expires_at`, `status`).

`therapist_location_id` is SET NULL rather than CASCADE because a hard location delete must never erase request history — strikes, stats and the audit trail all read these rows. The column is nullable only so the FK can release; **a location is required at creation**, enforced in `CreateBookingRequestAction`, not by the column. Null therefore means "the location was hard deleted", never "never set". Deactivating a location is a soft delete (decision 9), which leaves the column intact. The `booking_settings` children — `booking_location_settings`, `booking_working_hours`, `booking_blocks` — stay CASCADE: they are configuration, not history.

### 16.6 `booking_strikes`

`id`, `therapist_id`, `phone_hash`, `appointment_schedule_id` (unique, FK ON DELETE CASCADE), `created_at`. Index (`therapist_id`, `phone_hash`).

### 16.7 `booking_blocklist`

`id`, `therapist_id`, `phone_hash`, `note` (nullable), `created_by` (FK `users.id` ON DELETE SET NULL), `created_at`. Unique (`therapist_id`, `phone_hash`).

### 16.8 `booking_otps`

`id`, `therapist_id`, `phone_hash`, `code_hash`, `attempts` (default 0), `expires_at`, `verified_at` (nullable), `invalidated_at` (nullable), `created_at`. Index (`phone_hash`, `therapist_id`, `expires_at`). Rows older than 24 hours are deleted by the daily purge job. Cooldowns and send quotas live in Redis rate limiters, not here.

### 16.9 Changes to existing tables

1. `appointment_schedules.source varchar(20) NOT NULL DEFAULT 'manual'` (`manual`, `online_booking`). Existing rows take the default, nothing else is rewritten. This column drives the "Online booked" badge.
2. `audit_logs.actor_type varchar(20) NULL` (`patient`, `therapist`, `system`, `admin`). Existing rows stay null. `AuditLogService::log()` gets an optional `actorType` parameter; existing callers are unchanged.
3. No new appointment status.
4. `therapist_profiles.title varchar(10) NULL` (`dr`, `mr`, `ms`, `mrs`), v1.5. Existing rows stay null, so no reminder text changes.

All migrations additive and reversible. Production migrations are run manually over SSH (known CI gap).

---

## 17. Architecture mapping

| Layer | Items |
|---|---|
| Actions | `UpdateBookingSettingsAction` (includes `notify_email`), `ChangeBookingSlugAction`, `ResetBookingLinkAction`, `SaveWorkingHoursAction`, `SaveLocationSettingsAction`, `CreateBookingBlockAction`, `DeleteBookingBlockAction`, `SendBookingOtpAction`, `VerifyBookingOtpAction`, `CreateBookingRequestAction` (routes to direct confirm or pending), `AcceptBookingRequestAction` (shared accept transaction), `RejectBookingRequestAction`, `CancelBookingRequestByPatientAction`, `CancelAppointmentByPatientAction`, `ExpireBookingRequestsAction`, `VoidBookingRequestsAction`, `SyncStrikeForAppointmentAction`, `ResetStrikesAction`, `BlockPhoneAction`, `UnblockPhoneAction`, `PurgeBookingRequestDataAction` |
| Services | `AvailabilityService`, `BookingLimitService`, `BookingOtpService`, `BookingNotificationService` (WhatsApp, email with the `notify_email` check, in-app, reminder window rule), `BookingPhoneService` (libphonenumber validation, allowlist, E.164, comparable, hash), `BookingTokenService`, `BookingLockService`, `ReturningPatientMatcher` (candidate lookup for step 5 and the re-check at confirm) |
| Repositories | `BookingSettingsRepository`, `LocationSettingsRepository`, `WorkingHoursRepository`, `BookingBlockRepository`, `BookingRequestRepository`, `BookingOtpRepository`, `StrikeRepository`, `BlocklistRepository` |
| Mail | `BookingConfirmedMail`, `BookingRequestMail`, `BookingCancelledByPatientMail` (queued, after commit) |
| DTO | `SlotQueryData`, `SlotData`, `CreateBookingRequestData`, `AcceptBookingRequestData`, `RejectBookingRequestData` |
| Enums | `BookingRequestStatus`, `BookingRequestSource`, `BookingPatientType`, `AppointmentSource` (in Appointments), `AuditActorType` (in Core Audit) |
| Shared additions | `WhatsAppVariableSanitizer`, `LogMessageChannel`, `AppointmentReminderService::sendNowAndMarkSent()` and the read only send time method, patient variant of the cancel path, `source` on `CreateAppointmentData`, "Online booked" badge on calendar events and the appointment modal |
| Reused | `AppointmentService`, `PatientService::createForTherapist()`, guardian link mechanism, `IAppointmentClock`, `PhoneE164Normalizer::comparable()`, `PatientSearchService::userByNormalizedPhone()`, `NotificationService`, `IMessageChannel`, reminder claim mechanism, `AuditLogService`, `TherapistSubscriptionGuard`, `VerifyTurnstileTokenAction` |

Every interface bound in `BookingServiceProvider`.

---

## 18. Scheduled jobs

| Job | Schedule | Behavior |
|---|---|---|
| `ExpireBookingRequestsJob` | Every 5 min, `withoutOverlapping()->onOneServer()` | Moves `pending` past `expires_at` to `expired`. Also voids pending requests of therapists whose subscription is locked out (there is no subscription end event). Claims rows before notifying, idempotent |
| `PurgeBookingRequestDataJob` | Daily 03:15, `withoutOverlapping()->onOneServer()` | Purges name and intake on final non accepted requests older than 30 days, deletes `booking_otps` older than 24 hours |
| Location and settings listeners | Event driven | Booking disabled: existing pending stay actionable. Location soft deleted or set not offered: pending requests show as conflict (computed live, no write needed) |

---

## 19. Edge case catalogue

| # | Case | Expected behavior |
|---|---|---|
| 1 | Several patients submit the same slot at the same moment | Allowed up to the location's capacity. Lock + re-check: the first N succeed (confirmed or pending), the next sees "this time is now full" and the next available slots |
| 1b | Capacity lowered while a slot already has more bookings than the new capacity | Existing bookings untouched, slot stops being offered. Pending requests over the new capacity show as conflict |
| 1c | Sessions of different lengths partially overlap at a location with capacity 2 | Counted at every moment, a third overlapping booking is refused only where three would overlap |
| 1d | Patient changes location after picking a time | Date and time cleared, slots reloaded for the new location |
| 1e | Patient tampers with the location id | Rejected server side unless it belongs to the therapist and is offered |
| 1f | Therapist booked at location A at 10:00, patient picks location B at 10:00 | Slot not offered at B, regardless of B's capacity |
| 2 | Double click or refresh on submit | Idempotency key returns the same request, no second appointment |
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
| 14 | Family members share one phone | One user per phone. Candidates are the phone owner's own patient row plus guardian linked dependents with this therapist. Picking one confirms directly. "Someone new" goes to pending, then accept as Link to existing or Create as dependent |
| 15 | Returning patient whose number changed | Not matched, continues as new (pending). No phone owner hint |
| 16 | New patient whose phone already belongs to a user | Pending. Accept modal requires Link to existing or Create as dependent. Never a second user with that phone |
| 17 | Patient changes from returning to new mid flow | Duration changes, slot re-validated, back to step 3 if it no longer fits. Booking becomes pending |
| 18 | Slot fits for returning duration but not new | Only valid slots for the chosen type are listed |
| 19 | OTP not delivered | Resend after cooldown, the clinic phone shown as fallback |
| 20 | OTP pumping attack | Country allowlist, libphonenumber validation, Turnstile, per phone and per IP limits |
| 21 | Patient at the upcoming appointment limit | Clear message with the clinic phone |
| 22 | Phone at strike limit or blocklisted | Generic message, no reason revealed, no direct confirm |
| 23 | Patient cancels inside the cutoff | No button, contact clinic message |
| 24 | Manage link opened after the appointment | Shows "This appointment has passed" |
| 25 | Old name based link after it moved to a code | 301 to the code, path and query kept |
| 26 | Old slug after a link reset | "Link no longer active" page |
| 27 | Confirm or accept inside the reminder window | Only the reminder is sent, immediately, marked sent so no second reminder |
| 28 | Confirm or accept outside the reminder window | `booking_accepted` now, reminder later |
| 29 | WhatsApp send fails after confirm or accept | Appointment stays, failure goes to `failed_jobs`, in-app note to the therapist to call the patient |
| 30 | Therapist email send fails | Booking unaffected, failure goes to `failed_jobs`, in-app notification still shown |
| 31 | Daily cap reached by pending holds then some rejected | Slots reappear immediately on release |
| 32 | Booking for a child | Allowed, the parent enters the child's name. For a new child the therapist completes DOB on the patient profile after accept |
| 33 | Pending request flood on one link | Link paused at 30 pending, therapist notified |
| 34 | Portal patient books with a therapist who disabled online booking | Therapist not listed |
| 35 | Chosen patient soft deleted between request and accept | Accept blocked for that patient id, therapist can reject or create new |
| 36 | Therapist at plan patient limit when accepting a new patient | Accept aborted with a plan limit message, request stays pending |
| 37 | Existing data already has overlapping appointments | Treated as full where over capacity, no error, nothing rewritten |
| 38 | Patient cancels while the reminder is being delivered | Claim survives (`clearJobIdUnlessClaimed()`), no stuck or duplicate reminder |
| 39 | Appointment created from a booking is hard deleted | `booking_requests.appointment_schedule_id` set null, request stays `accepted` for history |
| 40 | Accepted online appointment marked missed 10 days after it ended | Status changes as today, no strike recorded |
| 41 | Returning patient picks a slot with a free place | Confirmed at submit, appears in the calendar with "Online booked", therapist emailed (if enabled) and notified in-app, patient gets the confirmation |
| 42 | Returning patient's slot fills between listing and submit | Nothing created, "This time was just taken" with the next 3 slots |
| 43 | Returning patient's chosen file soft deleted between step 5 and submit | Saved as pending for the therapist, patient told it's waiting for approval |
| 44 | Verified phone belongs to a patient of a different therapist only | No candidates for this therapist, continues as new, pending. Never confirmed directly, the other therapist's patient is never shown |
| 45 | Two returning patients submit the last free place at the same moment | Lock: first is confirmed, second sees "this time was just taken" |
| 46 | Therapist turned booking emails off | No booking emails, in-app notifications and patient messages unchanged |
| 47 | Directly confirmed appointment rescheduled or edited by the therapist | "Online booked" badge stays, `source` can't be changed |

---

## 20. UI and copy notes

1. Plain, human tone. No emojis.
2. Every error has a next step (another time, the clinic phone, or retry).
3. The done page says the confirmation comes on WhatsApp, not email.
4. Times always show duration and zone label.
5. The "Online booked" badge is small and quiet, same weight as other event labels. It never hides the patient name.
6. Physio panel CSS follows panel conventions: scoped `<style>` blocks, raw `@media` and `@container`, page prefixed class names.
7. Public pages: Blade + Tailwind through `resources/css/booking-public.css`, RTL ready with logical utilities only.
8. Therapist emails: short, one action button, same plain tone, no marketing footer.

---

## 21. Audit events

`booking_request.created`, `booking_request.confirmed_direct`, `booking_request.accepted`, `booking_request.rejected`, `booking_request.expired`, `booking_request.cancelled_by_patient`, `booking_request.voided`, `booking_request.purged`, `booking_settings.updated`, `booking_link.slug_changed`, `booking_link.reset`, `booking_block.created`, `booking_block.deleted`, `appointment.cancelled_by_patient`, `booking_strike.added`, `booking_strike.removed`, `booking_strike.reset`, `booking_blocklist.added`, `booking_blocklist.removed`.

1. Each event sets `actor_type`, actor id (null for system and patient), entity (the request or appointment) and changed fields.
2. Each action is registered in `AuditActionCatalog::ACTIONS` with a presenter in `ActivityPresenterRegistry`, using whatever shape the System Activity refactor lands with. Re-check that API before the first task that writes audit events.
3. The presenter redacts `phone`, `phone_e164`, `phone_hash`, intake and identity fields.
4. The System Activity actor filter shows patient actions as "Patient", not "System".

---

## 22. Testing plan

1. Pest feature tests for every row of section 19.
2. Availability engine unit tests: ranges, buffers, blocks, holds, capacity, cross location, cap, minimum notice, horizon, DST.
3. Concurrency test: a second DB connection holds `pg_advisory_xact_lock(hashtext('booking_therapist:' || id))` and proves the lock is taken, same technique as `PatientFileNoGenerationTest`. Parallel submits produce exactly `capacity` bookings with capacity 1 and 3, for direct confirm, pending, and a mix of both.
4. Multi location tests: per location slots, cross location overlap, location change resets the slot, tampered location id rejected.
5. Time travel tests (`travelTo`): expiry job, response window, slot start expiry, void sweep, strike window.
6. Reminder window tests: relative and fixed modes, inside, outside and boundary, reminders disabled, and no duplicate reminder, for direct confirm and therapist accept.
7. Security tests: enumeration (identical responses), rate limits, OTP attempts, token scope, cross therapist access denied, another therapist's patient never matched.
8. Encrypted columns: round trip tests on all encrypted booking fields and on intake copied into `patients`.
9. Existing data safety: tests proving returning and linked patients are never modified, and `source` can't be changed by update.
10. Direct confirm tests: returning with free place confirms, returning with full slot creates nothing, unmatched returning goes pending, new never confirms, portal patient confirms.
11. Email tests (`Mail::fake()`): right Mailable per event, nothing sent when `notify_email` is off, nothing sent before commit, no phone or intake in the body.
12. Calendar tests: confirmed online appointments returned by `getCalendarEvents()` with the badge flag, manual ones without it.
13. STOP gate runs: full suite excluding Browser, twice, against an isolated database (`PEST_DB_DATABASE=therapist_testing_booking`), identical counts both times. Baseline failures recorded at the start of each task are expected, not fixed.

---

## 23. Decisions (closed)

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
| 12 | Who gets confirmed without the therapist | Verified returning patients with a file at this therapist, when the slot has a free place. No approval mode setting |
| 13 | What a new patient enters | Name and phone only (plus optional intake). No account. Therapist completes the profile after accept |
| 14 | Therapist channel for booking alerts | Email + in-app. No therapist WhatsApp. Emails can be turned off, in-app can't |
| 15 | Marking online appointments | "Online booked" badge from `appointment_schedules.source` |
| 16 | Patient message language | Stored on the request: `booking_requests.locale` (varchar(5), NOT NULL, default `en`). Set at submit from the public page locale (`tl_locale`, `PublicLocale`), or from the signed in user's locale in the portal flow. Every patient message uses it. The language is never guessed from the name |
| 17 | Therapist email language | The language preference of the therapist when `users` or `therapist_profiles` stores one. Neither does today, so the application locale is used until one exists |
| 18 | Purge scope | `PurgeBookingRequestDataAction` also nulls `phone_e164` (nullable column) on final, not accepted requests older than 30 days. `phone_hash` stays. An accepted request is never purged |
| 19 | Manage token | HMAC of the request uuid under its own key `BOOKING_MANAGE_TOKEN_KEY`: never `APP_KEY`, no fallback, throws when missing like `BOOKING_PHONE_HASH_KEY`. At least 40 URL safe characters (48 today), only its hash is stored, the uuid alone never opens the page, the token never appears in logs or audit payloads. Rotating the key: links already handed out keep working (their hash is stored), but a link derived later for an older request no longer matches |
| 20 | Styling of the public pages | Tailwind, built by Vite from `resources/css/booking-public.css`, on the public site's fonts (Manrope, IBM Plex Sans Arabic) and palette, with logical utilities only so right to left needs no second stylesheet. The plain stylesheet is gone. Physio panel CSS is unchanged |

---

## 24. Delivery plan

Each task follows the usual workflow: scoped implementation, two identical Pest runs on the isolated test database, STOP gate, Najdi reviews the diff and commits. Work happens on `booking-appointment`, branched from `dev`, and stays there until Najdi decides to ship. `dev` is merged into it periodically with a merge, never a rebase. Never `main`, never `play` into `dev`.

| Task | Scope | Done when |
|---|---|---|
| T0 Recon (read only) | Done, findings folded into v1.1 | Closed |
| T1 Data model and foundations | Section 16 migrations (incl. `notify_email`, `confirmed_directly`), models, enums, factories (incl. `TherapistLocationFactory`), `source` plumbing, `audit_logs.actor_type`, `config/booking.php` flag, Booking domain skeleton and provider | Migrations up and down cleanly, no existing rows changed, suite baseline unchanged |
| T2 Booking tab UI | Settings, per location offered and capacity, working hours, blocks, link management, notification toggle (section 5) | All section 5.4 cases handled, toggle saves and audits |
| T3 Availability engine | `AvailabilityService` (section 6) | Unit tests green incl. DST and capacity |
| T4 Phone, OTP and anti abuse | libphonenumber, `BookingPhoneService`, OTP service, `LogMessageChannel` and channel config, Turnstile, honeypot, rate limiters (sections 7.2, 12.3, 15) | Security tests green |
| T5 Public booking flow | Steps 1 to 9 (section 7), without intake. New patient form is name only, returning match via `ReturningPatientMatcher` | Full flow works on staging |
| T6 Request creation and direct confirm | Locked transaction, capacity check, limits, holds, idempotency, direct confirm for verified returning patients (sections 6.1, 11.1, 11.2, 15.3) | Concurrency and direct confirm tests green with capacity 1 and 3 |
| T7 Pending sheet, accept and calendar | Sheet, accept and reject, patient resolution incl. phone owner and dependents (name and phone only), conflict flags, pending placeholders, "Online booked" badge, booking modal capacity warning (sections 10, 11) | Edge cases 3 to 11, 14, 16, 35, 36, 41, 47 green |
| T8 Notifications | `WhatsAppVariableSanitizer` extraction, patient templates, therapist Mailables with the `notify_email` check, dispatcher wiring, reminder window rule, `sendNowAndMarkSent()` (section 12) | Window tests green in both modes, reminder output byte identical, email tests green |
| T9 Manage link | Token, page, patient cancel paths, `clearJobIdUnlessClaimed()` fix (section 13) | Edge cases 23, 24, 38 green |
| T10 Jobs | Expiry, void sweep, purge (section 18) | Time travel tests green |
| T11 Strikes | Status changed event, strike sync, blocklist (section 14) | Strike limit enforced end to end, edge 40 green |
| T12 Patient portal booking | Section 8, direct confirm for portal patients | Portal flow green |
| T13 Intake step | Section 7.2 step 6 and mapping on accept | Encrypted round trip green, existing patients untouched |
| T14 Hardening | Full section 19 sweep, audit presentation, Arabic and RTL pass (pages and emails), staging QA checklist | All edge case tests green, staging sign off |

---

## 25. Changelog

### v1.5 (brand, calendar flow, therapist title, start time spacing)

1. Start time spacing: unset now means Automatic, every 30 minutes (15 under 30 minute sessions), not the session length (5.1).
2. Date and time on one screen with a month calendar; times load without a page reload; location cards go straight on (7.1).
3. Public pages on the public site's brand tokens, top bar with logo and the public language switcher, therapist card, sticky footer (7.3).
4. Optional therapist title (`therapist_profiles.title`, nullable), shown the same way in reminders and on the booking pages (7.3 item 9).

### v1.4 (link codes, info icons, public page redesign)

1. Booking links are random `XXXX-XXXX` codes (5.1, 5.3). "Change link" and custom names are removed; Reset link stays with its confirm modal. Older name based links move to a code on the next save or with `booking:regenerate-codes` and redirect (301) from the old name.
2. The Booking tab shows a therapist only "Your booking page" status line with the real reason (5.3). Cause found for the closed page seen with the switch on: the switch is part of the form and only counts once saved.
3. Setting descriptions moved into (i) icons; "Copy to all days" and "Weekdays 9 to 5" moved into a Quick fill menu (5.3).
4. Public booking pages redesigned (7.1, 7.3): new header, grey page, progress line, week strip with time chips, six box code entry, shared summary card, international phone format, footer.
5. No rule about availability, limits, OTP or the request lifecycle changed.

### v1.3 (review decisions closed)

1. Decisions 16 to 20 added to section 23, folding in the open items of section 26: patient message language stored on the request, therapist email language, purge also removes the phone number, manage token key and rules, Tailwind for the public pages.
2. Items 1, 2, 3 and 7 of section 26 now point to those decisions. No other rule changed.

### v1.2.1 (spec text fixes)

1. Section 16 intro restored: `booking_requests.therapist_location_id` is nullable and ON DELETE SET NULL, every other `therapist_location_id` column is CASCADE.
2. Section 16.5 marks `therapist_location_id` as nullable, FK SET NULL, with the explanation paragraph restored.
3. Section 25 restores v1.1 items 14 and 15, which v1.2 had dropped.
4. Section 24, T0 row now says the findings were folded into v1.1.

### v1.2 (flow update)

1. Verified returning patients (phone passed OTP and matched a file at this same therapist) are confirmed directly when the slot has a free place. No therapist review. `approval_mode` setting removed.
2. New patients enter name and phone only, no account. DOB, gender, email and "how did you hear" removed from the public form and from `booking_requests`. The patient is created from name and phone on accept, therapist completes the profile.
3. New patient bookings always stay pending until the therapist accepts or rejects.
4. Therapist alerts moved to email + in-app: "booked" for direct confirms, "wants to book" for new requests, plus patient cancellations. Therapist WhatsApp templates dropped.
5. New "Email me about online bookings" toggle on the Booking tab (`booking_settings.notify_email`, default on). In-app notifications always on.
6. Confirmed online appointments appear in the calendar immediately with an "Online booked" badge driven by `source`.
7. `booking_requests.confirmed_directly` added, `expires_at` nullable. Audit event `booking_request.auto_accepted` replaced by `booking_request.confirmed_direct`.
8. Edge cases 30 and 32 rewritten, 41 to 47 added. Testing plan and delivery tasks updated.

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

---

## 26. Implementation notes (v1.2.2)

Written after the overnight build of T5 to T14. These record where the code made a choice the spec left open or chose a simpler form. None changes a rule in sections 2 to 24. Details and reasons are in the per task recon files under `docs/najdi/audits/online-booking-tN-recon.md`.

1. **Styling (section 4, 7.3).** Closed in v1.3, see decision 20.
2. **Manage token (13.2).** Closed in v1.3, see decision 19.
3. **Languages (12, 7.3).** Closed in v1.3, see decisions 16 and 17.
4. **Intake (7.2 step 6).** Pain area is a checklist of 18 body regions, not a drawn body map.
5. **Accept re-check (11.1.3).** `SlotQueryData::$isRecheck` skips the minimum notice and the "booking enabled" switch for a request that already waited. Without it the notice rule would refuse every request answered inside the notice window, and edge 11 could not hold.
6. **Link pause (15.2, edge 33).** The therapist is told in-app, at most once every 6 hours.
7. **Purge (15.4.6, 18).** Closed in v1.3, see decision 18.
8. **Blocklist (14.5, 16.7).** The number cannot be shown again (only its hash is stored), so the card asks for a note.
9. **Statuses.** `appointment_status_events.source` gets the value `patient` for a patient cancel from the manage link (the column is `varchar(20)` with no constraint). No new appointment status.
10. **Patient portal (8).** The portal books with the profile phone and asks for the same consent. The patient panel page is English only because the patient panel has no Arabic yet.
11. **Events.** Booking listens to `AppointmentStatusChanged` (new, Appointments domain) for strikes (14.2). Booking events for messages are dispatched after commit by the Actions.

### Changelog

#### v1.2.2 (implementation notes)

1. Section 26 added. No rule changed.
