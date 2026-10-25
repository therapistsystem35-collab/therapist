# TheraLink Performance Findings Report

**Date:** 2026-10-25 (re-audit)  
**Prior audit:** 2026-10-03  
**Method:** Live codebase audit against `performance-audit.md` (prompts 1–100), mapped to Laravel 12 · Filament v4 · Livewire 3 · Alpine · Tailwind.  
**Scope:** Findings only — phases with no remaining actionable issues are noted briefly.  
**Source of truth for stack rules:** `docs/[01] Checkpoints/tech-stack-consistency-audit.md`.

### How to read this

| Severity | Meaning |
|----------|---------|
| **Critical** | User-facing freezes / request-path blocking at scale |
| **High** | Clear waste on hot paths; fix soon |
| **Medium** | Real cost that grows with data or traffic |
| **Low** | Cleanup / hygiene; low current blast radius |

| Status | Meaning |
|--------|---------|
| ⚠️ | Still open / undone (scan for these) |
| ⚠️ **PARTIAL** | Mitigated but residual cost remains |
| ✅ | Closed since prior audit (kept for history) |

Each open finding lists: **problem**, **where**, **suggested fix**, and related prompt IDs from `performance-audit.md`.

### Progress since 2026-10-03

| | Count |
|--|------:|
| Prior actionable findings | ~41 |
| **FIXED** | 35 |
| **PARTIAL** | 0 |
| **Still OPEN** | 6 |
| **NEW** this checkup | 4 |

Phases **2–4**, **8**, and **9** are closed. Remaining: P7-12 fan-out (+ any deferred lab score captures).

---

## Priority fix order (remaining)

1. ⚠️ P7-12 — batch / fan-out gaps.
2. Optional: run first Lighthouse staging capture and paste scores into `lighthouse-baseline.md`.

---

## Phase 1 — Frontend rendering & re-render control

*Prompts 1–13. Stack mapping: Livewire re-renders, Alpine drafts, list virtualization, debounce/throttle, deferred mounts.*

### P1-01 · Pain sliders still sync every tick (remorph avoided) ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** (2026-10-25) |
| **Evidence** | Alpine-only `v` on create/edit session sliders; `theralinkPushSessionPainSliders` once on Save; client drafts use `snapshotExtra` / `theralinkReadSessionPainSliders`. |

### P1-02 · Create-exercise fields remorph the exercise library on typing ✅
| | |
|--|--|
| **Severity** | High → **FIXED** |
| **Evidence** | Create modal `wire:ignore` + Alpine draft; fields `wire:model.blur`; `.live` only on `is_active` (`create-exercise-modal.blade.php`, `exercise-form-fields.blade.php`). |

### P1-03 · Always-mounted heavy modal bodies on case detail ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** |
| **Evidence** | `painMapBodyMounted` B1 lazy body + `loading => lazy` (`pain-map-modal.blade.php`; `PatientCaseDetail.php`). |

### P1-04 · Admin Patients always mounts full add-patient Livewire island ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** |
| **Evidence** | `@if ($adminPatientModalMounted)` + `ensureAdminPatientModalMounted` (`patients.blade.php`; `Patients.php`). |

### P1-05 · Admin payments row menus: unthrottled scroll listeners ✅
| | |
|--|--|
| **Severity** | Low–Medium → **FIXED** |
| **Evidence** | One delegated listener, rAF throttle, bind only while menu open (`admin-payments-table.blade.php`). |

### N1 · Medical-history inline edits remorph via `wire:model.live` ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** (2026-10-25) |
| **Evidence** | rehab/surgical/chronic/allergy bodies use `wire:model.blur` (no live debounce remorph while typing). |

### Phase 1 — already in good shape (not findings)
Paginated / JSON load-more lists (exercises, patients), delayed `#tl-css-gate` / `tlPageLoader`, FullCalendar dynamic import, analytics chart IntersectionObserver.

---

## Phase 2 — Perceived performance & loading UX

*Prompts 14–24. **No open findings.***

### P2-01 · SurveyJS blocks Admin Templates first paint ✅
| | |
|--|--|
| **Severity** | High → **FIXED** |
| **Evidence** | `@include(..., ['lazy' => true])` + dynamic script inject (`templates.blade.php`; `survey-js-assets.blade.php`). |

### P2-02 · Chart.js sync on case detail & income statement ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** |
| **Evidence** | Case detail / income statement inject Chart.js on first visible build (Analysis-style gate). |

