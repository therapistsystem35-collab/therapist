# TheraLink — Tech Stack Consistency & Responsibility Audit

**Date:** 2026-09-12  
**Type:** Audit + remediation tracker (✅ = cleaned since audit)  
**Scope:** Full application — Laravel domain layer, Filament panels (Admin / Physio / Patient / Public), Livewire, Blade/CSS/JS, security, performance, UI  
**Method:** Static codebase scan vs project rules (DDD, Filament design, Pattern A modals)

---

## Executive summary

TheraLink has a **real DDD backend** (Actions, DTOs, Services, repository interfaces, custom RBAC, clinical encryption on many fields, LogBull). The chaos is mostly in the **presentation and integration layer**: Filament is used as a **panel host for very large Livewire pages**, not as thin Resources/Widgets. The same concerns are implemented in **multiple competing ways** (modals, charts, icons, loading, validation, auth UI). Rules describe one stack; the code is a **hybrid of the intended stack + starter-kit leftovers + half-migrated patterns**.

| Area | Verdict |
|------|---------|
| Domain Actions / Repositories | Mostly solid; uneven DTO usage and sparse Events |
| Filament Pages | Fat — primary source of inconsistency and drain |
| UI patterns | Pattern A dominant; legacy plan-modal / Flux still present |
| Charts | Chart.js in product; ApexCharts in rules / orphaned bundle |
| Policies | Partial — 12 of 22 domains lack Policies |
| Security | Good foundations; IDOR risk where policies/`authorize` missing |
| Performance | Known N+1 and fat-page issues; some caching already in place |
| Dead / leftover stack | Volt/orphans/discovery cleaned; Flux package/CSS leftovers remain (Phase 5) |

---

## 1. Declared tech stack (inventory)

| Layer | What is installed / used |
|-------|---------------------------|
| PHP | `^8.2` |
| Laravel | 12.x |
| Filament | 4.x (`filament/filament ~4.0`) |
| Livewire | 3.x (via Filament) |
| Volt | **Removed** (dead-weight Phase 3) — product never used Volt SFCs |
| Flux | Installed (`livewire/flux`) — residual starter settings/logo chrome; **auth views removed** |
| Auth | Fortify + `app/Core/Auth/` |
| RBAC | Custom `UserRole` enum + panel middleware + Gate policies (**no** Spatie Permission / Shield) |
| Frontend build | Vite 7, Tailwind CSS 4, Axios, FullCalendar 6 |
| Charts (actual) | **Chart.js 4.4.1** (`public/js/vendor/chart.js/`, Blade pages) |
| Charts (rules) | ApexCharts / `leandrocfe/filament-apex-charts` — **not in composer**; `public/js/app/components/apexcharts.js` unused by product pages |
| PDF / Excel | DomPDF, Maatwebsite Excel |
| Queue / Redis | predis |
| WhatsApp | Twilio SDK |
| Observability | LogBull + `UncaughtExceptionReporter` |
| UI kits in tree | laralcn (sidebar shells), blatui, SurveyJS |

**Composer identity:** ✅ `name: theralink/theralink` (was `laravel/livewire-starter-kit` — dead-weight Phase 2).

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

- 22 domains under `app/Domains/` with Actions (~155), DTOs, Services, repositories + interfaces.
- Custom RBAC aligned with rules (`UserRole`, panel middleware, `Gate::policy()`).
- Clinical encryption present on many Patient / Injury / FormAnswer / session note fields.
- LogBull uncaught exception reporting wired in `bootstrap/app.php`.
- Pattern A (`x-form-modal` + `form-modal.css`) is the dominant form path (~71 Blade touchpoints).

### 3.2 Broken / inconsistent vs project rules

