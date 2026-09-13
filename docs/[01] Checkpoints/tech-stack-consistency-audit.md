# TheraLink — Tech Stack Consistency & Responsibility Audit

**Date:** 2026-09-12 (rescanned after checkpoint close-out)  
**Type:** Audit + remediation tracker (✅ = verified done in codebase / closed track)  
**Scope:** Full application — Laravel domain layer, Filament panels (Admin / Physio / Patient / Public), Livewire, Blade/CSS/JS, security, performance, UI  
**Method:** Static codebase scan vs project rules + checkpoint plan status (`wc -l`, `rg`, folder inventory, Gate registrations)

**Tracks:** `✅dead-weight/` Phases 0–8 ✅ · `✅forms/` Phases 0–8 ✅ · `✅domain-structure/` Phases 0–8 ✅ · `✅Cross-domain coupling/` Phases 0–9 ✅ · `filament pages/` Phases 0–7 ✅ (8–9 open; 10 optional) · `model-helpers/` Phases 1–3 ✅

---

## Executive summary

TheraLink has a **real DDD backend** (Actions, DTOs, Services, repository interfaces, custom RBAC, clinical encryption, LogBull). Starter-kit dead weight, Pattern A modal shells, Chart/icon/badge consistency, Policy folders, and **cross-domain command coupling** are cleaned. Remaining drain is mainly **fat Filament pages** (Phases 8–9 still open), **ValueObjects absence**, and a few security mismatches vs rule text.

| Area | Verdict |
|------|---------|
| Domain Actions / Repositories | ✅ Action signatures aligned to pragmatic rule; ValueObjects still absent |
| Filament Pages | Thinned; Phases 0–7 extracted (patients, subjective, appointments, TherapistDetails, income statement, case/session, medical history); 8–9 open |
| Models / Observers | ✅ **Program complete (Phases 1–6):** Models contain only fillable/casts/relations/scopes; Observers zero business logic; guarded by `ModelResponsibilityGuardTest` & `ObserverArchitectureGuardTest` |
| UI patterns | ✅ Pattern A modals; ✅ charts/icons/badges/auth; ✅ inline styles guarded; quiet `wire:loading` |
| Charts | ✅ Chart.js product + rules |
| Policies | ✅ `Policies/` on every domain with Models; domain-structure Phase 7 authorize sweep done; fat-pages Phase 9 hardening still open |
| Security | Foundations good; PainPoint still unencrypted; ✅ Public ID rule aligned to EncryptedId |
| Performance | `getVisitNumber` & notification/portal N+1s addressed; direct model queries moved to repositories; fat pages / bundle weight remain |
| Dead / leftover stack | ✅ Cleared (dead-weight Phases 0–8) |
| Cross-domain | ✅ Program complete (Events + ports + accepted orchestrators; fail-on-new allowlist) |

---

## 1. Declared tech stack (inventory)

| Layer | What is installed / used |
|-------|---------------------------|
| PHP | `^8.2` |
| Laravel | 12.x |
| Filament | 4.x (`filament/filament ~4.0`) |
| Livewire | 3.x (via Filament) |
| Volt | ✅ **Removed** (dead-weight Phase 3) |
| Flux | ✅ **Removed** (dead-weight Phases 1+5); panels use `filament-panel.css` |
| Auth | Fortify + `app/Core/Auth/` |
| RBAC | Custom `UserRole` enum + panel middleware + Gate policies (**no** Spatie Permission / Shield) |
| Frontend build | Vite 7, Tailwind CSS 4, Axios, FullCalendar 6 |
| Charts (actual) | ✅ **Chart.js 4.4.1** (`config/vendor-assets.php` + `<x-chart-js-script />`) |
| Charts (rules) | ✅ Same — Chart.js; ApexCharts not installed |
| PDF / Excel | DomPDF, Maatwebsite Excel |
| Queue / Redis | predis |
| WhatsApp | Twilio SDK |
| Observability | LogBull + `UncaughtExceptionReporter` |
| UI kits in tree | laralcn (sidebar shells), SurveyJS (clinical); ✅ blatui package eliminated |

