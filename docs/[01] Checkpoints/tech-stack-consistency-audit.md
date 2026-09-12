# TheraLink — Tech Stack Consistency & Responsibility Audit

**Date:** 2026-09-12 (rescanned after checkpoint agents)  
**Type:** Audit + remediation tracker (✅ = verified done in codebase / closed track)  
**Scope:** Full application — Laravel domain layer, Filament panels (Admin / Physio / Patient / Public), Livewire, Blade/CSS/JS, security, performance, UI  
**Method:** Static codebase scan vs project rules + checkpoint plan status

**Tracks:** `dead-weight/` ✅ · `forms/` ✅ · `domain-structure/` Phases 0–7 ✅ (Phase 8 docs pending) · `Cross-domain coupling/` Phases 0–7 ✅ (8–9 open) · `filament pages/` Phases 0–4 ✅ (5–9 open)

---

## Executive summary

TheraLink has a **real DDD backend** (Actions, DTOs, Services, repository interfaces, custom RBAC, clinical encryption, LogBull). Starter-kit dead weight, Pattern A modal shells, Chart/icon/badge consistency, and Policy folders on model-owning domains are largely cleaned. Remaining drain is mainly **fat Filament pages** (partially extracted), **ValueObjects absence**, and **cross-domain read orchestrators** still documented as allowed.

| Area | Verdict |
|------|---------|
| Domain Actions / Repositories | ✅ Action signatures aligned to pragmatic rule; ValueObjects still absent |
| Filament Pages | Still fat; Phases 0–4 extracted (patients, subjective, appointments, TherapistDetails) |
| UI patterns | ✅ Pattern A modals; ✅ charts/icons/badges/auth; residual inline styles + quiet `wire:loading` |
| Charts | ✅ Chart.js product + rules |
| Policies | ✅ `Policies/` on every domain with Models; authorize sweep mostly done (ticketed gaps remain) |
| Security | Foundations good; PainPoint still unencrypted; UUID rule mismatch remains |
| Performance | `getVisitNumber` N+1 addressed via repository; fat pages / bundle weight remain |
| Dead / leftover stack | ✅ Cleared (dead-weight Phases 0–8) |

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
| UI kits in tree | laralcn (sidebar shells), blatui, SurveyJS |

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
- ✅ Custom RBAC aligned with rules (`UserRole`, panel middleware, `Gate::policy()` — ~25 registrations).
- Clinical encryption present on many Patient / Injury / FormAnswer / session note fields.
- LogBull uncaught exception reporting wired in `bootstrap/app.php`.
- ✅ Pattern A (`x-form-modal` + `form-modal.css`) dominant (forms Phases 0–8).
- ✅ `DTO/` folder only (no `DTOs/`); domain validation bags named `*Rules`.
- ✅ Architecture Pest: `tests/Unit/Architecture/DomainStructureGuardTest.php` (+ cross-domain import guard).

### 3.2 Broken / inconsistent vs project rules

| Rule | Reality | Severity |
|------|---------|----------|
| Thin Filament Pages | Still large (e.g. Appointments ~1858, MedicalHistory ~1782); Phases 0–4 extracted some flows | Critical (partial) |
| Filament Resources + Widgets | ✅ **0 Resources/Widgets by design**; empty discovery removed | Closed (no Resource rewrite) |
| ValueObjects | **0** ValueObject classes | Medium |
| Actions accept DTOs only | ✅ **Standardized pragmatic rule:** Multi-field mutations require DTOs; simple single-entity ops (deletes/toggles/direct models) allow primitives/models | Closed (rule aligned) |
| Cross-domain via Events only | ✅ Program complete (Phases 0–9): side-effects converted to Events, capability/activation ports wired, provisioning & export/briefing orchestrators documented, unused events/DTOs purged, fail-on-new architecture test active | Closed |
| Models: fillable/casts/relations/scopes only | `User` / Notification helpers still present | Medium |
| No business logic in Observers | `UserObserver` phone/metaphone; Analytics cache-bust | Medium |
| UUIDs for public IDs | Integer PKs + `EncryptedId` — intentional product choice vs rule text | Medium (doc/rule mismatch) |

### 3.3 Fat presentation layer (top offenders)

Still large; **not** fully remediated. Fat-pages track **Phases 0–4 ✅** (shared patient create, subjective handoff, appointments visit numbers, TherapistDetails). Phases 5–9 open (income, case/session, medical history, settings, policy hardening).