| Rule | Reality | Severity |
|------|---------|----------|
| Thin Filament Pages | Many pages **500–1900+ LOC**; Filament PHP tree ~33k LOC | Critical |
| Filament Resources + Widgets | **0 Resources, 0 Widgets** (intentional — custom Pages); empty discovery removed (dead-weight Phase 4) | Closed for discovery; Resources rewrite still out of scope |
| ValueObjects | **0** ValueObject classes | Medium |
| Actions accept DTOs only | Mix of DTO-only, primitives-only (~40+), and DTO+model | High |
| Cross-domain via Events only | Widespread direct Service/Action imports across domains; few Actions fire events | High |
| Models: fillable/casts/relations/scopes only | `User` (~379 LOC) has role/activation helpers; Notification has display helpers | Medium |
| No business logic in Observers | `UserObserver` mutates phone/metaphone on save; Analytics observers cache-bust (acceptable-ish) | Medium |
| UUIDs for public IDs | Integer PKs + `EncryptedId` / `encrypt()` — obfuscation, not UUIDs | Medium (doc/rule mismatch) |

### 3.3 Fat presentation layer (top offenders)

| File | ~LOC | Problem |
|------|------|---------|
| `app/Filament/Physio/Pages/Appointments.php` | 1896 | Calendar + scheduling + direct `AppointmentSchedule::query()`; per-row visit number |
| `app/Filament/Admin/Pages/Therapist/TherapistDetails.php` | 1889 | Export + subscription + quota orchestration in page |
| `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php` | 1782 | Clinical workflow density in Livewire page |
| `app/Filament/Physio/Pages/PatientsList.php` | 1597 | Heavy `auth()` + list orchestration |
| `app/Filament/Physio/Pages/Settings.php` | 1396 | Settings hub in one page |
| `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php` | 1382 | Concern as second “god object” |
| `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` | 1327 | Case hub |
| `app/Filament/Physio/Pages/Finance/IncomeStatement.php` | 1206 | Finance assembly in page |
| `app/Filament/Admin/Pages/Patients.php` | 1152 | Includes `whereRaw` search in UI layer |
| `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php` | 974 | Nested Livewire still very large |

**Effect:** Hard to test, hard to reuse, Livewire payloads large, business rules duplicated or unreachable from CLI/jobs without going through the page.

### 3.4 Cross-domain coupling

Domains call other domains’ Services/Actions directly (~140 import sites in prior scan). Examples of “real” coupling (not just shared infra like Storage/Notifications):

- `Patients/Services/PatientService` → PatientPortal + Therapists limit notifications  
- `Injuries/Services/InjuryService` → patient case report email Action  
- `Therapists/Actions/GetDailyBriefingAction` → Analytics + Patients  
- `Exports/Actions/GeneratePhysioExportAction` → Analytics, Appointments, Finance, Patients  
- `Appointments/Services/AppointmentReminderService` → Subscriptions feature access  

Events exist (~34) but are sparse relative to coupling — **cross-domain rule is not enforced in practice**.

### 3.5 Naming / structure drift inside Domains

- Folder naming: `DTO` vs `DTOs` across domains (Injuries/Patients vs WaitingList/Notifications/Contact/Backups).
- Domain `Requests/` (Patients, Injuries, Sessions) coexist with Livewire `rules()` — two validation entry points.
- Policies present for only a subset of domains (see Security).

---

## 4. Competing implementations of the same concern

This is the main “chaos” signal: **one product concern, many integration styles**.

### 4.1 Forms & modals

| Pattern | Where | Status |
|---------|-------|--------|
| **Pattern A** — Alpine open + `x-form-modal` + `tm-*` | Most Admin/Physio create/edit | Intended standard |
| **Pattern C** — plan-modal / vanilla open | `SubscriptionPlans`, `PlanDetails`, `plan-modal.css` | Legacy — still live |
| Alpine draft edit variants | Admin Exercises, SubscriptionPlans | Documented Pattern A variants |
| Domain FormRequests | `app/Domains/*/Requests` | Parallel validation path |
| Filament native Forms / `mountAction` schemas | Effectively unused under `app/Filament` | Rules mention Resources/forms; product chose custom Blade |

