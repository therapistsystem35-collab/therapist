# Patient · Home ("Your treatment")

| | |
|---|---|
| Tracker id | P3 |
| URL | `/patient-dashboard` (panel root) |
| Page class | `app/Filament/Patient/Pages/Reports.php` |
| Main view | `resources/views/filament/patient/pages/reports.blade.php` |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, `play` @ 7ece837c |

> **Domain note (applies to every Patient page):** a `patients` row is **one relationship between a patient user and one therapist** (`patients.user_id` = the patient's login, `patients.therapist_id` = the physio). A patient with 3 therapists has 3 rows. A guardian sees the rows of their wards through `guardian_patients` (active). The UI calls these rows "therapists" / "care team".

---

## 1. Route and access

- **URL:** `getRoutePath()` returns `/`, `getSlug()` returns `''` → the panel root. Nav label **Home**, icon `heroicon-o-home`, sort 1. Shell breadcrumb label "Patient" is displayed as "Your treatment".
- **Panel guards:** `EnsureUserIsPatient`. `mount()` also does `abort_unless(auth()->user()?->isPatient(), 403)`.
- **Authorization:** `approveAccess`, `declineAccess`, `dismissCareTeamNotice` → `$this->authorize('updateReportsAccess', $patient)` → `PatientPolicy::updateReportsAccess` = `PatientPolicy::view`: patient user owns the row (`patients.user_id`) **or** is an active guardian of it. The service methods double-check with `PatientPortalRepository::userOwnsPatient()` (403 otherwise).
- **Side effect on first visit per session:** `PatientPortalService::promoteNotApplicableReportsAccessForPortalViewer(userId)` once per browser session (session key `patient_portal_promoted_{userId}`): promotes `not_applicable` rows of the viewer and their wards (login does this too).
- **Title:** "Home" (`<title>Home - TheraLink · Patient Portal</title>`). Page header inside content: **"Your treatment"** / "Follow your care, review your sessions, and find your exercises."

## 2. Source files

| Kind | File | Role |
|---|---|---|
| Page class | `app/Filament/Patient/Pages/Reports.php` | data (computed), 3 actions |
| View | `resources/views/filament/patient/pages/reports.blade.php` | whole page, no partials |
| Livewire children | none | |
| Blade components | `x-filament::page`, `x-ui.admin-page-header`, `x-ui.empty-state` (×2) | |
| Directive | `@phoneDisplay($phone)` → `App\Domains\Patients\Support\PhoneDisplayFormatter::format()` | formatted phone |
| CSS | `css/filament/Patient/Pages/reports.css`, `css/filament/Patient/Pages/dark-overrides.css` (pushed) + panel CSS | |
| JS | none | |

## 3. Layout structure

```
.fi-page
├ div.pt-guardian-banner                         (only when viewing as guardian) person svg + "Viewing: {firstName}'s account"
├ div.pt-care-team-notices role=status aria-live=polite   (only when notices exist)
│ └ article.pt-care-team-notice × n
│     div.pt-care-team-notice-body > p.pt-care-team-notice-title + p.pt-care-team-notice-message
│     button.pt-care-team-notice-dismiss "Got it"
├ p > a.pt-back-link[data-book-appointment-link] "Book an appointment"   (only when booking enabled + bookable therapist)
└ div.pt-page
  ├ x-ui.admin-page-header  title="Your treatment" subtitle="Follow your care, review your sessions, and find your exercises."
  ├ div.pt-home-stats role=group aria-label="Care team summary"
  │   3 × div.pt-home-stat role=img aria-label=… > p.pt-home-stat-value + p.pt-home-stat-label
  │   ("{n}" Therapist(s) · "{n}" With active care · "{n}" Files)
  └ section.pt-section.therapists-section              (when ≥1 displayable relationship)
      p.pt-section-label  (team svg) "Your care team"
      div.pt-therapist-grid
        article.pt-therapist-card.pt-therapist-card--{approved|pending|declined|waiting} × n   (sorted: active care first)
          div.pt-therapist-card-panel
            div.pt-therapist-card-identity
              div.pt-therapist-card-title-row > h3.pt-therapist-card-name + span.badge-active "Active" | span.badge-inactive "Inactive"
              p.pt-therapist-card-type  (therapist profile type, else "Therapist")
              details.pt-contact-details > summary "Contact therapist"
                ul.pt-therapist-card-contact > li > a.contact-link[href=tel:] (phone svg + formatted phone) · a.contact-link[href=mailto:] (mail svg + email)
              div.pt-therapist-card-tags  (status tags, see §8)
            [approved]  div.mf-case-count (folder svg) "No cases yet" | "{n} case(s) on record"
                        div.pt-therapist-card-actions > empty-state(compact) | a.tm-btn.tm-btn--primary "View treatment" | a.tm-btn.tm-btn--cancel "View past record"
            [other]     div.pt-therapist-card-actions > status buttons (see §4)
    OR section.pt-section > x-ui.empty-state (no relationships)
```
Name: therapist first + last name, title-cased (`Str::title`), fallback "Your therapist".
Mobile: single-column grid; handled in `reports.css`. No markup differences.

## 4. Interactive elements

| # | Trigger | Type | What opens or changes | File:line | Alpine / Livewire |
|---|---|---|---|---|---|
| I1 | "Got it" on a care-team notice | button (dismiss) | removes that notice | reports.blade.php:47 | Livewire `dismissCareTeamNotice(patientId)`, button disabled while loading |
| I2 | "Book an appointment" link | link | → `/patient-dashboard/book-appointment` | reports.blade.php:56 | plain link |
| I3 | "Contact therapist" | accordion (native `<details>`) | shows phone + email links | reports.blade.php (card) | native HTML |
| I4 | phone / email links | link | `tel:` / `mailto:` | card | native |
| I5 | "View treatment" (approved + active) / "View past record" (approved + inactive) | link | → `/patient-dashboard/therapist/{EncryptedId(patients.id)}` | card | plain link |
| I6 | "Decline" (pending, not expired) | button | declines reports access | reports.blade.php:238 | Livewire `declineAccess(patientId)` |
| I7 | "Approve" (pending, not expired) | button | approves reports access | reports.blade.php:247 | Livewire `approveAccess(patientId)` |
| I8 | "Expired" / "Awaiting access" / "Unavailable" | disabled button | none | card | — |

No modals, tabs or dropdowns. No browser events.

## 5. Data loaded

All are Livewire `#[Computed]` (memoized per request; cleared after actions).

| Block | Source | When | Notes |
|---|---|---|---|
| visible relationships | `PatientPortalService::listVisiblePatientsForViewer(userId)` → `PatientPortalRepository`: `patients` where `user_id = me` OR id in active `guardian_patients` for me; eager `user`, `therapist.therapistProfile` | mount | base for everything below |
| displayable = visible minus `declined` | filter in page | mount | declined relationships are hidden from the grid |
| stat "Therapists" | count of **visible** (includes declined) | mount | |
| stat "With active care" / card Active badge | `activeRelationshipPatientIds(visible)` → `repository->activeInjuryPairKeys()` (relationships with ≥1 open injury) | mount | |
| stat "Files" | `totalFilesCountForPatients(visible)` → `PatientDocumentService::countForUserIds(userIds)` | mount | |
| case count per card | `injuryCountsByPatientId(visible)` → `repository->injuryCountsByUserTherapistPairs()` (one grouped query) | mount | |
| care-team notices | `pendingCareTeamNoticesForPatients(visible, me)` → `repository->unreadTherapistLinkedNoticesForUsers()`; matched to the relationship whose therapist = `notice.from_user_id`; skipped when `patients.care_team_notice_dismissed_at` is set | mount | |
| guardian banner | wards = visible rows whose `user_id ≠ me`; name = first ward's user first name | mount | |
| pending countdown | `pendingCountdown()`: expiry = `pending_since + 7 days` (`AutoDeclineStalePendingReportsAccessAction::STALE_AFTER_DAYS`) | render | text: "{n} minute(s) / hour(s) (<48h) / day(s) remaining to approve" or "Expired"; only for rows the viewer owns |
| booking link | `config('booking.enabled')` && `BookingPortalService::hasBookableTherapist(user)` | render | |

## 6. Actions and backend functions

| # | UI action | Livewire method | Validation | Service → repository | Side effects | Authorization | Result in UI |
|---|---|---|---|---|---|---|---|
| A1 | Approve | `approveAccess(int $patientId)` | none (int) | `PatientPortalService::approveReportsAccess(patientId, userId)`: only if status = pending → set `approved` | audit log `patient.reports_access_approved`; for each **closed** injury with `report_generated_at` and no `report_emailed_at` → `QueuePatientCaseReportEmailAction::execute($injury, 'reports_access_approved')` (queued email) | policy `updateReportsAccess` + `userOwnsPatient` | toast success "Reports access approved"; card re-renders as approved |
| A2 | Decline | `declineAccess(int $patientId)` | none | `declineReportsAccess()`: only if pending → set `declined` | audit log `patient.reports_access_declined` | same | toast warning "Reports access declined" / "Reports from this therapist will not appear in your portal."; card disappears (declined is hidden) |
| A3 | Got it | `dismissCareTeamNotice(int $patientId)` | ignored if the id is not in visible rows | `dismissCareTeamNotice()` → `repository->dismissCareTeamNoticeIfUnset(patientId, now())` | — | same | notice removed, no toast |

## 7. Logic flows

**Flow 1 — approve access to a new therapist's reports**
1. Therapist links the patient → relationship `pending`, `pending_since` set; a care-team notice may appear.
2. Card shows tags "Pending approval" + countdown, buttons Decline / Approve.
3. Approve → status `approved`, audit, queued emails for already-generated closed-case reports → toast → card shows case count and "View treatment" / "View past record".
4. If 7 days pass first, the countdown shows "Expired", buttons become a disabled "Expired" (the scheduled `AutoDeclineStalePendingReportsAccessJob` declines it).

**Flow 2 — open a therapist's record:** approved card → "View treatment" → Therapist detail (P4).

## 8. States

| State | When | What is shown |
|---|---|---|
| No relationships | displayable list empty | `x-ui.empty-state` icon `document-text`, "No reports yet" / "Your therapist hasn't shared any reports with you yet. Reports will appear here once they're available." + actions slot: `span.pt-badge.pt-badge--amber` (dot) "Waiting for therapist" |
| Approved, 0 cases | | compact empty-state "No records yet" / "Cases and shared reports will appear here once your therapist adds them." |
| Status tags | approved → `pt-therapist-tag--sky` "Access approved"; pending → `--amber` "Pending approval" + `--countdown` (`--expired`); not_applicable → `--amber` "Waiting for therapist"; declined → `--muted` "Access declined" (not normally visible) | |
| Card modifier | `--approved`, `--pending`, `--declined`, `--waiting` (not_applicable) | |
| Guardian | viewing a ward | banner "Viewing: {name}'s account" |
| Loading | action in flight | clicked button `disabled` (`wire:loading.attr`) |

## 9. Realtime and polling

None on this page (shell badge only).

## 10. Rules and edge cases

- Statuses: `PatientReportsAccessStatus` = `not_applicable | pending | approved | declined`.
- Approve/decline are no-ops unless the row is still `pending`.
- Countdown uses server time; "Expired" disables actions even before the job runs.
- Encrypted relationship id in links (`EncryptedId::encode(patients.id)`).
- Sort: relationships with active care first.

## 11. React mapping

| Method | Path | Request | Response | Calls |
|---|---|---|---|---|
| GET | `/api/patient/home` | — | `{ guardian: {firstName}|null, notices: [{patientId, title, message}], canBook: bool, stats: {therapists, active, files}, relationships: [{id, encryptedId, status, therapist: {name, type, phone, phoneDisplay, email}, isActive, caseCount, countdown|null, expired}] }` | everything in §5 (+ promote once per session) |
| POST | `/api/patient/relationships/{id}/approve` | — | updated relationship | A1 |
| POST | `/api/patient/relationships/{id}/decline` | — | 204 | A2 |
| POST | `/api/patient/relationships/{id}/dismiss-notice` | — | 204 | A3 |

Components: `PageFrame`, `AdminPageHeader`, `EmptyState`, toast. New: `TherapistCard`, `HomeStats`, `CareTeamNotice`.
CSS imports: `Patient/Pages/reports.css`, `Patient/Pages/dark-overrides.css`.

## 12. Open questions

- Stat "Therapists" counts declined relationships while the grid hides them — keep as is (parity) unless product decides otherwise.
