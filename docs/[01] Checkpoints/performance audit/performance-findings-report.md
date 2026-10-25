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
| *(no mark)* | Still open |
| **PARTIAL** | Mitigated but residual cost remains |
| ✅ | Closed since prior audit (kept for history) |

Each open finding lists: **problem**, **where**, **suggested fix**, and related prompt IDs from `performance-audit.md`.

### Progress since 2026-10-03

| | Count |
|--|------:|
| Prior actionable findings | ~41 |
| **FIXED** | 17 |
| **PARTIAL** | 2 |
| **Still OPEN** | 22 |
| **NEW** this checkup | 4 |

Phases **2–4** (loading UX, media, bundles) from the prior report are effectively closed. Remaining blast radius is request-path I/O, DB rollups, cache leftovers, and measurement.

---

## Priority fix order (remaining)

1. Queue sync I/O on the request path — P8-02 contact mail, P8-03 WhatsApp, P8-01 patient PDFs (+ **N2** exercise-program PDF).
2. Kill remaining live remorphs — finish **P1-01** (draft until Save); fix **N1** medical-history live fields.
3. Hot SQL / hydrate-then-filter — P7-02 exact-name SQL, P7-01 export N+1, P7-03/P6-03 open-case rollup + cache, P7-04 expiry job SQL+index.
4. Cache correctness leftovers — finish **P6-01** Admin dashboard bust; pack **P6-02** Analysis first-paint; cap **P7-08/N3**, P7-09, P7-10.
5. Resilience — P8-04 OpenAI breaker, P8-05 Twilio singleton, P7-11 `statement_timeout`.
6. Pagination/index hygiene — P7-05, P7-06, P7-07, P7-12.
7. Guardrails — P9-01 RUM, P9-02 Lighthouse baseline, P9-03 CI budget (+ watch **N4** form-modal weight).

---

## Phase 1 — Frontend rendering & re-render control

*Prompts 1–13. Stack mapping: Livewire re-renders, Alpine drafts, list virtualization, debounce/throttle, deferred mounts.*

### P1-01 · Pain sliders still sync every tick (remorph avoided) · PARTIAL
| | |
|--|--|
| **Severity** | Medium (was High) |
| **Prompts** | 1, 2, 3, 6, 11 |
| **Where** | `resources/views/filament/physio/patients/partials/log-session-modal.blade.php` (~73–123); `edit-session-modal.blade.php` (same pattern) |
| **Problem** | Alpine local draft + `$wire.set(..., false)` stopped full remorph (good). Sliders still push server state on every tick. Prefer draft-until-Save. |
| **Suggested fix** | Keep value in Alpine only; submit via `$wire.*FromClient` on Save (Pattern A edit draft). |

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

### N1 · Medical-history inline edits remorph via `wire:model.live` · NEW
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 1, 2, 3, 6 |
| **Where** | `resources/views/filament/physio/patients/partials/medical-history/{rehab,surgical,chronic,allergy}-body.blade.php` (`wire:model.live.debounce.200ms` on edit/add fields); host `medical-history.blade.php` |
| **Problem** | Typing in inline table editors syncs the full medical-history Livewire page every ~200ms. Pattern A wants Alpine draft / blur for edit, not live remorph of a multi-section folder page. |
| **Suggested fix** | Alpine draft + `$wire.*FromClient` on Save (or at least `wire:model.blur` + `validateOnly`). |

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

### N4 · Residual panel-wide `form-modal.css` (~70KB) · NEW
| | |
|--|--|
| **Severity** | Low–Medium |
| **Prompts** | 36, 38, 46 |
| **Where** | `AdminStyleRegistry` / `PhysioStyleRegistry` always include `BUNDLE_MODALS` → `public/css/filament/form-modal.css` (~70KB) |
| **Problem** | Case-detail CSS is scoped (P4 fixed), but Pattern A modal CSS still ships on nearly every panel page — largest remaining chrome CSS cost after Wave A. |
| **Suggested fix** | Accept if body-end modals are truly global; otherwise split “shell chrome” vs page modal body CSS, or defer non-critical modal rules. |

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