**Composer identity:** ✅ `name: theralink/theralink`

---

## 2. How responsibilities should be distributed

### Laravel vs Livewire vs Filament (target model for TheraLink)

This is the intended split for **this** stack. Drift from this table is the root of most consistency problems below.

| Layer | Owns | Must not own |
|-------|------|----------------|
| **Laravel (Domain + Core)** | Business rules, Actions (`execute` / `__invoke`), readonly DTOs, ValueObjects, Services, repository interfaces + implementations, Events/Listeners (cross-domain), Policies, encryption/casts, queues/jobs, mail/PDF generation jobs, Fortify/Core auth plumbing, middleware guards | HTML structure, Alpine open/close flags, chart drawing, modal CSS, “how the button looks while loading” |
| **Filament** | Panel shell (Admin / Physio / Patient / Public): auth gates into panels, navigation, theming tokens, page registration, SPA mode where enabled | Domain rules, raw Eloquent queries for business workflows, multi-thousand-line orchestration, competing form systems |
| **Filament Page (thin)** | Wire up UI → validate → map DTO → call Action; flash/notify; open/close modals via Livewire state; authorize before work | Calculations, visit-number queries, subscription quota math, report assembly, cross-domain service orchestration |
| **Livewire (nested components)** | Reusable interactive islands that are too heavy for a single page method (e.g. session panel) — still thin: validate + Action | Duplicate domain logic already living in Actions |
| **Blade + Alpine (Pattern A)** | Markup, `tm-*` modal shell, Alpine **open/close only**, client-side gate validators when needed | Persistence, authorization, clinical business rules |
| **HTTP Controllers** | Public site, webhooks (e.g. Whish), file/export **download** endpoints, narrow JSON APIs for islands | Primary CRUD for panel workflows (that belongs on Filament Pages → Actions) |
| **Models** | `fillable`, `casts`, relations, scopes only | Role assignment workflows, display formatting for inbox, clinical algorithms |

**Happy path for any create/edit:**

```
User input → Filament Page / Livewire (validate + authorize)
         → readonly DTO
         → Action::execute()
         → Service / Repository
         → DB
         → Domain Event (end of Action) for cross-domain side effects
```

**Rule of thumb:** If a concern changes when the UI is replaced (Blade → another UI), it belongs in Livewire/Filament/Blade. If a concern stays the same when the UI is replaced, it belongs in Laravel Domain.

---

## 3. Architecture & DDD consistency

### 3.1 What is working

- 22 domains under `app/Domains/` with Actions, DTOs, Services, repositories + interfaces.
- ✅ Custom RBAC aligned with rules (`UserRole`, panel middleware, `Gate::policy()` — **26** registrations).
- Clinical encryption present on many Patient / Injury / FormAnswer / session note fields.
- LogBull uncaught exception reporting wired in `bootstrap/app.php`.
- ✅ Pattern A (`x-form-modal` + `form-modal.css`) dominant (forms Phases 0–8).
- ✅ `DTO/` folder only (no `DTOs/`); domain validation bags named `*Rules`.
- ✅ Architecture Pest: `tests/Unit/Architecture/DomainStructureGuardTest.php` (+ cross-domain import guard).

### 3.2 Broken / inconsistent vs project rules

