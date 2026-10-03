# TheraLink Performance Findings Report

**Date:** 2026-10-03  
**Method:** Live codebase audit against `performance-audit.md` (prompts 1–100), mapped to Laravel 12 · Filament v4 · Livewire 3 · Alpine · Tailwind.  
**Scope:** Findings only — phases with no actionable issues are noted briefly.  
**Source of truth for stack rules:** `docs/[01] Checkpoints/tech-stack-consistency-audit.md`.

### How to read this

| Severity | Meaning |
|----------|---------|
| **Critical** | User-facing freezes / request-path blocking at scale |
| **High** | Clear waste on hot paths; fix soon |
| **Medium** | Real cost that grows with data or traffic |
| **Low** | Cleanup / hygiene; low current blast radius |

Each finding lists: **problem**, **where**, **suggested fix**, and the related prompt IDs from `performance-audit.md`.

---

## Priority fix order (cross-phase)

1. Stop shipping huge CSS/JS on every panel page (Phase 4).
2. Kill `wire:model.live` on pain sliders / create-exercise fields on huge Livewire pages (Phase 1).
3. Queue sync mail / WhatsApp / patient PDFs off the request path (Phase 8).
4. Fix case-session nested Livewire ownership waterfalls + Analysis public chart state (Phases 5–6).
5. Push hydrate-then-filter / correlated rollups into SQL + cache (Phase 7).
6. Add RUM + CI performance budget (Phase 9).

---

## Phase 1 — Frontend rendering & re-render control

*Prompts 1–13. Stack mapping: Livewire re-renders, Alpine drafts, list virtualization, debounce/throttle, deferred mounts.*

### P1-01 · Pain sliders force full case-detail Livewire remorph ✅
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 1, 2, 3, 6, 11 |
| **Where** | `resources/views/filament/physio/patients/partials/log-session-modal.blade.php` (~74–107); `edit-session-modal.blade.php` (~96, ~125) |
| **Problem** | `wire:model.live` on range inputs (`sessionForm_pain_before` / `_after`) syncs the server on every tick. Parent case detail is a very large Livewire page (~1.6k-line Blade) with many always-mounted modals — each slider move remorphs far more DOM than needed. |
| **Suggested fix** | Alpine local draft + submit via `$wire.*FromClient` on Save (Pattern A edit draft), or at minimum `wire:model.live.debounce.300ms`. Keep tick labels client-side only. |

### P1-02 · Create-exercise fields remorph the exercise library on typing ✅
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 1, 2, 3, 6 |
| **Where** | `resources/views/filament/physio/pages/partials/create-exercise-modal.blade.php` (~48–62+) |
| **Problem** | Create fields use `wire:model.live.debounce.400ms` while the page also hosts the Alpine exercise library grid. Debounce helps, but every pause still remorphs a heavy page. Stack rule: create forms should use `wire:model.blur` + `validateOnly`. |
| **Suggested fix** | Switch create fields to `wire:model.blur` (+ `validateOnly`); reserve `.live` for owner toggles only. Prefer Alpine draft for the modal body if the library island must stay on the same page. |

### P1-03 · Always-mounted heavy modal bodies on case detail ✅
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 5, 12, 13 |
| **Where** | `resources/views/filament/physio/patients/cases/detail.blade.php` (~1383–1389); `…/partials/pain-map-modal.blade.php` (~67–72) |
| **Problem** | Pattern A chrome must stay mounted, but heavy bodies (full pain-map artwork `loading="eager"`, Chart.js, agent brief) load even when closed. Field modals already use B1 lazy mount (`$caseFieldModalsMounted`); pain map does not. PNG fallback ~313KB. |
| **Suggested fix** | Keep `<x-form-modal>` shells always mounted; defer artwork / markers / Chart.js until first open (same B1 flag pattern). Use `loading="lazy"` until open. |

### P1-04 · Admin Patients always mounts full add-patient Livewire island ✅
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 1, 13 |
| **Where** | `resources/views/filament/admin/pages/patients.blade.php` (~587–588); `add-patient-modal.blade.php` (~730 lines) |
| **Problem** | `@livewire(AdminPatientModal::class)` is always in the DOM on the patients list, paying hydrate/render cost even when the user never opens “Add patient”. |
| **Suggested fix** | Mount on first open (B1), or split search vs create into a thinner island. |