### Phase 2 — already in good shape
`#tl-css-gate` / `tlPageLoader`, `busy-button`, table/section overlays present via shared loading components.

---

## Phase 3 — Images, fonts & media

*Prompts 25–35. **No open findings.***

### P3-01 · Dashboard logos still PNG vs WebP ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** |
| **Evidence** | `Logo-dashboards.webp` + width/height in panel providers / sidebar brand. |

### P3-02 · Public home: render-blocking Bunny Literata CSS ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** |
| **Evidence** | Self-hosted Literata `@font-face` in `home.css`; no Bunny stylesheet on home. |

### P3-03 · Pain-map PNG fallback downloaded eagerly ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** |
| **Evidence** | Covered with P1-03 (`loading => lazy`, deferred body). |

---

## Phase 4 — JavaScript, bundles & build

*Prompts 36–46. Prior High items closed; one residual chrome cost.*

### P4-01 · Admin shell ships case-detail CSS on every page ✅
| | |
|--|--|
| **Severity** | High → **FIXED** |
| **Evidence** | `AdminStyleRegistry` — no `patientCaseDetail.css`; page-scoped dashboard/PCD/modals. |

### P4-02 · Physio patient list loads full case-detail CSS bundle ✅
| | |
|--|--|
| **Severity** | High → **FIXED** |
| **Evidence** | `BUNDLE_CASE_FULL` only on case workspace; list/profile use thin patient chrome (`PhysioStyleRegistry.php`). |

### P4-03 · Admin panel-wide exercise + therapist-create JS ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** |
| **Evidence** | `AdminScriptRegistry` gates exercise + therapist-create JS. |

### P4-04 · Dead vendor weight still shipped in `public/` ✅
| | |
|--|--|
| **Severity** | Low → **FIXED** |
| **Evidence** | ApexCharts/GSAP removed; `DeadVendorAssetGuardTest` asserts absence. |

### N4 · Residual panel-wide `form-modal.css` (~70KB) ✅
| | |
|--|--|
| **Severity** | Low–Medium → **ACCEPTED** (2026-10-25) |
| **Evidence** | BODY_END Pattern A modals (referral gift, expiry, shared tm-* chrome) render on every panel page — documented in `AdminStyleRegistry` / `PhysioStyleRegistry`. Splitting would unstyle global overlays. |

---

## Phase 5 — Network & API efficiency

*Prompts 47–59. Prior High items closed; one related dehydrate issue under NEW (N3).*

### P5-01 · Case session panel: nested Livewire ownership waterfall ✅
| | |
|--|--|
| **Severity** | High → **FIXED** |
| **Evidence** | `PhysioSessionOwnershipContext` + `RequestMemo`; exercise/payment modals B1 lazy. Treatment + templates still mount (needed UI; ownership not re-paid). |

### P5-02 · Analysis / Admin Analytics keep large series in public Livewire state ✅
| | |
|--|--|
| **Severity** | High → **FIXED** |
| **Evidence** | Analysis: series via `RequestMemo` / one-shot JSON, not public props. Admin: section payloads from cache into view data. |

### P5-03 · Patient PDF routes lack expensive-endpoint throttle ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** |
| **Evidence** | `throttle:pdf-exports` (10/min/user) in `PatientPanelProvider` + `AppServiceProvider` rate limiter. |

### N3 · Admin Analytics loads therapist list into public Livewire state ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** (2026-10-25) |
| **Evidence** | Removed public `$therapistOptions` / `$planOptions`; plans via view data; therapist filter is Alpine typeahead + `suggestTherapists()` (request-scoped). Only `therapistId` stays public. |

---

## Phase 6 — Caching strategy

*Prompts 60–68.*

### P6-01 · Admin analytics / dashboard: TTL-only, almost no write invalidation ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** (2026-10-25) |
| **Evidence** | `AdminDashboardService::forgetCaches()`; wired from therapist/payment/storage/billing bust paths + analytics observers. |

### P6-02 · Physio Analysis cold path: many separate cached metrics ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** (2026-10-25) |
| **Evidence** | `AnalyticsRepository::getDashboardSummaryPack` (`dashboard-summary` versioned key); `AnalyticsService::getFirstPaintDashboard`; `Analysis::buildDashboardBag` consumes the pack. Warm first paint = one Redis get (seeds individual metric keys for deferred charts). Unbooked stays on its own non-versioned key. |