### N3 · Admin Analytics loads full therapist list into public Livewire state · NEW
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 47, 48, 71, 80 |
| **Where** | `app/Filament/Admin/Pages/Analytics.php` (`public $therapistOptions` / `$planOptions`, mount); `AdminAnalyticsRepository::filterOptions` unbounded therapist `get()` |
| **Problem** | Entire therapist catalogue dehydrates on every Analytics Livewire round-trip. Overlaps P7-08 data-layer issue with dehydrate cost. |
| **Suggested fix** | Typeahead / `suggestTherapistsForAdminFilter` pattern; keep only selected IDs in public state. |

---

## Phase 6 — Caching strategy

*Prompts 60–68.*

### P6-01 · Admin analytics / dashboard: TTL-only, almost no write invalidation · PARTIAL
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 60, 63, 64, 75 |
| **Where** | `AdminDashboardService.php` (~15–72) — `attention_stats` / WhatsApp / activity still TTL-only; Admin Analytics now versioned via `AdminAnalyticsSectionCache` + observers |
| **Problem** | Analytics invalidation fixed; dashboard cards can still stale until 30–60s TTL after therapist/payment/storage writes. |
| **Suggested fix** | Targeted `forget` on the three dashboard keys (mirror analytics observers / billing bust listener). |

### P6-02 · Physio Analysis cold path: many separate cached metrics
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 60, 62, 65 |
| **Where** | `Analysis.php` `buildDashboardBag`; `AnalyticsRepository.php` many `rememberForPeriod` keys |
| **Problem** | First paint still fans out many service calls; each metric is its own Redis key/query. Cold cache = serial heavy SQL; warm = many Redis round-trips. |
| **Suggested fix** | Pack first-paint metrics into one cache entry (or one SQL CTE pack); keep deferred chart pack single-keyed. |

### P6-03 · Pending follow-ups rollup uncached (see also P7-03)
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 60, 64, 75 |
| **Where** | `PatientCaseMetricsRepository::openCaseActivityQuery` callers: Dashboard, `GetDailyBriefingAction` |
| **Problem** | Unbooked Analysis list is cached; pending-follow-up path rebuilds correlated subqueries each time. |
| **Suggested fix** | Cache pending-follow-up payload with the same bust hooks as unbooked patients. |

---

## Phase 7 — Database & data layer

*Prompts 69–84. Largest remaining open set.*

### P7-01 · Therapist ZIP export N+1 nested `load()` per injury
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 70, 76 |
| **Where** | `app/Domains/Exports/Actions/GenerateTherapistExportAction.php` (~78–130) |
| **Problem** | Chunked patients eager-load top-level relations, then each injury runs a separate `$injury->load([...])`. Progress is also `save()`d per patient. |
| **Suggested fix** | Eager-load nested injury relations on the chunk. Throttle progress writes (every N patients / chunk). |

### P7-02 · Exact-name patient match hydrates full caseload, filters in PHP
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 71, 80 |
| **Where** | `PhysioPatientListRepository::listOwnedPatientIdsByExactFullName` (~417–435); caller `AppointmentFieldGuard` |
| **Problem** | Loads all owned patients + users (`LIST_COLUMNS`), then filters by `fullName()` in PHP. |
| **Suggested fix** | Push equality into SQL (`LOWER(TRIM(CONCAT(...))) = ?`) with `LIMIT` (e.g. 2 for ambiguity), or a normalized name column + index. |

### P7-03 · Dashboard / briefing open-case rollup: correlated subqueries
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 74, 75, 78 |
| **Where** | `PatientCaseMetricsRepository.php` `openCaseActivityQuery` (~283+); Dashboard; `GetDailyBriefingAction` |
| **Problem** | Hot path rebuilds open cases with per-row `selectSub(MAX(session_date))` and `selectSub(MAX(appointment date))`. |
| **Suggested fix** | Rewrite with JOINs / pre-aggregated subqueries; cache (P6-03); consider summary table if caseloads grow. |