### P1-05 · Admin payments row menus: unthrottled scroll listeners ✅
| | |
|--|--|
| **Severity** | Low–Medium |
| **Prompts** | 7, 9 |
| **Where** | `resources/views/filament/admin/livewire/admin-payments-table.blade.php` (~273–289) |
| **Problem** | Per-row `x-init` attaches `scroll` on the table wrap + `scroll.window` with no throttle/rAF while repositioning floating menus. |
| **Suggested fix** | One delegated listener; `requestAnimationFrame` throttle `placePanel`; attach only while a menu is open. |

### Phase 1 — already in good shape (not findings)
Paginated / JSON load-more lists (exercises, patients), delayed `#tl-css-gate` / `tlPageLoader`, FullCalendar dynamic import, analytics chart IntersectionObserver.

---

## Phase 2 — Perceived performance & loading UX

*Prompts 14–24.*

### P2-01 · SurveyJS blocks Admin Templates first paint ✅
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 16, 19, 20 |
| **Where** | `resources/views/components/survey-js-assets.blade.php`; included from `resources/views/filament/admin/pages/templates.blade.php` (~11) |
| **Problem** | Sync load of SurveyJS core (~1.4MB) + UI (~218KB) + CSS (~329KB) with no `async`/`defer` on a list page that may never open the builder. |
| **Suggested fix** | Load on first “Create from Survey” / preview open (`import()` or dynamic script inject). At minimum mark scripts `defer`. |

### P2-02 · Chart.js sync on case detail & income statement ✅
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 19, 20, 42 |
| **Where** | `…/patients/cases/detail.blade.php` (~1389); `…/finance/income-statement.blade.php` (~521) — vs Analysis which already uses `async` (~665) |
| **Problem** | `<x-chart-js-script />` without `async` competes with above-the-fold content. |
| **Suggested fix** | Use `<x-chart-js-script async />` everywhere; gate until chart section is visible (Analysis pattern). |

### Phase 2 — already in good shape
`#tl-css-gate` / `tlPageLoader`, `busy-button`, table/section overlays present via shared loading components. No separate skeleton gap called out beyond deferred-mount items in Phase 1.

---

## Phase 3 — Images, fonts & media

*Prompts 25–35.*

### P3-01 · Dashboard logos still PNG (~96KB) vs WebP (~10KB) ✅
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 25, 28, 29 |
| **Where** | `resources/views/filament/shared/laralcn/sidebar-brand-button.blade.php` (default `Logo-dashboards.png`); `AdminPanelProvider` `brandLogo`; `resources/views/filament/admin/sidebar-brand.blade.php` |
| **Problem** | Admin (and shared default) serve PNG. Shared brand `<img>` lacks explicit width/height (CLS risk). Physio light theme already has a WebP path. |
| **Suggested fix** | Prefer `Logo-dashboards.webp` everywhere; add width/height; keep LCP logo eager once only. |

### P3-02 · Public home: render-blocking Bunny Literata CSS ✅
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 30, 31, 33, 46 |
| **Where** | `resources/views/public/home.blade.php` (~42–44) |
| **Problem** | Manrope is self-hosted with `font-display: swap` (good); Literata comes from `fonts.bunny.net` as a blocking stylesheet. Home may also pull unused shared CSS (e.g. nationality-select) in panel chrome patterns — verify head. |
| **Suggested fix** | Self-host a Literata subset with `font-display: swap`, or load Bunny CSS non-blocking. Drop unused CSS from the marketing head. |

### P3-03 · Pain-map PNG fallback downloaded eagerly ✅
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 27, 28 |
| **Where** | `pain-map-modal.blade.php` with `loading => eager`, `variant => full` |
| **Problem** | Closed modal still eager-loads large artwork (~313KB PNG fallback path). |
| **Suggested fix** | Covered with P1-03: lazy until first open; keep AVIF/WebP sources. |

---

## Phase 4 — JavaScript, bundles & build

*Prompts 36–46.*