### P6-03 · Pending follow-ups rollup uncached (see also P7-03) ✅
| | |
|--|--|
| **Severity** | High → **FIXED** (2026-10-25) |
| **Evidence** | `AnalyticsRepository::getPendingFollowUps` + `pendingFollowUpsCacheKey`; Dashboard / `GetDailyBriefingAction` via `AnalyticsService::getPendingFollowUps`. Bust via `forgetPatientActivityListCaches` on the same observers as unbooked. Batch mail path stays uncached. P7-03 join rewrite is ✅. |

---

## Phase 7 — Database & data layer

*Prompts 69–84. Largest remaining open set.*

### P7-01 · Therapist ZIP export N+1 nested `load()` per injury ✅
| | |
|--|--|
| **Severity** | High → **FIXED** (2026-10-25) |
| **Evidence** | `GenerateTherapistExportAction` chunk `load()` includes nested session/form/lifestyle/psych graphs; per-injury caps via `capInjuryExportRelations` (Eloquent hasMany `limit()` is global). Progress persists on first patient + every 10 + end of chunk. |

### P7-02 · Exact-name patient match hydrates full caseload, filters in PHP ✅
| | |
|--|--|
| **Severity** | High → **FIXED** (2026-10-25) |
| **Evidence** | `PhysioPatientListRepository::listOwnedPatientIdsByExactFullName` uses `CONCAT_WS` / `NULLIF` SQL equality matching `User::fullName()`, `LIMIT 2`, `pluck` ids only. |

### P7-03 · Dashboard / briefing open-case rollup: correlated subqueries ✅
| | |
|--|--|
| **Severity** | High → **FIXED** (2026-10-25) |
| **Evidence** | `openCaseActivityQuery` pre-aggregates `MAX(session_date)` / `MAX(appointment date)` then `leftJoinSub`s; same GREATEST/COALESCE anchor semantics. Pending follow-ups remain cached (P6-03). |

### P7-04 · Subscription expiry job: load-all then PHP filter ✅
| | |
|--|--|
| **Severity** | High → **FIXED** (2026-10-25) |
| **Evidence** | `sendNotifications` constrains `subscription_ends_at <= today+7 endOfDay`; partial index `therapist_profiles_subscription_ends_at_not_null_index` in `2026_10_25_000001_add_performance_hotpath_indexes`. |

### P7-05 · Admin audit / system activity: OFFSET + full COUNT ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** (2026-10-25) |
| **Evidence** | `SystemActivityAdminService::paginate` uses `cursorPaginate` on `(created_at, id)`; System Activity UI is Prev/Next (no numbered pages / no full COUNT). Composite index `audit_logs_created_at_id_desc_index`. Legacy `paginateForAdminTable` caps OFFSET depth. |

### P7-06 · Notification inbox OFFSET without matching sort index ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** (2026-10-25) |
| **Evidence** | Indexes `(to_user_id, created_at DESC)` + `(user_id, created_at DESC)`; inbox list adds `orderByDesc('id')` tie-break + OFFSET cap 2000. Full keyset deferred until notification UI drops page totals. |

### P7-07 · Pending-follow-up mapping SELECT * + encrypted columns ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** (2026-10-25) |
| **Evidence** | `mapLapsedCases` mirrors rollup: `get(['id','user_id'])` + `user:id,first_name,middle_name,last_name`. |

### P7-08 · Unbounded admin therapist select lists ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** (2026-10-25) |
| **Evidence** | `TherapistUserSelectRepository` SQL `ORDER BY` + `SELECT_LIST_MAX = 200` (+ optional include id); Admin Analytics `THERAPIST_FILTER_OPTIONS_MAX = 200`. Long tail remains typeahead (**N3**). |

### P7-09 · Template response list unbounded ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** (2026-10-25) |
| **Evidence** | `FormEntryRepository::TEMPLATE_USAGE_LIST_MAX = 50`; `TemplateResponseRepository::SUBMISSION_PICKER_MAX = 50`; narrow patient/injury columns. |

### P7-10 · Unbooked-patients export path unbounded ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** (2026-10-25) |
| **Evidence** | `AnalyticsRepository::EXPORT_UNBOOKED_PATIENTS_MAX = 1000` on export path (UI still `UI_PATIENT_LIST_LIMIT`). |

