# Coverage map (current logic)

Aligns E2E with live panels and existing Feature tests. Update this table when a phase lands.

## Panels (paths)

| Role | Path | Feature tests already |
|------|------|------------------------|
| Public | `/home`, `/login`, contact, activate | `tests/Feature/Public`, `Auth`, `Contact`, `PatientPortal` |
| Admin | `/admin-dashboard` | `tests/Feature/Filament/Admin` |
| Physio | `/physio-dashboard` | `tests/Feature/Filament/Physio` (largest UI Feature set) |
| Patient | `/patient-dashboard` | `tests/Feature/Filament/Patient` |

## Journeys by phase

### Phase 0 — scaffold

No product journeys. Prove: Chromium boots, `/login` renders, Feature suite still green.

### Phase 1 — auth + gates

| Journey | E2E asserts | Already covered in Feature (do not duplicate internals) |
|---------|-------------|----------------------|
| Login admin / physio / patient | Lands on correct dashboard heading | Fortify, lockout, Turnstile, role middleware |
| Wrong password | Error on login card | `LoginLockoutTest` |
| Patient cannot open physio URL | Redirect / 403 UX | Panel middleware tests |
| Forgot password form | Page loads, submit disabled until valid | `PasswordResetTest` (HTTP) |

### Phase 2 — public site

| Journey | E2E |
|---------|-----|
| Home marketing page | Hero + CTA to login/contact |
| Contact form | Validation + success UI (mail fake) |
| Activate expired token | Expired card + back to login |

### Phase 3 — patient portal (smoke + recent payment badge)

| Journey | E2E | Feature overlap |
|---------|-----|-----------------|
| Reports (therapist list) | Cards render | `PatientDashboardTest` |
| Therapist → cases | Status badges Active/Closed | Therapist detail Feature if present |
| Case details session table | Date, duration, exercises, **Paid / Not paid** badges | `CaseDetailExerciseAttachmentsTest` (attachments, not payment UI) |
| Session report / exercises modal | Modal opens, close works | Report download Feature |

Payment badge uses `ITransactionService::sumSessionPayments()` (patient name + calendar day). Seed a Session Fees income row in the test; do not invent a `workout_sessions.paid` column.

### Phase 4 — physio clinical core

| Journey | E2E |
|---------|-----|
| Patients list search/filter | Pattern A: Livewire list updates |
| Open patient folder / profile | Header + sections |
| Cases list → case detail | Session list, log session entry points |
| Session payment quick-entry | Paid badge after record (physio panel) |
| Closed case | Read-only chrome (no write controls) |
| Medical history tabs | Chronic on load; allergy mounts on first open (B1) |

Feature already: `PatientsListPageTest`, `SessionPaymentQuickEntryTest`, `ClosedCaseReadOnlyTest`. E2E only checks the visible path.

### Phase 5 — appointments

Highest flake risk (FullCalendar).

| Journey | E2E |
|---------|-----|
| Calendar loads | Month/week events or empty |
| Open appointment detail | Modal/drawer |
| Day session Paid / Not paid | Same finance rule as patient case detail |
| Book from patient profile | Modal opens, saves, event appears |

Feature: `AppointmentsPageTest`, `PatientProfileBookingTest`. Drag/resize is Feature-first; E2E only if stable.

### Phase 6 — physio library / finance / analytics

| Area | Smoke E2E |
|------|-----------|
| Exercises library | Grid + open details |
| Templates list + preview | Page + preview chrome |
| Income statement | Table + category UI |
| Analysis | Period pills (Pattern C); **Inactive patients** flagged list / empty state |

### Phase 7 — admin people & catalog

| Area | Smoke E2E |
|------|-----------|
| Dashboard | Stats render (no exact counts unless seeded) |
| Therapists list → details | Open record |
| Patients overview → detail | Open record |
| Exercises / templates | List + details |
| Subscription plans | List + plan details |

### Phase 8 — admin ops

| Area | Smoke E2E |
|------|-----------|
| Billing / payments table | Renders |
| Settings | Page loads; no real backup download in CI |
| Notifications inbox | List + detail modal |
| System activity | Filters + details modal |
| Contact submissions | List |
| Leads | List + create modal |
| Company expenses | Page shell |

Skip: live LogBull iframe, Whish checkout against production, GPG backup download.

### Phase 9 — cross-panel

| Journey | E2E |
|---------|-----|
| Physio grants reports access → patient sees cases | Status Approved |
| Patient session payment matches physio record | Both UIs Paid |
| Expired subscription physio | Grace / expiry chrome (no real Whish) |
| Cancel → Subscribe unlock (Alpine gate) | Confirm modal + demo thank-you |
| Therapist cannot see another therapist’s patient URL | 403/redirect |

### Phase 10 — hardening

Viewport 375 and 1280 on Phase 3+4 smokes. Screenshot diffs optional and **off** by default.

## QA docs to mine later (not a substitute for this map)

- `docs/[10]TheraLink-QA-docs/Admin/*`
- `docs/[04] Main/TheraLink-Project-Flows.md`
- `docs/[08] Sweid/[07] Project_flow/`
