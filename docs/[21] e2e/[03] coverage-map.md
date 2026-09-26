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
| **Create patient** (Add patient modal) | Direct create → appears in list |
| Open patient folder / profile | Header + sections |
| **Create case** from profile | New case modal → Create case |
| Cases list → case detail | Session list, log session entry points |
| **Log session** → payment → add exercise → **close case** | Full write spine + read-only after close |
| **Reopen case** | Case actions → Reopen → New Session returns |
| Session payment quick-entry | Paid badge after record (physio panel) |
| Closed case | Read-only chrome (no write controls) |
| Medical history tabs | Chronic on load; allergy mounts on first open (B1) |
| **Subjective + MH CRUD** | Subjective Overview/Dymographic tabs; seeded chronic row edit → Save/Cancel chrome |
| **Case documents** | Documents page + case-detail Upload doc modal (cancel) |
| **Templates fill** | Assign modal + Fill modal for assigned assessment entry |
| **Pain map** | Empty + populated thumbnail → Pain Map modal |
| **Discharge summary** | Edit on open case; card on closed case with summary |
| **Export PDF** | Profile Export record modal; case actions Export case control |

Feature keeps Action/IDOR edges; Browser owns Alpine/modal click paths for the spine.

### Phase 5 — appointments

Highest flake risk (FullCalendar).

| Journey | E2E |
|---------|-----|
| Calendar loads | Month/week events or empty |
| Open appointment detail | Modal/drawer |
| Day session Paid / Not paid | Same finance rule as patient case detail |
| Book from patient profile | Modal opens, saves, event appears |
| Complete / Cancel from detail | Busy-button status change |
| **Drag / resize** | Week view editable FC event + resize handle (handlers covered in Feature) |

Feature: Action/IDOR + calendar range; Browser owns open-detail + complete/cancel + drag/resize chrome.

### Phase 6 — physio library / finance / analytics

| Area | Smoke E2E |
|------|-----------|
| Exercises library | Grid + open details |
| Templates list + preview | Page + preview chrome |
| Income statement | Table + **Quick Entry create income row** |
| Analysis | Period pills (Pattern C); **Inactive patients** flagged list / empty state |
| Settings | Tabs + **save profile** |
| Notifications | Open detail + **mark all as read** |

Feature keeps txn/category/IDOR Actions; Browser owns Alpine Quick Entry / settings save / notif confirm.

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

Skip: retired observability iframe, Whish checkout against production, GPG backup download.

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

## Feature UI shrink (1A / 1B)

| Wave | Scope | Status |
|------|--------|--------|
| **1A** | Fat Physio Filament assertSee / alpine chrome after Browser spine owns the path | Done with Phase 4–6 Browser coverage |
| **1B** | Same class of tests under `tests/Feature/Filament/Admin/*` and `tests/Feature/Filament/Patient/*` after Admin/Patient Browser smoke exists | Started: trim mount/label chrome where Phase 7–8 smoke covers the surface; keep billing/authz/hard-delete/IDOR |

**1B candidates (chrome only):** Admin dashboard/analytics empty-state label matrices, TherapistDetails WhatsApp card render-only, exercise details timestamp/shell assertSees, Patient panel empty-state / badge-label matrices already covered by Browser. Do not delete Domain/Unit or finance IDOR Feature suites.

## QA docs to mine later (not a substitute for this map)

- `docs/[10]TheraLink-QA-docs/Admin/*`
- `docs/[04] Main/TheraLink-Project-Flows.md`
- `docs/[08] Sweid/[07] Project_flow/`