### 4.2 Tables

- Custom Blade tables everywhere.
- Nested Filament Livewire table components for some Admin bits (payments, quota, etc.).
- **No** Filament Resource tables.

### 4.3 Charts

- **Product:** Chart.js on Admin Analytics, Physio Analysis, Income Statement, case detail, subscription overview.
- **Rules / leftover:** ApexCharts bundle present; Filament ApexCharts package **not** installed.
- Filament widget chart JS under `public/js/filament/widgets/` unused by custom pages.

### 4.4 Icons ✅

- Heroicons only in product UI (`x-heroicon-*`, `x-filament::icon`, `x-physio.icon`, `x-ui.icon`).
- Removed Tabler webfont CDN load (Physio styles), unused legacy `notification-inbox` (`ti ti-*`), and `cdn-resources.tabler_icons_webfont`.

### 4.5 Loading UX

- Patterned `<x-loading.*>` / busy-button (~71 views).
- Raw `wire:loading` still common (~37 views).
- Mixed busy-label approaches (some confirm modals still use ad-hoc `x-show` spans).

### 4.6 Auth UI ✅

- Single path: Fortify + Core Auth + `resources/views/auth/*` + `login.css`.
- Removed leftover Flux/Livewire starter auth (`resources/views/livewire/auth/`, Flux auth layouts, `auth-header` / `auth-session-status`).

### 4.7 Notifications chrome ✅

- `Shared/BaseNotificationsPage` + thin Admin/Physio/Patient pages (unchanged — intentional).
- One Livewire badge each: `NotificationBadge` / `ContactSubmissionBadge` → laralcn `menu-badge` only (Filament duplicate Blades + `variant` switch removed).
- Vendor Filament sidebar no longer mounts a second notification badge.

### 4.8 Exercise library APIs ✅

- One shared JSON surface: `App\Http\Controllers\Exercises\{ExerciseLibraryJsonController,ExerciseSessionUsageJsonController}` with `ExerciseApiPanel` route defaults.
- Domain: `ListExerciseLibraryAction` + `ListExerciseSessionUsageAction` (Admin vs Physio scoping / presenters stay panel-specific).
- Routes remain role-separated (`admin-api` / `physio-api`) for middleware; duplicated controller glue removed.

### 4.9 Shell / design systems in one app

Filament tokens + laralcn sidebars + `tm-*` form-modal + blatui + SurveyJS + per-page CSS under `public/css/filament/` + backup tree `resources/views/components/ui.theralink-backup/`.

---

## 5. Performance — draining or risky patterns

| Issue | Evidence | Impact |
|-------|----------|--------|
| Per-row DB work | `Appointments::getVisitNumber()` runs `AppointmentSchedule::query()` count per appointment (~line 1583) | N+1 on calendar/list render |
| Fat Livewire pages | Top pages 1k–1.9k LOC; large state + concerns | Slow hydrate, hard diffs, memory |
| Heavy client bundles | FullCalendar on appointments; Chart.js on analytics/finance; SurveyJS on templates | First-load / route weight |
| Uneven eager loading | Repositories often `with()`; some Filament pages query models directly | Intermittent N+1 |
| Orphaned JS still on disk | `public/js/filament/filament/_orphaned/` (`analysis.js`, `income.js`, `appointments.js`, `templates.js`, …) | Confusion + risk of accidental re-include |
| Caching (positive) | Admin dashboard/billing, analytics cache bust observers, physio list/feature caches | Do not regress |
| Exports | Mostly queued via `Request*ExportAction` → jobs (good direction); watch any remaining sync DomPDF on HTTP | Worker vs request cost |

Prior deeper Physio perf work lives in `docs/[06] Reports/optimization/` — this report only flags stack-level consistency drains.

---

## 6. Security — gaps and inconsistencies

### 6.1 Policy coverage (incomplete)