### P4-01 · Admin shell ships case-detail CSS on every page ✅
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 36, 38, 46 |
| **Where** | `resources/views/filament/admin/styles.blade.php` (~9–12) |
| **Problem** | Every Admin page loads `patientCaseDetail.css` (~68KB) + `admin-dashboard.css` + `form-modal.css` (~68KB) in head chrome. Case-detail CSS is not needed for Therapists / Payments / Analytics / etc. |
| **Suggested fix** | Page-scope via a registry (mirror `PhysioStyleRegistry`). Keep only true global chrome in the panel head. |

### P4-02 · Physio patient list loads full case-detail CSS bundle ✅
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 36, 38, 46 |
| **Where** | `app/Filament/Physio/Support/PhysioStyleRegistry.php` (~108–120) — `PatientsList` / profile hops resolve `BUNDLE_CASE_FULL`; `resources/views/filament/physio/styles.blade.php` always includes `mobile-flow.css` |
| **Problem** | List/profile pay for ~68KB case-detail + PCD components + modals even before opening a case. |
| **Suggested fix** | Thin “patient chrome” bundle for list/profile; `BUNDLE_CASE_FULL` only on case detail; move `mobile-flow.css` onto mobile patient routes. |

### P4-03 · Admin panel-wide exercise + therapist-create JS ✅
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 36, 40, 42 |
| **Where** | `resources/views/filament/admin/partials/exercise-page-scripts.blade.php`; `form-modal-scripts` / `therapist-create-form.js` (~20KB) loaded panel-wide |
| **Problem** | Exercise library scripts (~9–15KB each ×3) and therapist-create form JS load on every Admin visit via HEAD/SCRIPTS hooks. |
| **Suggested fix** | Register only on Exercises / ExerciseDetails / Therapist create pages. |

### P4-04 · Dead vendor weight still shipped in `public/` ✅
| | |
|--|--|
| **Severity** | Low |
| **Prompts** | 37, 39, 43 |
| **Where** | `public/js/app/components/apexcharts.js` (~517KB, stack forbids ApexCharts); `public/js/vendor/gsap/` (home uses `public-home.js`, not GSAP) |
| **Problem** | Unused vendor trees inflate deploy/CDN cache and confuse future work. |
| **Suggested fix** | Delete unused vendor trees after confirming no runtime references. |

---

## Phase 5 — Network & API efficiency

*Prompts 47–59.*

### P5-01 · Case session panel: nested Livewire ownership waterfall ✅
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 49, 50, 51, 56 |
| **Where** | `CaseSessionPanel.php` mount; children `SessionTreatmentSection`, `SessionAssignedTemplates`, `SessionExerciseLogModal`, `SessionPaymentModal` (each ~45–118); blade mounts at `case-session-panel.blade.php` (~364–368, ~652–670) |
| **Problem** | Selecting a session mounts parent + four children. Each child repeats `authorizePatientOwnership` → `findForTherapist` → `findForPatient` → `authorizeSessionBelongsToCase` → `findById` — roughly 5× the same ownership DB work per selection. Exercise-log / payment modals need not mount until opened. |
| **Suggested fix** | Authorize once in parent; pass `#[Locked]` IDs; lazy-mount modal islands; optional request-scoped resolved context if children must re-check. |

### P5-02 · Analysis / Admin Analytics keep large series in public Livewire state ✅
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 47, 48, 59 |
| **Where** | `app/Filament/Physio/Pages/Analysis.php` (~53–101, load methods ~221–349); `app/Filament/Admin/Pages/Analytics.php` (~39–56, ~132–144) |
| **Problem** | Public props (`statCards`, `unbookedPatients`, `exerciseUsage`, `bodyAreas`, `chartPayload`, …) dehydrate/rehydrate on every Livewire round-trip after charts load — even for unrelated interactions. |
| **Suggested fix** | Keep series server-side (cache keyed by therapist+period) or one-shot JSON into Chart.js with `wire:ignore`; clear/`unset` heavy props after client paint; avoid public arrays for series. |