### P7-11 · No database statement timeout configured ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** (2026-10-25) |
| **Evidence** | `config/database.php` `statement_timeout` / `idle_in_transaction_session_timeout`; `PostgresStatementTimeout` on `ConnectionEstablished`; export jobs call `raise()` (120s). |

### ⚠️ P7-12 · Lower-severity batch / fan-out gaps
| | |
|--|--|
| **Severity** | Low |
| **Prompts** | 70, 76, 80 |
| **Where** | `QueueFixedTimeAppointmentRemindersAction` (per-therapist get + PHP filter; `hasAutomation` per therapist); `AutoDeclineStalePendingReportsAccessAction` per-row `save()`; `ReconcileTherapistStorageUsageAction` per-therapist calculate+update |
| **Suggested fix** | Push filters into SQL; batch updates; memoize subscription/automation lookups for the fan-out. |

### Phase 7 — already fixed (not re-reported)
- Inactive/unbooked hydrate-then-filter → SQL rollup + cache  
- `injuries (therapist_id, status)` index present  
- Physio patient list cursor-paginated + narrow columns  
- Broadcast bulk insert path exists  

---

## Phase 8 — Backend, server & concurrency

*Prompts 85–94.*

### P8-01 · Patient-portal PDFs render synchronously and buffer in memory ✅
| | |
|--|--|
| **Severity** | High → **FIXED** |
| **Evidence** | `PatientExportController` queues via `RequestPatientExportAction` → `GeneratePatientExportJob` (`exports` queue) → R2 via `SharedExportLifecycle`; download via signed URL (`PatientExportDownloadController`). Inline view routes unchanged (throttled). Size/ownership still gated on enqueue. |

### N2 · Exercise-program PDF still sync on Livewire request ✅
| | |
|--|--|
| **Severity** | Medium–High → **FIXED** |
| **Evidence** | `ManagesSessionPanelExercises::downloadExerciseProgram` size-gates then queues `PhysioExportType::ExerciseProgramPdf` through `RequestPhysioExportAction`; DomPDF runs in `GeneratePhysioExportJob`. ExportReady notification + physio download route. |

### P8-02 · Public contact form sends mail on the request path ✅
| | |
|--|--|
| **Severity** | High → **FIXED** |
| **Evidence** | `ContactSubmissionService` persists then `SendContactFormMailJob::dispatch($id)->afterCommit()`; WaitingList still skips mail. |

### P8-03 · Admin create/resend WhatsApp synchronous ✅
| | |
|--|--|
| **Severity** | High → **FIXED** |
| **Evidence** | Login-ready → `SendLoginReadyWhatsAppJob`; resend → slot reserve sync then `SendTherapistActivationWhatsAppJob`. Create-without-password path already used queued listener. |

### P8-04 · OpenAI client: 90s timeout, no circuit breaker ✅
| | |
|--|--|
| **Severity** | High → **FIXED** |
| **Evidence** | `OpenAiCircuitBreaker` (5 failures → 60s open, max 3 in-flight); `OpenAiResponsesClient` connect 5s / total 45s. |

### P8-05 · Twilio REST client recreated per send ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** |
| **Evidence** | `AutomationServiceProvider` singletons `Twilio\Rest\Client` + `IMessageChannel`; `WhatsAppChannel::resolveClient()` uses injected/container client. |

### P8-06 · Patient PDF routes lack rate limits ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** |
| **Evidence** | Same as P5-03 (`throttle:pdf-exports`). |

### Phase 8 — already in good shape
Physio/admin bulk exports queued on `exports`; case-agent brief generation queued; outbound HTTP timeouts present for Turnstile/Whish/Maps/OpenAI; nginx immutable headers for hashed `/build/assets/`.

---

## Phase 9 — Measurement, monitoring & budgets

*Prompts 95–100.*

### P9-01 · No real-user performance monitoring (RUM) ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** |
| **Evidence** | First-party collector `public/js/filament/web-vitals-rum.js` on Admin/Physio/Patient `SCRIPTS_AFTER` via `filament.shared.web-vitals-rum`. Beacons `POST /rum/web-vitals` → `Log::channel('rum')` (panel + route + LCP/CLS/INP/TTFB). Toggle: `THERALINK_RUM_ENABLED` / sample rate. |