**Have Policies (13 files):** WaitingList, System_Loggings (2), Notifications, Patients, Templates, Settings, Subscriptions (3), Users, Exercises, Contact.

**No Policies folder (12 domains):** AdminAnalytics, Analytics, Appointments, Automation, Backups, Exports, Finance, Injuries, PatientPortal, Sessions, Storage, Therapists.

Authorization often falls back to **panel middleware + ad-hoc checks / `notifyUnauthorized`**, not consistent `$this->authorize()` / Policy methods. Prior scan: ~13/52 Page/Livewire files without clear authorize/`abort_unless` patterns (includes several Admin hubs and Income Statement).

**Risk:** IDOR or cross-tenant access if a service check is missed while EncryptedId only obfuscates.

### 6.2 Medical data encryption

- Strong on many clinical columns (Patient, Injury narrative, FormAnswer, session notes).
- **Gap:** `PainPoint` stores `x`, `y`, `severity` **unencrypted** (`app/Domains/Injuries/Models/PainPoint.php`).

### 6.3 Identifiers

- Not UUIDs; `EncryptedId` / Laravel `encrypt()` used widely — good obfuscation, **not** a substitute for Policies.

### 6.4 Mass assignment

- `User::$fillable` excludes `role` (uses controlled `forceFill` in `assignRole`) — good pattern.

### 6.5 Uploads

- Validation present (`mimes` + max often 25600 KB = 25MB). Confirm intentional vs stricter product rule expectations.

### 6.6 Secrets / ops

- `.env.production` may exist on disk as a host-local file (example tracked separately) — treat as host-leak risk if present outside secret store.
- CSP middleware + nonce bootstrap present (positive).
- Log redaction / LogBull path aligned with rules (positive).

---

## 7. UI consistency

| Problem | Evidence |
|---------|----------|
| Multiple visual systems | Filament + laralcn + tm-modals + SurveyJS + blatui |
| Inline `style=""` | ~65 Blade files |
| Loading pattern mix | busy-button / `x-loading` vs raw `wire:loading` |
| Icon mix | Heroicons only (§4.4 ✅) |
| Charts vs design rules | Chart.js product vs ApexCharts in rules |
| Empty states | Ad hoc per page — not one shared Filament empty-state system |
| Backup / abandoned UI | `resources/views/components/ui.theralink-backup/` |
| Panel brand colors | Admin `#3E6AB3`, Physio `#4CAF93`, Patient sky — **consistent** where applied |

---

## 8. Dead weight, leftovers, half-migrations

**Remediation plan + inventory:** `docs/[01] Checkpoints/dead-weight/` (phased; rescan 2026-09-12).

| Item | Why it drains the codebase |
|------|----------------------------|
| `livewire/volt` + `VoltServiceProvider` | Dependency + cognitive load — ✅ removed (dead-weight Phase 3) |
| `livewire/flux` (settings/logo leftovers) | Package still installed; starter **auth** path removed (§4.6 ✅) |
| `composer.json` name `laravel/livewire-starter-kit` | Incorrect product identity — ✅ fixed (`theralink/theralink`, dead-weight Phase 2) |
| Filament Resources / Widgets discovery | Points at missing directories — ✅ removed (dead-weight Phase 4) |
| ApexCharts orphan JS | Competing chart story |
| `_orphaned/` JS set | Dead calendar/analytics/template scripts |
| Duplicate badge Blades | Removed — single laralcn `menu-badge` path (§4.7 ✅) |
| plan-modal CSS + pages | Legacy beside Pattern A |
| Domain FormRequests | Half-migrated HTTP validation under Domains |
| `ui.theralink-backup` | Abandoned parallel component set |

---

## 9. Responsibility confusion matrix (as built today)