### P7-04 · Subscription expiry job: load-all then PHP filter
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 69, 80 |
| **Where** | `SubscriptionExpiryService.php` (~82–101) |
| **Problem** | `TherapistProfile::…->whereNotNull('subscription_ends_at')->get()` then PHP `resolveNotificationType`. No dedicated index on `subscription_ends_at` in create migration. |
| **Suggested fix** | Constrain `subscription_ends_at` to notification windows in SQL; add index (optionally partial `WHERE subscription_ends_at IS NOT NULL`). |

### P7-05 · Admin audit / system activity: OFFSET + full COUNT
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 73, 74 |
| **Where** | `AuditLogRepository.php`; `SystemActivityAdminService.php` |
| **Problem** | Growing `audit_logs` lists use `count()` + `skip(($page-1)*$perPage)`. Deep pages scan/skip. |
| **Suggested fix** | Keyset pagination on `(created_at, id)`; avoid exact total or approximate/cap without deep OFFSET. |

### P7-06 · Notification inbox OFFSET without matching sort index
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 69, 72, 73 |
| **Where** | `NotificationRepository.php`; migrations create + unread indexes cover `(to_user_id, status)` / `(to_user_id, read_at)`, not inbox sort |
| **Problem** | List is `orderByDesc('created_at')->skip()->take()`; indexes don’t match sort key. Base query also ORs `user_id` / `to_user_id`. |
| **Suggested fix** | Composites e.g. `(to_user_id, created_at DESC)`, `(user_id, created_at DESC)`; prefer cursor/`WHERE created_at < ?`. |

### P7-07 · Pending-follow-up mapping SELECT * + encrypted columns
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 71 |
| **Where** | `PatientCaseMetricsRepository.php` `mapLapsedCases` (~345+) |
| **Problem** | Needs id/file_no + name/initials, but loads full `Patient` (many encrypted casts) and full `user`. Sibling `mapPatientRollup` already narrows columns. |
| **Suggested fix** | Narrow selects: `get(['id','user_id',...])` + `user:id,first_name,...`. |

### P7-08 · Unbounded admin therapist select lists
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 71, 80 |
| **Where** | `TherapistUserSelectRepository.php`; also feeds **N3** Admin Analytics options |
| **Problem** | `->get()` with no limit; labels sorted in PHP. Grows with every therapist. |
| **Suggested fix** | SQL `ORDER BY` + pagination/typeahead (pattern already in `suggestTherapistsForAdminFilter`). |

### P7-09 · Template response list unbounded
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 80 |
| **Where** | `FormEntryRepository::listCaseUsagesForTemplate`; `ManagesTemplateResponses` |
| **Problem** | Unbounded `->get()` with injury/patient for Filament responses UI. |
| **Suggested fix** | Paginate or hard-cap (same spirit as `CASE_LIST_MAX = 50`). |

### P7-10 · Unbooked-patients export path unbounded
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 78, 80 |
| **Where** | `AnalyticsRepository.php` unbooked export call with `limit = null` |
| **Problem** | UI caps at 25; export calls with `limit = null`. |
| **Suggested fix** | Soft cap (like `BATCH_PENDING_FOLLOW_UPS_MAX`) or stream/chunk export. |

### P7-11 · No database statement timeout configured
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 84 |
| **Where** | `config/database.php` pgsql connection — no `statement_timeout` |
| **Problem** | Heavy rollups/exports can hold connections indefinitely. |
| **Suggested fix** | Set PostgreSQL `statement_timeout` (and optionally `idle_in_transaction_session_timeout`) via PDO options / connection init; longer allowance only for known heavy jobs. |

### P7-12 · Lower-severity batch / fan-out gaps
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