| Rule | Reality | Severity |
|------|---------|----------|
| Thin Filament Pages | Still large (e.g. Appointments 1858, MedicalHistory 1665); Phases 0–7 extracted flows | Critical (partial) |
| Filament Resources + Widgets | ✅ **0 Resources/Widgets by design**; empty discovery removed | Closed (no Resource rewrite) |
| ValueObjects | **0** ValueObject classes | Medium |
| Actions accept DTOs only | ✅ **Standardized pragmatic rule:** Multi-field mutations require DTOs; simple single-entity ops (deletes/toggles/direct models) allow primitives/models | Closed (rule aligned) |
| Cross-domain via Events only | ✅ Program complete (Phases 0–9): side-effects converted to Events, capability/activation ports wired, provisioning & export/briefing orchestrators documented, unused events/DTOs purged, fail-on-new architecture test active | Closed |
| Models: fillable/casts/relations/scopes only | ✅ **Program complete (Phases 1–6):** `Notification` presentation extracted to `NotificationPresenter`; `User` activation/password queries to `UserAccountStatusService`; `User::assignRole` to `AssignUserRoleAction`; `fullName`/`initials` to `UserNamePresenter` & `PatientPresenter`; `Patient::is_active` query accessor to `IPatientRepository::hasActiveInjury` & `PatientPresenter::hasActiveCase`; `age`/`phone` to `PatientPresenter`; `reminderDisplayName` to `TherapistProfilePresenter`. Guarded by fail-on-new `ModelResponsibilityGuardTest`. | Closed |
| No business logic in Observers | ✅ **Audited & hardened:** All 5 observers (`UserObserver`, `WorkoutSessionAnalyticsObserver`, `AppointmentScheduleAnalyticsObserver`, `InjuryAnalyticsObserver`, `PatientAnalyticsObserver`) are `final`, contain zero business logic or domain mutations, and perform strictly technical derived search indexing (`phone_normalized`, `name_metaphone`) or infrastructure cache busting (`bustAnalyticsCache`). Guarded by `ObserverArchitectureGuardTest`. | Closed |
| UUIDs for public IDs | ✅ **Aligned to EncryptedId:** System uses compact BigInt PKs for database performance and encrypts public parameters via `EncryptedId` (AES-256 + HMAC tamper-proofing). Architecture rule in `.cursor/rules/theralink-ddd-laravel-architecture.mdc` updated to match. | Closed |

### 3.3 Fat presentation layer (top offenders)

Thinned systematically; Phases 0–7 complete. Fat-pages track **Phases 0–7 ✅** (shared patient create, subjective handoff, appointments visit/stats/calendar, TherapistDetails, income statement, case/session guards & pain query, medical history rule bags & pagination dedup). **Phases 8–9 open** (settings coalesce, policy hardening). Phase 10 optional UI split.

| File | LOC (rescanned) | Notes |
|------|-----------------|-------|
| `Appointments.php` | 1858 | Phase 3 ✅ — visit # / stats / calendar → repo+query |
| `PatientMedicalHistory.php` | 1665 | Phase 7 ✅ — rule bags extracted; pagination dedup via `SectionPaginationHelper` |
| `TherapistDetails.php` | 1647 | Phase 4 ✅ — read-model + plan orchestration extracted |
| `PatientsList.php` | 1528 | Phase 1 ✅ — shared create/duplicate |
| `Settings.php` | 1418 | Fat-pages Phase 8 open |
| `ManagesPatientSubjectiveSections.php` | 1364 | Phase 2 ✅ — identity/handoff Action |
| `PatientCaseDetail.php` | 1246 | Phase 6 ✅ — `PhysioCaseSessionGuard`, `CaseUpdateDataBuilder`, pain chart query, close/reopen policies |
| `IncomeStatement.php` | 1191 | Phase 5 ✅ — period report Query + resolvers; charts/modals remain |
| `Admin/Patients.php` | 1048 | Phase 1 ✅ — shared create/duplicate |
| `CaseSessionPanel.php` | 949 | Phase 6 ✅ — exercise path thinned, shared guards wired |

**Effect:** Substantial extraction into domain queries, Actions, and rule bags. Top-10 sum **13914** (down −687 LOC from Phase 0 baseline of **14601**).

### 3.4 Cross-domain coupling

✅ **Cross-domain decoupling program complete (Phases 0–9 ✅)** — see `docs/[01] Checkpoints/✅Cross-domain coupling/[01] phased-decoupling-plan.md`.