| Concern | Where it currently lives (problem) | Where it should live |
|---------|--------------------------------------|----------------------|
| Patient create/edit | Fat Physio/Admin Pages + Actions | Thin Page → DTO → Action only |
| Appointments / visit numbers | Page methods + direct Eloquent | Domain Service/Action + repository query |
| Income statement assembly | `IncomeStatement` page | Finance domain Service/Action |
| Medical history / subjective | Huge Concerns + Pages | Injuries/Patients Actions + thin Concerns |
| Exports generate | Mix of Actions/jobs (good) + page triggers | Keep jobs; Page only requests export |
| Export download | HTTP Controllers | Keep Controllers (correct) |
| Exercise JSON islands | Shared controllers + Actions (panel via route default) ✅ | Keep panel scoping in Action; thin HTTP only |
| Notifications UI | Shared page + single Livewire badge (laralcn) ✅ | Keep Shared page; badges stay Livewire |
| Auth | Fortify/Core + Flux leftover views | Fortify/Core only; delete starter UI |
| Charts | Chart.js in Blade | Pick one library; domain only supplies series data |
| Authorization | Middleware + some Policies + ad-hoc | Policy per sensitive domain + authorize in Page |

---

## 10. Topic checklist — problems only

Use this as a backlog scan list (not a fix plan).

### Stack consistency
- [ ] Rules say Filament Resources/Widgets + ApexCharts — code uses custom Pages + Chart.js  
- [x] Volt removed (dead-weight Phase 3); Flux package still installed (Admin/Patient `app.css`)  
- [ ] Starter-kit composer identity → ✅ fixed Phase 2 (`theralink/theralink`)  
- [x] Empty Resources/Widgets discovery removed (dead-weight Phase 4)  

### Layering / DDD
- [ ] Fat Filament Pages & Concerns (see §3.3)  
- [ ] Direct cross-domain Service/Action calls; Events underused  
- [ ] Actions without DTO-only APIs  
- [ ] Zero ValueObjects  
- [ ] Models/Observers holding non-trivial logic  
- [ ] `DTO` vs `DTOs` naming  
- [x] Domain FormRequests + Livewire `rules()` dual validation (resolved via shared `*Rules` bags — forms Phase 5)  

### Forms / UI integration
- [ ] Pattern A vs plan-modal legacy  
- [ ] Loading: busy-button vs raw `wire:loading`  
- [x] Heroicons vs Tabler (§4.4)  
- [ ] Inline styles (~65 views)  
- [x] Duplicate notification/contact badges (§4.7)  
- [ ] Abandoned `ui.theralink-backup`  

### Performance
- [ ] `getVisitNumber` per-row query  
- [ ] Oversized Livewire page state  
- [ ] Heavy FullCalendar / Chart.js / SurveyJS route weight  
- [ ] Orphaned JS tree  

### Security
- [ ] 12 domains without Policies (Appointments, Sessions, Injuries, Finance, Therapists, Storage, Exports, …)  
- [ ] Pages without consistent `authorize`  
- [ ] PainPoint fields unencrypted  
- [ ] EncryptedId without Policy ≠ authorization  
- [ ] Upload size policy clarity (25MB)  

### Dead code
- [x] Flux starter auth views + auth layouts removed (§4.6)  
- [x] Volt provider removed (dead-weight Phase 3); ApexCharts orphan + `_orphaned/` JS + backup UI deleted (Phase 1); plan-modal CSS already gone (forms); Flux package/CSS remain (Phase 5)  

---

## 11. Bottom line

**Backend DDD scaffolding is real; presentation integration is chaotic.** The app is not “wrong stack” so much as **three eras of UI/integration living together**: starter kit (Flux/Volt leftovers), Filament-as-shell + custom Blade/Alpine (current product), and unfinished migrations (plan-modal, ApexCharts story, empty Resource discovery).

The single highest-leverage consistency problem: **Filament/Livewire pages absorbed Application-layer responsibility** that belongs in Domain Actions/Services — which then forces multiple UI patterns, weak Policy coverage on clinical/scheduling domains, and performance cliffs on the largest pages.

---

*End of audit report. Remediation markers: ✅ on cleaned sections (e.g. §4.6).*