### P9-02 · No Lighthouse / lab baseline in repo workflow ✅
| | |
|--|--|
| **Severity** | Low–Medium → **FIXED** |
| **Evidence** | `docs/.../lighthouse-baseline.md` + `scripts/run-lighthouse-baseline.sh` for the five hot routes; `.github/workflows/lighthouse.yml` (`workflow_dispatch`, staging `BASE_URL` + optional `LIGHTHOUSE_AUTH_COOKIE`). First score table is pending a staging/local run — tooling is in place. |

### P9-03 · No performance budget in CI ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** |
| **Evidence** | `npm run budget` → `scripts/check-build-budget.mjs` (Vite `/build` total + per-file + `form-modal.css` / critical panel CSS). Wired after `npm run build` in `.github/workflows/tests.yml` feature job. |

---

## Phase summary (2026-10-25)

| Phase | Area | Remaining (OPEN + PARTIAL + NEW) | Highest severity left |
|------:|------|----------------------------------:|------------------------|
| 1 | Frontend rendering | 0 | — |
| 2 | Perceived loading UX | 0 | — |
| 3 | Images / fonts / media | 0 | — |
| 4 | Bundles / build | 0 (N4 accepted) | — |
| 5 | Network / API | 0 | — |
| 6 | Caching | 0 | — |
| 7 | Database | 1 OPEN (P7-12) | Low |
| 8 | Backend / concurrency | 0 | — |
| 9 | Measurement | 0 | — |

**Still actionable:** ~6 (mostly P7-12 + optional lab score paste).  
**Closed since 2026-10-03:** 35.

---

## Suggested fix waves (updated)

### Wave A — Done (2026-10-03 → 2026-10-25)
- ✅ P4-01…P4-04 — scope CSS/JS; delete dead ApexCharts/GSAP  
- ✅ P1-02…P1-05 — create-exercise blur, lazy modals, scroll throttle  
- ✅ P2-01, P2-02 — defer SurveyJS / gate Chart.js  
- ✅ P3-01…P3-03 — WebP logos, self-host Literata, lazy pain-map  
- ✅ P5-01…P5-03 — session ownership once, Analysis series out of dehydrate, PDF throttle  

### Wave B — Request path & remorph leftovers ✅
- ✅ P8-01, N2 — queue patient + exercise-program PDFs  
- ✅ P8-02 — queue contact mail  
- ✅ P8-03 — queue WhatsApp create/resend  
- ✅ P8-04, P8-05 — OpenAI breaker + Twilio singleton  

### Wave C — Data layer & cache correctness
- ⚠️ P7-12 — batch / fan-out gaps  

### Wave D — Guardrails ✅
- ✅ P9-01 — first-party Web Vitals RUM  
- ✅ P9-02 — Lighthouse baseline docs + workflow_dispatch  
- ✅ P9-03 — `npm run budget` in feature CI  


---

## Closed-item index (quick lookup)

| ID | Closed as of |
|----|--------------|
| P1-02, P1-03, P1-04, P1-05 | 2026-10-25 re-audit |
| P2-01, P2-02 | 2026-10-25 re-audit |
| P3-01, P3-02, P3-03 | 2026-10-25 re-audit |
| P4-01, P4-02, P4-03, P4-04 | 2026-10-25 re-audit |
| P5-01, P5-02, P5-03, P8-06 | 2026-10-25 re-audit |
| P6-02, P6-03, P7-01, P7-02 | 2026-10-25 fix pass |
| P7-03, P7-04, P7-05, P7-06, P7-07 | 2026-10-25 fix pass |
| P7-08, P7-09, P7-10, P7-11 | 2026-10-25 fix pass |
| P1-01, N1, N3, N4, P6-01 | 2026-10-25 fix pass |
| P8-01, N2, P8-02, P8-03, P8-04, P8-05 | 2026-10-25 fix pass |
| P9-01, P9-02, P9-03 | 2026-10-25 fix pass |

---

## Explicitly out of scope / N/A for this stack

| Prompt themes | Why N/A or deferred |
|---------------|---------------------|
| React.memo / useCallback / Web Workers | No React SPA; Livewire/Alpine owns UI |
| Service worker app shell | Filament panels + auth; not a PWA target today |
| Serverless cold starts | App is traditional PHP/Laravel hosting |
| Read replicas / table partitioning | No evidence of scale need yet; revisit after Wave C |
| Edge HTML fragment cache for panels | Panels are highly personalized; static public pages are the only candidates |

---

*Re-audit of the workspace on 2026-10-25. Re-run this checklist after Wave B/C before treating remaining items as closed.*