### P8-01 · Patient-portal PDFs render synchronously and buffer in memory
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 85, 86 |
| **Where** | `PatientPanelProvider.php` PDF routes (now throttled — P5-03 ✅); `PatientExportController.php`; `RenderPatientCaseReportAction.php`; `ExportResponse.php` |
| **Problem** | DomPDF (`Pdf::loadView` + `$pdf->output()`) still on the request thread; `streamDownload` still echoes a fully built binary. Case reports hydrate up to `MAX_SESSIONS` sessions + exercises. Throttle limits abuse; does not remove sync cost. |
| **Suggested fix** | Queue generate-to-storage (physio export pattern) or true chunked stream; short-lived signed download URL; cap/notify oversized graphs. |

### N2 · Exercise-program PDF still sync on Livewire request · NEW
| | |
|--|--|
| **Severity** | Medium–High |
| **Prompts** | 85, 86 |
| **Where** | `ManagesSessionPanelExercises::downloadExerciseProgram` (~89–112); `ExportExerciseProgramAction` (`Pdf::loadView`) |
| **Problem** | DomPDF + `ExportResponse::streamPdf` runs on the physio session Livewire request (sibling of P8-01). Size gate exists (`ExerciseProgramTooLargeException`) but work is still sync. |
| **Suggested fix** | Queue generate-to-storage + signed download, or keep sync only under the hard size gate with busy-button + dedicated throttle. |

### P8-02 · Public contact form sends mail on the request path
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 85, 87 |
| **Where** | `ContactSubmissionService.php` (~22–40); `ContactController.php` |
| **Problem** | After persist, `Mail::…->send(...)` runs inline. SMTP latency blocks the public POST. Waiting-list path correctly skips mail. |
| **Suggested fix** | Persist → queue `SendContactFormMailJob` → return immediately; retry on failure. |

### P8-03 · Admin create/resend WhatsApp synchronous
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 85, 87, 91 |
| **Where** | `CreateTherapistWithSubscriptionAction.php`; `AdminCreatePatientAction.php`; `SendLoginReadyMessageAction.php` (~54–60); `ResendTherapistActivationAction` / `SendTherapistActivationMessageAction` |
| **Problem** | Twilio `messageChannel->send()` runs inside Livewire/admin request for “create with password” and activation resend. Event-based therapist creation already queues a listener; these paths do not. |
| **Suggested fix** | Dispatch `ShouldQueue` jobs for login-ready / resend WhatsApp; UI success = “queued”. |

### P8-04 · OpenAI client: 90s timeout, no circuit breaker
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 53, 91, 94 |
| **Where** | `OpenAiResponsesClient.php` (`TIMEOUT_SECONDS = 90`) |
| **Problem** | Fail-and-throw only. No open/half-open breaker or concurrency cap. Provider outage can pin queue workers for 90s each. |
| **Suggested fix** | Circuit breaker + shorter connect timeout + limited concurrency; fast-fail to “brief unavailable” after N failures. |

### P8-05 · Twilio REST client recreated per send
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 90 |
| **Where** | `AutomationServiceProvider.php` (`bind`, not singleton, ~15); `WhatsAppChannel.php` `resolveClient()` |
| **Problem** | Each resolve builds a new channel; `new Client(sid, token)` per send. Reminder fan-out and sync admin sends pay setup repeatedly. |
| **Suggested fix** | `singleton` for `IMessageChannel` / share one `Twilio\Rest\Client`. |

### P8-06 · Patient PDF routes lack rate limits ✅
| | |
|--|--|
| **Severity** | Medium → **FIXED** |
| **Evidence** | Same as P5-03 (`throttle:pdf-exports`). |

### Phase 8 — already in good shape
Physio/admin bulk exports queued on `exports`; case-agent brief generation queued; outbound HTTP timeouts present for Turnstile/Whish/Maps/OpenAI; nginx immutable headers for hashed `/build/assets/`.

---

## Phase 9 — Measurement, monitoring & budgets

*Prompts 95–100. Unchanged — still open.*