### P5-03 · Patient PDF routes lack expensive-endpoint throttle ✅
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 52, 92 (also Phase 8) |
| **Where** | `PatientPanelProvider.php` (~75–102); contrast exercise JSON `throttle:60,1` in `routes/web.php` |
| **Problem** | DomPDF view/download only has panel auth — no dedicated rate limit. Repeated hits force expensive renders. |
| **Suggested fix** | `throttle:pdf-exports` (e.g. 5–10/min/user); prefer cached rendered artifacts. |

---

## Phase 6 — Caching strategy

*Prompts 60–68.*

### P6-01 · Admin analytics / dashboard: TTL-only, almost no write invalidation
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 60, 63, 64, 75 |
| **Where** | `AdminAnalyticsService.php` (~25, ~50–107); `AdminDashboardService.php` (~15–72); only `BustAdminBillingCacheListener` forgets `revenue:availability` |
| **Problem** | Summary/growth/subscriptions/limits use ~120s `remember`. Therapist/patient/storage mutations can leave stale dashboards until TTL. Physio analytics already uses versioned keys + observers — Admin does not. |
| **Suggested fix** | Versioned keys or targeted `forget` on therapist/patient/payment/storage writes (mirror `AnalyticsRepository::incrementCacheVersion`). |

### P6-02 · Physio Analysis cold path: many separate cached metrics
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 60, 62, 65 |
| **Where** | `Analysis.php` (~236–268, ~308–328); `AnalyticsRepository.php` many `rememberForPeriod` keys |
| **Problem** | First paint fans out ~8+ service calls; each metric is its own Redis key/query. Cold cache = serial heavy SQL; warm = many Redis round-trips. |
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

*Prompts 69–84.*

### P7-01 · Therapist ZIP export N+1 nested `load()` per injury
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 70, 76 |
| **Where** | `app/Domains/Exports/Actions/GenerateTherapistExportAction.php` (~101–130) |
| **Problem** | Chunked patients eager-load top-level relations, then each injury runs a separate `$injury->load([...])`. Progress is also `save()`d per patient. |
| **Suggested fix** | Eager-load nested injury relations on the chunk (`$patients->load([...])` with constrained nested relations). Throttle progress writes (every N patients / chunk). |

### P7-02 · Exact-name patient match hydrates full caseload, filters in PHP
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 71, 80 |
| **Where** | `PhysioPatientListRepository::listOwnedPatientIdsByExactFullName` (~416–434); caller `AppointmentFieldGuard` (~50) |
| **Problem** | Loads all owned patients + users, then filters by `fullName()` in PHP. |
| **Suggested fix** | Push equality into SQL (`LOWER(TRIM(CONCAT(...))) = ?`) with `LIMIT` (e.g. 2 for ambiguity), or a normalized name column + index. |

### P7-03 · Dashboard / briefing open-case rollup: correlated subqueries
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 74, 75, 78 |
| **Where** | `PatientCaseMetricsRepository.php` `openCaseActivityQuery` (~283–325); Dashboard (~68–77); `GetDailyBriefingAction` (~68) |
| **Problem** | Hot path rebuilds open cases with per-row `selectSub(MAX(session_date))` and `selectSub(MAX(appointment date))`. |
| **Suggested fix** | Rewrite with JOINs / pre-aggregated subqueries; cache (P6-03); consider summary table if caseloads grow. |

### P7-04 · Subscription expiry job: load-all then PHP filter
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 69, 80 |
| **Where** | `SubscriptionExpiryService.php` (~82–101) |
| **Problem** | `TherapistProfile::…->whereNotNull('subscription_ends_at')->get()` then PHP `resolveNotificationType`. No index on `subscription_ends_at` in create migration. |
| **Suggested fix** | Constrain `subscription_ends_at` to notification windows in SQL; add index (optionally partial `WHERE subscription_ends_at IS NOT NULL`). |

### P7-05 · Admin audit / system activity: OFFSET + full COUNT
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 73, 74 |
| **Where** | `AuditLogRepository.php` (~111–121); `SystemActivityAdminService.php` (~175–180) |
| **Problem** | Growing `audit_logs` lists use `count()` + `skip(($page-1)*$perPage)`. Deep pages scan/skip. |
| **Suggested fix** | Keyset pagination on `(created_at, id)`; avoid exact total or approximate/cap without deep OFFSET. |