- **Command / side-effect coupling:** Completely removed or converted to Domain Events + Listeners (patient create limits & link notify, case-close report email, therapist reminder timing re-arm).
- **Capability & activation ports:** Synchronous interfaces (`IFeatureAccessService`, `IAccountActivationService`, `TherapistSubscriptionGuard`).
- **Accepted orchestrators (do not Event):** Provisioning (`CreateTherapistWithSubscriptionAction`), daily briefing (`GetDailyBriefingAction`), and exports (`GeneratePhysioExportAction`, `GenerateTherapistExportAction`).
- **Hygiene & guardrails:** Unused events/DTOs purged, fail-on-new architecture test active with frozen allowlist (`tests/Unit/Architecture/CrossDomainImportTest.php`).

### 3.5 Naming / structure drift inside Domains

- ✅ `DTO/` only (no `DTOs/` directories).
- ✅ Domain rule bags `*Rules` under `Requests/` (no Domain `*Request.php`).
- ✅ Policies on every domain that owns Models; no-model domains classified (middleware / Gate).
- ✅ Domain-structure Phases 0–8 closed (grammar in `.cursor/rules/theralink-ddd-laravel-architecture.mdc`).

---

## 4. Competing implementations of the same concern

### 4.1 Forms & modals ✅

| Pattern | Where | Status |
|---------|-------|--------|
| **Pattern A** — Alpine + `x-form-modal` / `x-confirm-modal` + `tm-*` | Admin/Physio create/edit/confirm/view | ✅ Standard — forms Phases 0–8 |
| Alpine draft edit variants | Admin Exercises, SubscriptionPlans | Documented Pattern A variants |
| Domain `*Rules` bags | `app/Domains/*/Requests` | ✅ Shared with Livewire validate |
| Filament native Forms / Resources | Unused under `app/Filament` | Intentional product choice |

`plan-modal.css` deleted. Specialized bodies (SurveyJS / pain-map) sit inside Pattern A chrome.

### 4.2 Tables

- Custom Blade tables everywhere.
- Nested Filament Livewire table components for some Admin bits.
- **No** Filament Resource tables (intentional).

### 4.3 Charts ✅

- Chart.js 4.4.1 + `<x-chart-js-script />` on product pages.
- Rules aligned; ApexCharts orphan JS gone.

### 4.4 Icons ✅

- Heroicons-only product path; Tabler webfont load removed.

### 4.5 Loading UX ✅ (hotspots)

- Kit frozen (`theralink-loading-pattern.mdc`).
- Hotspots on busy-button; residual raw `wire:loading` on quieter pages accepted until touched (**27** product views still mention it).

### 4.6 Auth UI ✅

- Fortify + Core Auth + `resources/views/auth/*` + `login.css`.
- Flux/Livewire starter auth removed.

### 4.7 Notifications chrome ✅

- Shared notifications page + one laralcn badge Blade each (`NotificationBadge` / `ContactSubmissionBadge`).

### 4.8 Exercise library APIs ✅

- Shared JSON controllers + panel-scoped Actions; role-separated routes kept for middleware.

### 4.9 Shell / design systems in one app

Filament tokens + laralcn sidebars + `tm-*` form-modal + SurveyJS + per-page CSS under `public/css/filament/`.  
✅ `ui.theralink-backup` and `blatui` eliminated in favor of native `<x-ui.comparison-table>`.

---

## 5. Performance — draining or risky patterns

| Issue | Evidence | Impact |
|-------|----------|--------|
| Per-row visit number | ✅ Moved to `IAppointmentRepository::visitNumberFor` / `visitNumbersFor` (fat-pages Phase 3) | Was N+1; addressed |
| Fat Livewire pages | Top pages still ~0.9k–1.9k LOC | Slow hydrate, hard diffs |
| Heavy client bundles | FullCalendar / Chart.js / SurveyJS | First-load / route weight |
| Uneven eager loading & direct queries | ✅ Addressed: Notifications eager loads `fromUser`; patient table portal badges use fast claim check; session ordinals sorted in-memory; CaseDetail session payments batched; direct queries in `PatientDetail`, `Therapists`, `TherapistDetails`, `Notifications`, `IncomeStatement`, `Storage`, `PatientProfile`, and `PlanDetails` encapsulated into repositories/services | N+1 and presentation queries eliminated |
| Orphaned JS on disk | ✅ `_orphaned/` deleted | — |
| Caching (positive) | Admin dashboard/billing, analytics cache bust, physio caches | Do not regress |
| Exports | Mostly queued via jobs | Worker vs request cost |