| File | ~LOC (rescanned) | Notes |
|------|------------------|-------|
| `Appointments.php` | ~1858 | Visit number → repository; page still large |
| `PatientMedicalHistory.php` | ~1782 | Forms Phase 6 thinned some form paths; fat-pages Phase 7 open |
| `TherapistDetails.php` | ~1639 | Phase 4 extraction done; still large |
| `PatientsList.php` | ~1528 | Phase 1 shared create; still large |
| `IncomeStatement.php` | ~1191 | Fat-pages Phase 5 not started |
| `CaseSessionPanel.php` | ~949 | Forms Phase 6 exercise path thinned; fat-pages Phase 6 open |

**Effect:** Still hard to test/reuse on remaining fat surfaces; Livewire payloads large.

### 3.4 Cross-domain coupling

✅ **Cross-domain decoupling program complete (Phases 0–9 ✅)** — see `docs/[01] Checkpoints/Cross-domain coupling/[01] phased-decoupling-plan.md`.

- **Command / side-effect coupling:** Completely removed or converted to Domain Events + Listeners (patient create limits & link notify, case-close report email, therapist reminder timing re-arm).
- **Capability & activation ports:** Synchronous interfaces (`IFeatureAccessService`, `IAccountActivationService`, `TherapistSubscriptionGuard`).
- **Accepted orchestrators:** Provisioning (`CreateTherapistWithSubscriptionAction`), daily briefing (`GetDailyBriefingAction`), and exports (`GeneratePhysioExportAction`, `GenerateTherapistExportAction`).
- **Hygiene & guardrails:** Unused events/DTOs purged, fail-on-new architecture test active with frozen allowlist (`tests/Unit/Architecture/CrossDomainImportTest.php`).

### 3.5 Naming / structure drift inside Domains

- ✅ `DTO/` only (no `DTOs/` directories).
- ✅ Domain rule bags `*Rules` under `Requests/` (no Domain `*Request.php`).
- ✅ Policies on every domain that owns Models; no-model domains classified (middleware / Gate).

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
- Hotspots on busy-button; residual raw `wire:loading` on quieter pages accepted until touched (~27 views still mention it).

### 4.6 Auth UI ✅

- Fortify + Core Auth + `resources/views/auth/*` + `login.css`.
- Flux/Livewire starter auth removed.

### 4.7 Notifications chrome ✅

- Shared notifications page + one laralcn badge Blade each (`NotificationBadge` / `ContactSubmissionBadge`).

### 4.8 Exercise library APIs ✅

- Shared JSON controllers + panel-scoped Actions; role-separated routes kept for middleware.

### 4.9 Shell / design systems in one app

Filament tokens + laralcn sidebars + `tm-*` form-modal + blatui + SurveyJS + per-page CSS under `public/css/filament/`.  
✅ `ui.theralink-backup` removed.

---

## 5. Performance — draining or risky patterns

| Issue | Evidence | Impact |
|-------|----------|--------|
| Per-row visit number | ✅ Moved to `IAppointmentRepository::visitNumberFor` / `visitNumbersFor` (fat-pages Phase 3) | Was N+1; addressed |
| Fat Livewire pages | Top pages still ~0.9k–1.9k LOC | Slow hydrate, hard diffs |
| Heavy client bundles | FullCalendar / Chart.js / SurveyJS | First-load / route weight |
| Uneven eager loading | Some pages still query models directly | Intermittent N+1 |
| Orphaned JS on disk | ✅ `_orphaned/` deleted | — |
| Caching (positive) | Admin dashboard/billing, analytics cache bust, physio caches | Do not regress |
| Exports | Mostly queued via jobs | Worker vs request cost |

---

## 6. Security — gaps and inconsistencies

### 6.1 Policy coverage ✅ (folders)

**Have `Policies/` (all domains with Models):** Appointments, Contact, Exercises, Exports, Finance, Injuries, Notifications, PatientPortal, Patients, Sessions, Settings, Storage, Subscriptions, System_Loggings, Templates, Therapists, Users, WaitingList.

**No Models (middleware / Gate — intentional):** AdminAnalytics, Analytics, Automation, Backups.

✅ Domain-structure Waves A–C + Phase 7 authorize sweep. Some Admin Patient / Patient-portal Profile authorizes **ticketed** (need Policy ability redesign) — not a missing folder.