### P7-06 · Notification inbox OFFSET without matching sort index
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 69, 72, 73 |
| **Where** | `NotificationRepository.php` (~95–108); migrations create + unread indexes cover `(to_user_id, status)` / `(to_user_id, read_at)`, not inbox sort |
| **Problem** | List is `orderByDesc('created_at')->skip()->take()`; indexes don’t match sort key. Base query also ORs `user_id` / `to_user_id`. |
| **Suggested fix** | Composites e.g. `(to_user_id, created_at DESC)`, `(user_id, created_at DESC)`; prefer cursor/`WHERE created_at < ?`. |

### P7-07 · Pending-follow-up mapping SELECT * + encrypted columns
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 71 |
| **Where** | `PatientCaseMetricsRepository.php` (~345–349) |
| **Problem** | Needs id/file_no + name/initials, but loads full `Patient` (many encrypted casts) and full `user`. Sibling `mapPatientRollup` already narrows columns. |
| **Suggested fix** | Narrow selects: `get(['id','user_id',...])` + `user:id,first_name,...`. |

### P7-08 · Unbounded admin therapist select lists
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 71, 80 |
| **Where** | `TherapistUserSelectRepository.php` (~13–98) |
| **Problem** | `->get()` with no limit; labels sorted in PHP. Grows with every therapist. |
| **Suggested fix** | SQL `ORDER BY` + pagination/typeahead (pattern already in `suggestTherapistsForAdminFilter`). |

### P7-09 · Template response list unbounded
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 80 |
| **Where** | `FormEntryRepository::listCaseUsagesForTemplate` (~130–135); `ManagesTemplateResponses` (~87–90) |
| **Problem** | Unbounded `->get()` with injury/patient for Filament responses UI. |
| **Suggested fix** | Paginate or hard-cap (same spirit as `CASE_LIST_MAX = 50`). |

### P7-10 · Unbooked-patients export path unbounded
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 78, 80 |
| **Where** | `AnalyticsRepository.php` (~499–509) |
| **Problem** | UI caps at 25; export calls with `limit = null`. |
| **Suggested fix** | Soft cap (like `BATCH_PENDING_FOLLOW_UPS_MAX`) or stream/chunk export. |

### P7-11 · No database statement timeout configured
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 84 |
| **Where** | `config/database.php` pgsql connection (~86–99) — no `statement_timeout` |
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
| **Where** | `PatientPanelProvider.php` (~75–102); `PatientExportController.php` (~50–56, ~85–91); `RenderPatientCaseReportAction.php` (~22–48); `ExportResponse.php` (~23–31) |
| **Problem** | DomPDF (`Pdf::loadView` + `$pdf->output()`) on the request thread; `streamDownload` still echoes a fully built binary. Case reports hydrate up to `MAX_SESSIONS` sessions + exercises. |
| **Suggested fix** | Queue generate-to-storage (physio export pattern) or true chunked stream; short-lived signed download URL; cap/notify oversized graphs. |

### P8-02 · Public contact form sends mail on the request path
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 85, 87 |
| **Where** | `ContactSubmissionService.php` (~22–40); `ContactController.php` (~42–61) |
| **Problem** | After persist, `Mail::…->send(...)` runs inline. SMTP latency blocks the public POST. Waiting-list path correctly skips mail. |
| **Suggested fix** | Persist → queue `SendContactFormMailJob` → return immediately; retry on failure. |

### P8-03 · Admin create/resend WhatsApp synchronous
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 85, 87, 91 |
| **Where** | `CreateTherapistWithSubscriptionAction.php` (~217–218); `AdminCreatePatientAction.php` (~308); `SendLoginReadyMessageAction.php` (~54–60); `ResendTherapistActivationAction` / `SendTherapistActivationMessageAction` |
| **Problem** | Twilio `messageChannel->send()` runs inside Livewire/admin request for “create with password” and activation resend. Event-based therapist creation already queues a listener; these paths do not. |
| **Suggested fix** | Dispatch `ShouldQueue` jobs for login-ready / resend WhatsApp; UI success = “queued”. |