---

## 6. Security — gaps and inconsistencies

### 6.1 Policy coverage ✅ (folders)

**Have `Policies/` (domains with Models):** Appointments, Contact, Exercises, Exports, Finance, Injuries, Notifications, PatientPortal, Patients, Sessions, Settings, Storage, Subscriptions, Templates, Therapists, Users, WaitingList.

**Shared-kernel policies (not a domain):** `App\Core\Audit` — `AuditLogPolicy`, `SystemErrorPolicy` (relocated from former `SystemLoggings` domain).

**No Models (middleware / Gate — intentional):** AdminAnalytics, Analytics, Automation, Backups.

✅ Domain-structure Waves A–C + Phase 7 authorize sweep — including Admin Patient (`create` / `link` / `unlink` / `forceDelete`) and Patient-portal Profile (`update` / `updatePassword`). `PatientPolicy` / `TemplatePolicy` / `UserPolicy` redesigned; `AddonCatalogPolicy` added. See `[03] phase-7-authorize-sweep.md`.

**Risk remaining:** fat-pages Phase 9 hardening on remaining fat surfaces (case/session, medical history, settings); EncryptedId ≠ authorization.

### 6.2 Medical data encryption

- Strong on many clinical columns.
- **Gap:** `PainPoint` `x`, `y`, `severity` still unencrypted (`decimal` casts only).

### 6.3 Identifiers ✅

- **Architecture standard:** Compact integer PKs internally with `EncryptedId` (`App\Core\Support\EncryptedId`) across all public URLs, Livewire components, and query parameters. Architecture rule text in `.cursor/rules/theralink-ddd-laravel-architecture.mdc` updated to codify this standard.
- **Authorization invariant:** `EncryptedId` prevents enumeration/tampering but does not replace authorization; Policies and therapist tenant scoping must always be enforced alongside decryption.

### 6.4 Mass assignment ✅ (pattern)

- `User::$fillable` excludes `role` (controlled `forceFill` encapsulated in `AssignUserRoleAction`).

### 6.5 Uploads ✅

- Standardized system-wide to **20 MB** (`max:20480` / `20_971_520` bytes, `upload_max_filesize = 20M`) across `DocumentUploadValidator`, Livewire config, Physio/Admin forms, and UI hints.

### 6.6 Secrets / ops

- Host-local `.env.production` risk if present outside secret store.
- ✅ CSP middleware + nonce bootstrap.
- ✅ Log redaction / LogBull path.

---

## 7. UI consistency

| Problem | Evidence |
|---------|----------|
| Multiple visual systems | Filament + laralcn + tm-modals + SurveyJS (✅ blatui eliminated: comparison table converted to native `<x-ui.comparison-table>`, package uninstalled) |
| Inline `style=""` | ✅ **Resolved / Guarded** (Program complete across Phases 1–7; 38 actionable UI views converted to Tailwind/tokens; DomPDF exports [12 views] & transactional emails [1 view] formally exempt due to rendering engine requirements; guarded by `tests/Unit/Architecture/InlineStylesGuardTest.php`) |
| Loading residual | ✅ Hotspots done; quiet `wire:loading` until page touch (27 views) |
| Icons | ✅ Heroicons only |
| Charts vs rules | ✅ Chart.js |
| Empty states | ✅ `<x-ui.empty-state>` + `shared/empty-state.css`; migrated; guarded by `EmptyStateComponentGuardTest` |
| Backup UI | ✅ Removed |
| Panel brand colors | Admin `#3E6AB3`, Physio `#4CAF93`, Patient sky — consistent where applied |