**Risk remaining:** any Page that still skips `$this->authorize` on a mutation (ticketed gaps), plus EncryptedId ≠ authorization.

### 6.2 Medical data encryption

- Strong on many clinical columns.
- **Gap:** `PainPoint` `x`, `y`, `severity` still unencrypted.

### 6.3 Identifiers

- Not UUIDs; `EncryptedId` / `encrypt()` — product choice vs rule text.

### 6.4 Mass assignment ✅ (pattern)

- `User::$fillable` excludes `role` (controlled `forceFill` in `assignRole`).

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
| Multiple visual systems | Filament + laralcn + tm-modals + SurveyJS + blatui |
| Inline `style=""` | ~63 Blade files (still open) |
| Loading residual | ✅ Hotspots done; quiet `wire:loading` until page touch |
| Icons | ✅ Heroicons only |
| Charts vs rules | ✅ Chart.js |
| Empty states | Ad hoc per page |
| Backup UI | ✅ Removed |
| Panel brand colors | Admin `#3E6AB3`, Physio `#4CAF93`, Patient sky — consistent where applied |

---

## 8. Dead weight, leftovers, half-migrations ✅

**Remediation:** `docs/[01] Checkpoints/dead-weight/` — Phases 0–8 complete.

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
| Patient create/edit | Partially extracted Actions; pages still fat | Thin Page → DTO → Action |
| Appointments / visit numbers | ✅ Repository visit APIs; page still fat | Keep repo; continue thinning page |
| Income statement assembly | Still largely in page | Finance Service/Action (fat-pages Phase 5) |
| Medical history / subjective | Partially thinned; still dense | Injuries/Patients Actions |
| Exports generate | ✅ Jobs + Exports orchestrator | Keep |
| Export download | ✅ HTTP Controllers | Keep |
| Exercise JSON islands | ✅ Shared controllers + Actions | Keep |
| Notifications UI | ✅ Shared page + laralcn badges | Keep |
| Auth | ✅ Fortify/Core + `auth/*` + `login.css` | Keep |
| Charts | ✅ Chart.js in Blade | Domain supplies series data |
| Authorization | ✅ Policies exist; some Page wiring ticketed | `$this->authorize` everywhere mutations run |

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
- [ ] Fat Filament Pages & Concerns (fat-pages Phases 5–9 still open; 0–4 done)  
- [ ] Cross-domain read orchestrators / Phase 8–9 hygiene (side-effect Phases 0–7 ✅ — not full checklist close)  
- [x] Action signatures: pragmatic multi-field DTO rule aligned ✅  
- [ ] Zero ValueObjects  
- [ ] Models/Observers holding non-trivial logic  
- [x] `DTO` vs `DTOs` naming ✅  
- [x] Domain FormRequests → `*Rules` + shared bags ✅  

### Forms / UI integration
- [x] Pattern A vs plan-modal legacy ✅  
- [x] Loading hotspots → busy-button ✅  
- [x] Heroicons vs Tabler ✅  
- [ ] Inline styles (~63 views)  
- [x] Duplicate notification/contact badges ✅  
- [x] Abandoned `ui.theralink-backup` ✅  

### Performance
- [x] `getVisitNumber` per-row query → repository ✅  
- [ ] Oversized Livewire page state  
- [ ] Heavy FullCalendar / Chart.js / SurveyJS route weight  
- [x] Orphaned JS tree ✅  

### Security
- [x] Policy folders on domains with Models ✅  
- [ ] Pages without consistent `authorize` (ticketed gaps remain)  
- [ ] PainPoint fields unencrypted  
- [ ] EncryptedId without Policy ≠ authorization (education / remaining wiring)  
- [x] Upload size policy clarity (standardized to 20MB) ✅  

### Dead code
- [x] Flux starter auth removed ✅  
- [x] Dead-weight Phases 0–8 complete ✅  

---

## 11. Bottom line

**Starter-kit / forms-shell / naming / Policy-folder / chart-icon-badge debt is cleared.**  
**Highest remaining leverage:** finish **fat-page extraction** (Phases 5–9), close **authorize tickets**, and optionally finish **cross-domain Phase 8–9** docs/hygiene — without eventing read orchestrators.

---

*End of audit report. ✅ = verified done on rescan.*