### P8-04 · OpenAI client: 90s timeout, no circuit breaker
| | |
|--|--|
| **Severity** | High |
| **Prompts** | 53, 91, 94 |
| **Where** | `OpenAiResponsesClient.php` (`TIMEOUT_SECONDS = 90`, ~79–90); jobs call this from workers |
| **Problem** | Fail-and-throw only. No open/half-open breaker or concurrency cap. Provider outage can pin queue workers for 90s each. |
| **Suggested fix** | Circuit breaker + shorter connect timeout + limited concurrency; fast-fail to “brief unavailable” after N failures. |

### P8-05 · Twilio REST client recreated per send
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 90 |
| **Where** | `AutomationServiceProvider.php` (`bind`, not singleton, ~13–16); `WhatsAppChannel.php` `resolveClient()` (~98–104) |
| **Problem** | Each resolve builds a new channel; `new Client(sid, token)` per send. Reminder fan-out and sync admin sends pay setup repeatedly. |
| **Suggested fix** | `singleton` for `IMessageChannel` / share one `Twilio\Rest\Client`. |

### P8-06 · Patient PDF routes lack rate limits ✅
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 92 |
| **Where** | Same as P5-03 |
| **Problem / fix** | See P5-03. |

### Phase 8 — already in good shape
Physio/admin bulk exports queued on `exports`; case-agent brief generation queued; outbound HTTP timeouts present for Turnstile/Whish/Maps/OpenAI; nginx immutable headers for hashed `/build/assets/`.

---

## Phase 9 — Measurement, monitoring & budgets

*Prompts 95–100.*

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
| **Problem** | No automated capture of render-blocking / unused CSS / CLS opportunities on the pages this report flags. |
| **Suggested fix** | Run Lighthouse (or equivalent) on the five hot routes; fix top opportunities; store before/after in this folder. |

### P9-03 · No performance budget in CI
| | |
|--|--|
| **Severity** | Medium |
| **Prompts** | 100 |
| **Where** | No `bundlesize` / size-limit / asset-weight gate in CI configs |
| **Problem** | Panel CSS/JS weight (Phases 1–4) can regress silently. |
| **Suggested fix** | Budget hashed `/build` + critical panel CSS totals; fail or warn on PR when thresholds regress. |

---

## Phase summary

| Phase | Area | Findings | Highest severity |
|------:|------|----------|------------------|
| 1 | Frontend rendering | 5 | High |
| 2 | Perceived loading UX | 2 | High |
| 3 | Images / fonts / media | 3 | Medium |
| 4 | Bundles / build | 4 | High |
| 5 | Network / API | 3 | High |
| 6 | Caching | 3 | High |
| 7 | Database | 12 | High |
| 8 | Backend / concurrency | 6 | High |
| 9 | Measurement | 3 | Medium |

**Total actionable findings:** ~41 (some cross-listed once under a primary phase).

---

## Suggested fix waves

### Wave A — Quick wins (1–2 days)
- P4-01, P4-02, P4-03, P4-04 — scope CSS/JS; delete dead ApexCharts/GSAP  
- P1-01, P1-02 — stop live remorphs  
- P2-01, P2-02 — defer SurveyJS / async Chart.js  
- P3-01 — WebP logos + dimensions  
- P8-02 — queue contact mail  

### Wave B — Hot-path structure (3–5 days)
- P5-01 — case session ownership once  
- P5-02 — Analysis chart state out of Livewire dehydrate  
- P1-03, P1-04 — lazy heavy modal bodies  
- P8-01, P8-03 — queue PDFs + WhatsApp  
- P8-04, P8-05 — OpenAI breaker + Twilio singleton  

### Wave C — Data layer & cache correctness
- P7-01 … P7-11 — export N+1, SQL name match, rollup rewrite, indexes, timeouts  
- P6-01, P6-02, P6-03 — Admin invalidation + packed Analysis cache  

### Wave D — Guardrails
- P9-01 … P9-03 — RUM + Lighthouse baseline + CI budget  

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

*Report generated from a live code audit of the workspace. Re-run this checklist after Wave A/B before treating any item as closed.*