### P9-01 · No real-user performance monitoring (RUM)
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 95 |
| **Where** | Repo-wide search: no Web Vitals / RUM instrumentation in app JS or config |
| **Problem** | No LCP / CLS / INP / TTFB collection from real panel users — regressions are invisible until complained about. |
| **Suggested fix** | Lightweight RUM (e.g. `web-vitals` → existing analytics/log sink) on Admin/Physio/Patient shells; segment by panel + route. |

### P9-02 · No Lighthouse / lab baseline in repo workflow
| | |
|--|--|
| **Severity** | Low–Medium |
| **Prompts** | 96–99 |
| **Where** | No CI job or documented lab baseline for key routes (login, physio patients, case detail, analysis, public home) |
| **Problem** | No automated capture of render-blocking / unused CSS / CLS opportunities on hot routes. |
| **Suggested fix** | Run Lighthouse (or equivalent) on the five hot routes; fix top opportunities; store before/after in this folder. |

### P9-03 · No performance budget in CI
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 100 |
| **Where** | No `bundlesize` / size-limit / asset-weight gate in CI configs |
| **Problem** | Panel CSS/JS weight can regress silently (watch **N4** form-modal + future page CSS). |
| **Suggested fix** | Budget hashed `/build` + critical panel CSS totals; fail or warn on PR when thresholds regress. |

---

## Phase summary (2026-10-25)

| Phase | Area | Remaining (OPEN + PARTIAL + NEW) | Highest severity left |
|------:|------|----------------------------------:|------------------------|
| 1 | Frontend rendering | 1 PARTIAL + 1 NEW | Medium |
| 2 | Perceived loading UX | 0 | — |
| 3 | Images / fonts / media | 0 | — |
| 4 | Bundles / build | 1 NEW residual | Low–Medium |
| 5 | Network / API | 1 NEW | Medium |
| 6 | Caching | 1 PARTIAL + 2 OPEN | High |
| 7 | Database | 12 OPEN | High |
| 8 | Backend / concurrency | 5 OPEN + 1 NEW | High |
| 9 | Measurement | 3 OPEN | Medium |

**Still actionable:** ~26 (22 prior open + 2 partial + 4 new; partials counted once).  
**Closed since 2026-10-03:** 17.

---

## Suggested fix waves (updated)

### Wave A — Done (2026-10-03 → 2026-10-25)
- ✅ P4-01…P4-04 — scope CSS/JS; delete dead ApexCharts/GSAP  
- ✅ P1-02…P1-05 — create-exercise blur, lazy modals, scroll throttle  
- ✅ P2-01, P2-02 — defer SurveyJS / gate Chart.js  
- ✅ P3-01…P3-03 — WebP logos, self-host Literata, lazy pain-map  
- ✅ P5-01…P5-03 — session ownership once, Analysis series out of dehydrate, PDF throttle  

### Wave B — Request path & remorph leftovers (1–3 days)
- P8-02 — queue contact mail  
- P8-03 — queue WhatsApp create/resend  
- P8-01 + **N2** — queue or gate PDFs  
- Finish **P1-01** + **N1** — draft-until-Save  
- P8-04, P8-05 — OpenAI breaker + Twilio singleton  

### Wave C — Data layer & cache correctness
- P7-01 … P7-11 — export N+1, SQL name match, rollup rewrite, indexes, timeouts  
- P6-01 (finish), P6-02, P6-03 — Admin dashboard bust + packed Analysis cache + pending-follow-up cache  
- **N3** / P7-08 — typeahead therapist options  

### Wave D — Guardrails
- P9-01 … P9-03 — RUM + Lighthouse baseline + CI budget  
- **N4** — decide accept vs split `form-modal.css`  

---

## Closed-item index (quick lookup)

| ID | Closed as of |
|----|--------------|
| P1-02, P1-03, P1-04, P1-05 | 2026-10-25 re-audit |
| P2-01, P2-02 | 2026-10-25 re-audit |
| P3-01, P3-02, P3-03 | 2026-10-25 re-audit |
| P4-01, P4-02, P4-03, P4-04 | 2026-10-25 re-audit |
| P5-01, P5-02, P5-03, P8-06 | 2026-10-25 re-audit |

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