### 7.1 Formal Engine Exemptions (DomPDF & Transactional HTML Emails)

**Status:** ✅ Intentional engine contract — see [`docs/[01] Checkpoints/dompdf-email-exemptions/[01] policy.md`](dompdf-email-exemptions/[01]%20policy.md). Not open UI cleanup.

- **DomPDF templates (`resources/views/exports/` + `appointments/*-print`):** DomPDF requires inline/`<style>` CSS and table layout; Tailwind v4 / linked CSS break PDF generation. Export chrome shares `exports/partials/` kit ([style kit](dompdf-email-exemptions/[02]%20export-style-kit.md)); appointment print keeps its own CSS + `pdf-header`.
- **Transactional HTML emails (`resources/views/mail/`):** Major clients strip external CSS; inline styles stay. Branded contact mail is not merged into DomPDF tokens.
- **Dynamic runtime attributes (core UI):** percentage bars (`width: {{ }}`), Alpine `x-cloak` (`display: none`), layout CSS variables (`--sidebar-width`) remain allowlisted.
- **Guard:** [`tests/Unit/Architecture/InlineStylesGuardTest.php`](../../tests/Unit/Architecture/InlineStylesGuardTest.php) fails CI on new raw inline styles in non-exempt views.

---

## 8. Dead weight, leftovers, half-migrations ✅

**Remediation:** `docs/[01] Checkpoints/✅dead-weight/` — Phases 0–8 complete.

| Item | Status |
|------|--------|
| `livewire/volt` + provider | ✅ |
| `livewire/flux` | ✅ |
| Composer starter name | ✅ `theralink/theralink` |
| Empty Resources/Widgets discovery | ✅ |
| ApexCharts orphan JS + rules | ✅ |
| `_orphaned/` JS | ✅ |
| Duplicate badge Blades | ✅ |
| plan-modal CSS + Pattern A pages | ✅ |
| Domain FormRequests naming + shared bags | ✅ |
| `ui.theralink-backup` | ✅ |

---

## 9. Responsibility confusion matrix (as built today)

| Concern | Where it currently lives | Where it should live |
|---------|--------------------------|----------------------|
| Patient create/edit | ✅ Actions extracted; pages still fat (UI) | Keep Actions; continue thinning Page |
| Appointments / visit numbers | ✅ Repository visit APIs + stats/calendar queries; page still fat | Keep repo/query; continue thinning page |
| Income statement assembly | ✅ `GetIncomeStatementPeriodReportQuery` + period resolvers; page still large (charts/modals) | Keep Query |
| Medical history / subjective | ✅ Subjective identity (Phase 2); medical history rules & pagination extracted (Phase 7) | Keep rule bags & helpers |
| Case / session panel | ✅ Shared `PhysioCaseSessionGuard` + `CaseUpdateDataBuilder` + `GetCasePainChartQuery` + close/reopen policies (Phase 6) | Keep domain extractions |
| Notification presentation | ✅ Extracted to `NotificationPresenter` (Model helpers Phase 1) | Keep Presenter |
| User account activation queries | ✅ Extracted to `UserAccountStatusService` (Model helpers Phase 2) | Keep Service |
| User role mutation | ✅ Extracted to `AssignUserRoleAction` (Model helpers Phase 3) | Keep Action |
| Settings location / reminders | Still in Page | Upsert / atomic Actions (Phase 8) |
| Exports generate | ✅ Jobs + Exports orchestrator | Keep |
| Export download | ✅ HTTP Controllers | Keep |
| Exercise JSON islands | ✅ Shared controllers + Actions | Keep |
| Notifications UI | ✅ Shared page + laralcn badges | Keep |
| Auth | ✅ Fortify/Core + `auth/*` + `login.css` | Keep |
| Charts | ✅ Chart.js in Blade | Domain supplies series data |
| Authorization | ✅ Policies exist + Phase 7 sweep; Phase 9 fat-page hardening open | `$this->authorize` on remaining mutations |

---

## 10. Topic checklist — problems only

Use as backlog. **`[x]` / ✅ = verified done.** Unchecked = still open.

### Stack consistency
- [x] Charts: Chart.js product + rules (§4.3) ✅  
- [x] Custom Pages (not Filament Resources) — intentional; empty discovery removed ✅  
- [x] Volt removed ✅  
- [x] Flux removed; panels on `filament-panel.css` ✅  
- [x] Composer identity `theralink/theralink` ✅  

### Layering / DDD
- [ ] Fat Filament Pages & Concerns (fat-pages Phases 0–7 ✅; **8–9 open** — settings coalesce, policy hardening)  
- [x] Cross-domain Events + ports + accepted orchestrators (Phases 0–9) ✅  
- [x] Action signatures: pragmatic multi-field DTO rule aligned ✅  
- [ ] Zero ValueObjects  
- [x] Model helpers extracted (model-helpers Phases 1–6 complete ✅: `NotificationPresenter`, `UserAccountStatusService`, `AssignUserRoleAction`, `UserNamePresenter`, `PatientPresenter`, `TherapistProfilePresenter`; guarded by `ModelResponsibilityGuardTest`)  
- [x] `DTO` vs `DTOs` naming ✅  
- [x] Domain FormRequests → `*Rules` + shared bags ✅  

### Forms / UI integration
- [x] Pattern A vs plan-modal legacy ✅  
- [x] Loading hotspots → busy-button ✅  
- [x] Heroicons vs Tabler ✅  
- [x] Empty states → `<x-ui.empty-state>` + shared CSS; guarded by `EmptyStateComponentGuardTest` ✅  
- [x] Inline styles (Phases 1–7 complete ✅: 38 actionable views converted to Tailwind/tokens; DomPDF/mail formally exempt; guarded by `InlineStylesGuardTest`)  
- [x] Duplicate notification/contact badges ✅  
- [x] Abandoned `ui.theralink-backup` ✅  

### Performance
- [x] `getVisitNumber` per-row query → repository ✅  
- [x] Eager loading & direct model queries encapsulated into repositories/services (Notification `fromUser`, portal status badges, session ordinals, CaseDetail payment flags, presentation direct queries) ✅  
- [ ] Oversized Livewire page state  
- [ ] Heavy FullCalendar / Chart.js / SurveyJS route weight  
- [x] Orphaned JS tree ✅  

### Security
- [x] Policy folders on domains with Models ✅  
- [x] Domain-structure Phase 7 authorize sweep (Admin Patient + portal Profile wired) ✅  
- [ ] Fat-pages Phase 9 authorize hardening on remaining fat surfaces  
- [ ] PainPoint fields unencrypted  
- [ ] EncryptedId without Policy ≠ authorization (education / remaining wiring)  
- [x] Upload size policy clarity (standardized to 20MB) ✅  

### Dead code
- [x] Flux starter auth removed ✅  
- [x] Dead-weight Phases 0–8 complete ✅  

---

## 11. Bottom line

**Starter-kit / forms-shell / naming / Policy-folder / chart-icon-badge / cross-domain command coupling / inline-styles debt is cleared.**  
**Fat-page extraction is well advanced (Phases 0–7 ✅); remaining phases: Settings coalesce (Phase 8) and authorize hardening (Phase 9).** Model helpers cleanup is complete across all 6 phases (Phases 1–6 ✅: `NotificationPresenter`, `UserAccountStatusService`, `AssignUserRoleAction`, `UserNamePresenter`, `PatientPresenter`, `TherapistProfilePresenter`; guarded by `ModelResponsibilityGuardTest`). Inline styles cleanup is complete across all 7 phases (Phases 1–7 ✅: 38 actionable views converted to Tailwind utilities and design tokens; DomPDF exports & transactional mail formally exempt; guarded by `InlineStylesGuardTest`).  
**Remaining opportunities:** Settings coalesce (Phase 8), authorize hardening (Phase 9), PainPoint encryption, and ValueObjects (optional).

---

*End of audit report. ✅ = verified done on rescan.*
