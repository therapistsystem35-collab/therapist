# Broader-view performance audit

**Date:** 2026-09-13 (re-verified **2026-09-19** against `3b80315c`)  
**Scope:** TheraLink codebase (`app/`, `database/migrations/`, `config/`, `resources/views/` Livewire surfaces, queue/cache defaults)  
**Method:** Fresh static scan of hot paths only. **No prior checkpoint reports, plans, or audit markdown were read.** Re-verify: code scan only (no APM).  
**Lens:** System-wide performance risk at growth (more therapists, more patients, denser calendars, larger clinical histories) — not a micro-optimization pass on one page.  
**Fix status:** Phase 1 (§1) ✅. Phase 3 (§2) ✅. Phase 4 (§5 select + injury index) ✅. Phase 5 (§4 broadcast) ✅. Phase 6 Analysis + clinical Livewire + badges (§3, §6, §7) ✅. Phases 2, 7 — **mostly ⚠️ still open**. Other partial landings: physio export queue, cursor patient list. See tracker below.

---

## Verdict

The product already shows intentional performance work in several places (cursor-paginated patient lists, appointment month aggregates, versioned analytics/finance caches, queued ZIP exports). The remaining risk is **concentration**: a few unbounded or PHP-side workflows will dominate cost as the patient-user population and clinical history grow, while Livewire request chatter and encrypted-column hydration quietly tax every interactive panel.

Highest leverage themes (status **2026-09-19**):

1. ✅ **Global in-memory patient-user candidate set** for Add Patient search — replaced with SQL-bounded directory search (no `system:patients_user_list`)
2. ✅ **Analytics / inactive-patient pipelines that hydrate then filter in PHP** — SQL inactivity predicate + UI `LIMIT` / export full set
3. ✅ **Analysis Livewire chart fan-out** — deferred `chartPayload`; summaries on first paint; clinical islands B1-gated (§6 ✅); sidebar badges 45s + COUNT cache (§7 ✅)
4. ⚠️ **Cache versioning without key GC** (stale metric keys accumulate)
5. ⚠️ **Infra defaults that fall back to DB for cache/session/queue** if Redis is not wired

---

## Risk heatmap (broader view)

| Area | Severity | Scale trigger | Status | Notes |
|------|----------|---------------|--------|-------|
| Add Patient search (`searchDirectoryUsers`) | **Critical** | Total patient-role users system-wide | ✅ | SQL-bounded + `LIMIT`; phone-only + multi-criteria; batched `patients` `whereIn`; `users.role` index |
| Physio Analytics inactive patients | **High** | Therapist roster size | ✅ | SQL inactivity filter + UI `LIMIT` 25; export unbounded |
| Physio Analytics page mount | **High** | Every period change | ✅ | Summaries first; deferred single `chartPayload` |
| Broadcast notifications | **High** | Audience size | ✅ | Chunked jobs (250) + bulk `insert`; UI confirm for bulk |
| Encrypted clinical columns | **High** | Any list/detail hydrate | ✅ list | Physio patient + case list allowlists; detail hydrates still decrypt by design |
| Nested Livewire on case / medical history | **Medium–High** | Page complexity | ✅ | B1 tab/session/field-modal mounts + request memo; Alpine one-host won’t-fix |
| Sidebar badge `wire:poll` (15s) | **Medium** | Concurrent open tabs | ✅ | `45s` + 15s COUNT cache; export 3s poll scoped |
| Phone backfill fallbacks (`phone_normalized` null) | **Medium** | Unbackfilled rows | ⚠️ | Still `get()` then PHP match |
| Injuries indexes for therapist analytics | **Medium** | Appointment/case volume | ✅ | `(therapist_id, status)` + `(therapist_id, injury_date, end_date)` |
| Audit log time-range browsing | **Medium** | Log growth | ✅ | `audit_logs_created_at_index` |
| Sync DomPDF paths (when hit on request) | **Medium** | Case/report size | ⚠️ partial | Physio exports queued ✅; admin/patient-portal sync ⚠️ |
| Config defaults (`CACHE_STORE`/`SESSION`/`QUEUE` → database) | **Medium** | Misconfigured env | ⚠️ | No prod fail-closed |
| Versioned cache bust (`Cache::increment`) | **Medium** | Write-heavy therapists | ⚠️ | Pattern unchanged |
| Appointment calendar range loads | **Low–Medium** | Dense schedules | ✅ ok | Month aggregate healthy |
| Patient / Admin list pages | **Low** | Roster growth | ✅ ok | Cursor/offset pagination present |

---

## Findings

### 1. Critical — Global patient-user search loads the entire role set into PHP — ✅ CLOSED

**Status (2026-09-19):** ✅ Closed. `PhysioPatientListRepository::searchDirectoryUsers()` runs a constrained OR on `phone_normalized` / name / DOB / email with `LIMIT` (callers pass `MAX+1` for toomany). `system:patients_user_list` full-hydrate cache removed. Patient existence for result cards is one `whereIn` via `patientsForTherapistByUserIds()`. `users.role` index added. Admin Add Patient search uses the same repository path.

**Where (was)**

- `PhysioPatientListRepository::allUsersWithPatients()` — cached `User::query()->where('role', Patient)->get()` under `system:patients_user_list` (TTL 120s)  
- `PatientSearchService::search()` — filtered that collection in PHP; N+1 `Patient::…->first()` per match  
- Admin `searchUsersForCreate` duplicated the full role hydrate  

**Why it hurt**

- Cost scaled with **platform-wide** patient accounts, not the therapist’s roster  
- Eloquent hydrated full models (including encrypted `address` cast) into the cache payload  
- Cache stampede risk every 2 minutes under concurrent Add Patient usage  
- N+1 patient-row lookups after filtering  

**Fix**

- SQL-bounded directory search + `LIMIT` (no global `User` collection cache)  
- Narrow select (excludes encrypted `address`)  
- Batch therapist patient links with `whereIn`  
- Index `users.role`  

**Still open (separate medium):** null-`phone_normalized` PHP fallbacks in `UserPhoneComparableQuery` after backfill gaps.

---

### 2. High — Inactive patients analytics: hydrate-all then filter in PHP — ✅ CLOSED

**Status (2026-09-19):** ✅ Closed. `AnalyticsRepository::fetchInactivePatients()` pushes the 30-day inactivity predicate into SQL (`COALESCE(MAX(completed appointment date), created_at::date) < cutoff`), selects narrow columns, caps Analysis UI at `UI_INACTIVE_LIST_LIMIT` (25) with accurate `flagged_count`, and keeps the full set on `getInactivePatientsForExport()` / analytics PDF+Excel.

**Where (was)**

- `AnalyticsRepository::fetchInactivePatients()`  
  - `Patient::…->with(['user'])->withCount(…)->withMax(…)->whereHas(open injuries)->get()`  
  - then `->filter()` / `->sortBy()` / `->map()` in PHP  

**Why it hurt**

- Every patient with an active case was loaded even if most were active recently  
- `withMax` / `withCount` / `whereHas` amplified memory and decrypt work on related user fields  

**Fix**

- SQL inactivity predicate + `ORDER BY` last activity  
- UI list `LIMIT` 25; badge uses separate `COUNT(*)`  
- Export / multi-sheet analytics use unbounded SQL-filtered fetch  

---

### 3. High — Physio Analysis page is a multi-metric fan-out on every period change — ✅ CLOSED

**Status (2026-09-19):** ✅ Closed for Analysis payload. First paint loads summaries only (`statCards`, `caseCompletionRate`, `inactivePatients`, `keyInsight`, `metricAccess`). Chart series load via deferred `loadChartSeries()` into one `chartPayload` bag (browsers: `queueMicrotask` → `$wire.loadChartSeries()`; tests: sync). Per-chart public Livewire props removed.

**Where (was)**

- `Filament\Physio\Pages\Analysis::loadAnalytics()` on mount and every period/date change  
- Public Livewire properties held full chart payloads (`bookedVsCompleted`, `appointmentStatus`, …)  
- Cold miss ran every metric query in one request  

**Why it hurt**

- Livewire re-serialized large public arrays on each interaction  
- Chart islands used `wire:ignore`, but PHP component state still carried the series  

**Fix**

- Primary `loadAnalytics()`: summaries + feature flags only  
- Deferred `loadChartSeries()`: single `chartPayload` for Chart.js + legends  
- Locked metrics stay null inside the pack (`locked.*`) so Starter plans never serialize gated series  

**Still open (Phase 6 remainder):** clinical Livewire islands (§6) and badge poll (§7).

---

### 4. High — Broadcast job: O(n) inserts, O(n) job payload — ✅ CLOSED

**Status (2026-09-19):** ✅ Closed. `BroadcastNotificationAction` dispatches one job per `RECIPIENT_CHUNK_SIZE` (250) recipients. Each `BroadcastNotificationsJob` bulk-inserts via `NotificationRepository::bulkCreateAdminBroadcast()` (falls back to per-recipient create only if the batch insert fails). Admin UI already requires confirm for bulk audiences (`BroadcastAudience::isBulk()`).

**Where (was)**

- `BroadcastNotificationAction` resolved all recipient IDs then dispatched one `BroadcastNotificationsJob`  
- Job looped `foreach` → `create()` — no chunked bulk insert  

**Why it hurt**

- “All patients” / “all therapists” became a huge serialized job + long timeout window  
- Unread badges and inboxes felt the write burst immediately  

**Fix**

- Chunked job dispatch (bounded payload per job)  
- Single `INSERT` per chunk  
- Bulk-audience confirmation retained in Admin Notifications UI  

---

### 5. High — Encryption tax is systemic (by design, but still a performance budget) — ✅ CLOSED (list discipline)

**Status (2026-09-19):** ✅ Physio patient list/picker/recent/typeahead use `LIST_COLUMNS` (no clinical encrypted casts) + narrow `user` columns (no `address`). ✅ Case list (`InjuryRepository::listForPatient`) uses `CASE_LIST_COLUMNS` (keeps UI-needed `cause`; skips `diagnose` / notes / activities / discharge / …). ⚠️ Detail/form hydrates and any *selected* encrypted column (e.g. case-card `cause`) still decrypt by design.

**Where (casts `'encrypted'`)**

- `Patient` — many clinical/PII fields  
- `Injury` — complaint, notes, diagnose, discharge, activities, …  
- `WorkoutSession`, medical/surgical/medication histories, `FormAnswer.value`, `User.address`  

**Why it hurts**

- Every hydrate decrypts selected attributes in PHP  
- Ciphertext cannot use normal B-tree search; any future “search inside notes” would force decrypt-all  
- List endpoints that `select *` on patients/injuries pay decrypt cost for fields the UI never shows  

**Done (2026-09-19)**

- Strict column `select()` on physio patient list/card/search queries and patient-profile case list  
- Never search encrypted columns in SQL; searchable facets stay plain + indexed  

---

### 6. Medium–High — Nested Livewire trees on clinical pages — ✅ CLOSED (B1 + memo)

**Status (2026-09-19):** ✅ Case detail mounts at most one `CaseSessionPanel` (no adjacent prefetch). ✅ Medical history / subjective defer island mounts until first tab open (`loadedTabs`, TherapistDetails pattern). ✅ Request-scoped memo for `PatientService::findForTherapist` / `InjuryService::findForPatient` (exists check replaces list-all guard). ✅ `PatientCaseFieldModals` + session exercise/payment modals mount on first open only. **Won’t fix:** collapsing MH/subjective islands into one Alpine host (redesign; B1 deferral covers cold-load cost).

**Where**

- Case detail Blade mounts `CaseSessionPanel` + `PatientCaseFieldModals`; session panel mounts exercise/payment modals  
- Medical history folder mounts multiple section Livewires (general / rehab / surgical / medications)  
- Subjective info mounts overview + clinical intake sections  

**Why it hurts**

- Each child is a separate Livewire component lifecycle (boot, dehydrate, morph)  
- Case detail also uses computed `getPatientProperty` / `getCaseProperty` that re-fetch/load relations when accessed — correct for avoiding public model state, but easy to multiply queries per request if many methods touch `$this->patient` / `$this->case`  

**Done (2026-09-19)**

- B1: don’t mount heavy panels until needed (session selected-only; MH/subjective tab islands; field modals + session exercise/payment modals on first open)  
- Request-level memoization for patient/case finds across nested islands (`RequestMemo`)  
- `getCaseProperty` uses `loadMissing` instead of re-`load`  

---

### 7. Medium — Continuous sidebar polling — ✅ CLOSED

**Status (2026-09-19):** ✅ Badge poll lengthened to `wire:poll.visible.45s`. ✅ Unread/unviewed COUNTs cached 15s (`NotificationUnreadCountCache` per user; `ContactUnviewedCountCache` admin-wide); busted on mark-read / view / delete / notify / broadcast chunk. Therapist export `wire:poll.3s` while in progress unchanged (acceptable).

**Where**

- `resources/views/livewire/notification-badge.blade.php` — `wire:poll.visible.45s="refresh"`  
- Same pattern for contact-submission badge  
- Therapist export progress uses `wire:poll.3s.keep-alive` while in progress (acceptable, scoped)  

**Why it hurts**

- Every open panel tab with a visible sidebar issues a Livewire round-trip + unread COUNT every poll  
- Multiplies with concurrent therapists/admins  

**Done (2026-09-19)**

- Lengthened visible poll (15s → 45s)  
- Short unread/unviewed COUNT cache (15s) with mutation busts  

---

### 8. Medium — Schema gaps that will show up under analytics load — ✅ CLOSED

**Status (2026-09-19):** ✅ `injuries(therapist_id, status)`. ✅ `injuries(therapist_id, injury_date, end_date)`. ✅ `users.role` (`users_role_idx`, Phase 1). ✅ `audit_logs(created_at)`.

| Table / query pattern | Observation |
|----------------------|-------------|
| `injuries` | ✅ `(therapist_id, status)` + `(therapist_id, injury_date, end_date)` for therapist analytics status/date filters |
| `users.role` | ✅ `users_role_idx` |
| `audit_logs` | ✅ `audit_logs_created_at_index` for time-ordered admin browsing / since-counts |
| `appointment_schedules` | Strong: `(therapist_id, date)`, `(therapist_id, status)`, `(date, time, status)`, `patient_id` — calendar path is comparatively healthy |
| Name search | Trigram + metaphone migrations exist — good for SQL search paths that use them; Add Patient path is SQL-bounded (Phase 1) |

---

### 9. Medium — Versioned cache bust leaves orphaned keys until TTL — ⚠️ OPEN (accepted pattern)

**Status (2026-09-19):** ⚠️ Still `Cache::increment` on analytics / finance / patient-list busts. Correct for correctness; monitor store size.

**Where**

- `AnalyticsRepository::bustAnalyticsCache()` → `Cache::increment(version)`  
- Same pattern: finance stat cards, physio patient list version invalidator  

**Why it matters**

- Correct for correctness; each bust abandons prior version keys until TTL (analytics ~120s, inactive 300s, etc.)  
- High write therapists (appointments/sessions) churn versions → temporary cache bloat, especially if `CACHE_STORE=database`  

**Direction**

- Prefer Redis + reasonable TTLs (already short)  
- Avoid busting on every trivial touch if a metric does not depend on that write  
- Monitor cache store size under load tests  

---

### 10. Medium — Request-path PDF/Excel vs queued exports — ⚠️ partial

**Status (2026-09-19):** ✅ Physio ZIP/PDF/Excel go through `RequestPhysioExportAction` / exports queue. ⚠️ Admin patients Excel, admin analytics stream, contact CSV, and patient-portal case PDF remain sync on HTTP.

**Healthy**

- Physio/Therapist ZIP exports: queued (`GeneratePhysioExportJob` / therapist export, dedicated `exports` connection, chunked patient processing, 1800s timeout)  
- Analysis inactive-patient export goes through `RequestPhysioExportAction`  

**Watch**

- DomPDF/Excel actions (`ExportCaseReportAction`, income statement, appointment day/week/month, admin analytics stream) are CPU/memory heavy when invoked on the web request path  
- Case report eager-loads sessions + form entries + answers (encrypted values) before PDF render  

**Direction**

- Keep anything multi-patient or multi-chart on the exports queue  
- For single case PDF, enforce max session/answer bounds or stream generation asynchronously if reports grow  

---

### 11. Low–Medium — Other unbounded or growth-sensitive spots — ⚠️ partial

**Status (2026-09-19):** ✅ Dashboard uses limited follow-ups (6). ⚠️ `findAllPendingFollowUpsForTherapist()` still unbounded (batch mail only — OK if never called from UI).

| Spot | Risk |
|------|------|
| `findAllPendingFollowUpsForTherapist()` (no limit) used by monthly neglected-cases command | OK as batch job; dangerous if ever called from UI |
| `ContactSubmissionRepository` / payment repos returning `->get()` for filtered admin lists | Confirm all UI callers paginate |
| `DiscountSubscriptionPlanRepository` / small catalogs `->get()` | Fine while catalogs stay tiny |
| Appointment `getForRange` full hydrate | Fine for a week; avoid reusing for year-long ranges in UI |
| `PatientRepository::searchDropdown` correlated subqueries ×3 per row | Bounded by `limit` (5) — acceptable |
| LIKE `'%term%'` on phone / names in several admin searches | Mitigated where trigram indexes apply; leading-wildcard still costly on large tables |

---

### 12. Infra posture (broader ops view) — ⚠️ OPEN

**Status (2026-09-19):** ⚠️ Config defaults still `database` / `sqlite`. `.env.example` documents Redis but there is **no** production fail-closed boot if drivers stay on database. `CheckDependencyHealth` only pings Redis when already configured as redis.

| Layer | `config` default | Compose / `.env.example` |
|-------|------------------|---------------------------|
| Cache | `database` | `redis` |
| Session | `database` | `redis` |
| Queue | `database` | `redis` |
| DB | `sqlite` in config default | Postgres in real deploys |

**Risk:** Any environment that boots on package defaults (or loses Redis) pushes cache, sessions, and jobs onto the primary DB — amplifying every issue above.

**Exports queue** is separated (`connection = exports`) — good isolation for heavy ZIP/PDF work **when workers are running**.

---

## What already looks solid (keep)

- Physio patient list: cursor pagination + list cache versioning  
- Dashboard recent patients: repository `LIMIT`, not `take` on full list  
- Appointment month view: aggregate counts, not full row hydrate  
- Analytics/admin dashboard metric caching with short TTLs  
- Large therapist data export: `chunkById(50)` with eager loads inside chunk  
- Notification unread indexes (`user_id/to_user_id` + `read_at`)  
- `phone_normalized` index + E.164 path for exact phone lookup  

These are evidence the team already thinks about scale; the audit gaps are mostly **older global-search / PHP-filter leftovers** and **Livewire/encryption systemic costs**.

---

## Recommended measurement plan (before rewriting)

Static scan cannot replace numbers. Validate with:

1. **Blackfire / Clockwork / `telescope` (dev)** on: Add Patient search, Analysis period switch, Case detail open, Patients list page, Admin dashboard  
2. **Postgres `EXPLAIN (ANALYZE, BUFFERS)`** on: inactive-patients SQL (once rewritten), pending follow-ups, analytics `whereHas` open-case counts, notification unread count  
3. **Load sketch:** 10k patient-role users, 500 patients/therapist, 2 years appointments — re-run Add Patient search + Analysis  
4. **Redis memory** after 1 hour of appointment churn (version bust rate)  
5. **Queue depth** on `exports` during concurrent ZIP requests  

Promote findings to “confirmed” only after one of the above shows wall-time or memory pressure.

---

## Phased fix plan (edit this report as you complete)

**Rule:** one phase ≈ one PR. Do Phases 0→4 in order for scale cliffs; 5–7 can follow. Mark ☐ → ✅ here when done (⚠️ = still open after 2026-09-19 re-verify).  
**Overlap:** SEC tenant / Livewire PHI fixes live in `security-performance-broader-audit/[01]` — do not duplicate them here.

### Tracker

| Phase | Findings | Theme | Status |
|------:|----------|-------|--------|
| 0 | — | Measure baselines (search, Analysis, case detail) | ⚠️ |
| 1 | §1 Critical | SQL-bounded Add Patient search (kill global hydrate) | ✅ |
| 2 | §12 / infra | Prod Redis fail-closed for cache/session/queue | ⚠️ |
| 3 | §2 | SQL-ify inactive patients + paginate Analysis list | ✅ |
| 4 | §5, §8 | Encrypted-column `select()` on lists + injury indexes | ✅ |
| 5 | §4 | Chunk / bulk broadcast notification writes | ✅ |
| 6 | §3, §6, §7 | Analysis Livewire shrink + clinical islands + badge poll | ✅ |
| 7 | §8–11 leftovers | Audit-log index, phone null fallbacks, PDF bounds, cache churn | ⚠️ |

---

### Phase 0 — Measure before rewrite ⚠️

**Goal:** Confirm which findings burn wall-time/memory so PRs stay evidence-based.

**Do:** Run the measurement plan above on Add Patient search, Analysis period switch, Case detail open. Capture baseline numbers in a short note under this phase (paste timings here when done).

**Done when:** at least search + Analysis have before-numbers.

---

### Phase 1 — Replace global Add Patient hydrate (§1 Critical) ✅

**Goal:** Cost scales with match quality / `LIMIT`, not platform-wide patient-role count.

**Touch:** `PhysioPatientListRepository::searchDirectoryUsers`, `PatientSearchService::search`, `AdminPatientService::searchUsersForCreate`.

**Done (2026-09-19)**
1. Deleted full `User::…->get()` cache under `system:patients_user_list`.
2. SQL-bounded search (`phone_normalized` / name / DOB / email OR) + `LIMIT`.
3. Batch patient existence with one `whereIn` for result IDs.
4. Added `users.role` index (`users_role_idx`).
5. Feature test asserts directory `users` query is `LIMIT`-bounded (no unbounded role hydrate).

**Still deferred:** null-`phone_normalized` PHP fallbacks (medium § heatmap) until production backfill verified.

**Verify:** search latency stable with 10k+ patient-role users in load sketch.

---

### Phase 2 — Redis fail-closed for prod infra (§12) ⚠️

**Goal:** Misconfigured env cannot silently push cache/session/queue onto the primary DB.

**Do**
1. Deploy / boot check: fail or loudly alert if `CACHE_STORE` / `SESSION_DRIVER` / `QUEUE_CONNECTION` are `database` in production.
2. Distinct Redis DBs for cache vs queue (document in `.env.example`).
3. Keep exports on dedicated `exports` connection + workers.

**Verify:** staging boot with Redis missing fails closed (or alert fires).

---

### Phase 3 — Inactive patients in SQL + paginate Analysis (§2) ✅

**Goal:** Analysis inactive list does not hydrate every open-case patient into PHP.

**Touch:** `AnalyticsRepository::fetchInactivePatients`, Analysis UI list, `AnalyticsService::getInactivePatients*`.

**Done (2026-09-19)**
1. Pushed 30-day inactivity into SQL (`COALESCE(MAX(completed date), created_at::date) < cutoff`).
2. UI `LIMIT` 25 + accurate `flagged_count`; full set via `getInactivePatientsForExport` / analytics PDF+Excel.
3. Narrow `select` on patients + `user` columns for list hydration.

**Verify:** PHP never holds full open-case caseload for filtering.

---

### Phase 4 — Encryption select discipline + injury indexes (§5, §8) ✅

**Goal:** List/card queries stop decrypting unused clinical columns; therapist case scans use the right index.

**Done (2026-09-19)**
1. Strict column `select()` on physio patient list / recent / picker / typeahead (`LIST_COLUMNS` + narrow `user`) and case list (`CASE_LIST_COLUMNS`).
2. Migrations: `injuries(therapist_id, status)`, `injuries(therapist_id, injury_date, end_date)`, `audit_logs(created_at)` (plus Phase 1 `users.role`).
3. Never search encrypted columns in SQL; searchable facets stay plain + indexed.

**Verify:** Pest asserts list hydrates omit unused encrypted attrs; schema index guard covers new indexes.

---

### Phase 5 — Broadcast notification writes (§4) ✅

**Goal:** “All patients / all therapists” blasts stay safe under audience growth.

**Touch:** `BroadcastNotificationAction`, `BroadcastNotificationsJob`, `NotificationRepository::bulkCreateAdminBroadcast`.

**Done (2026-09-19)**
1. Chunk recipients into multiple jobs (`RECIPIENT_CHUNK_SIZE = 250`).
2. Batch `insert` per chunk (per-row fallback only on bulk failure).
3. Bulk-audience confirmation already required in Admin UI (`isBulk()`).

**Verify:** large audience completes via chunked jobs without single 120s timeout cliff.

---

### Phase 6 — Analysis payload + clinical Livewire tax (§3, §6, §7) ✅

**Goal:** Period changes and clinical pages dehydrate less.

**Done for §3 (2026-09-19)**
1. Lazy-load secondary Analysis charts after first paint (`loadChartSeries` via `queueMicrotask` in browsers).
2. Public summaries only on first paint; chart series in one `chartPayload` bag (per-chart Livewire props removed).

**Done for §6 (2026-09-19)**
3. Case/medical/subjective: B1 deferred mounts (`loadedTabs` / selected-only session panel); request memo for patient/case finds; `InjuryService::findForPatient` uses exists instead of list-all.

**Done for §7 (2026-09-19)**
4. Notification / contact badges: `wire:poll.visible.45s` + 15s unread/unviewed COUNT cache with mutation busts.

**Verify:** Analysis Livewire payload size down; badge QPS down under multi-tab sketch.

---

### Phase 7 — Leftover medium/low (§8–11) ⚠️

| Item | Work | Status |
|------|------|--------|
| `audit_logs(created_at)` index | Admin activity UI / since-counts | ✅ |
| Phone `phone_normalized` null PHP fallbacks | Remove after backfill verified | ⚠️ |
| Request-path DomPDF/Excel | Bounds / async if case reports grow; keep multi-patient on exports queue | ⚠️ (physio queued ✅; admin/contact sync ⚠️) |
| Versioned cache churn | Prefer Redis; avoid busting metrics that don’t depend on the write | ⚠️ |
| Unbounded `listAll` / pending follow-ups | Confirm UI never calls them; keep batch-only | ⚠️ (UI uses limit 6 ✅) |
| Memoize case/patient computed loads | Cut case-detail query multiplication | ✅ (`RequestMemo` + exists guard) |

**Done when:** each row ✅ or **Won’t fix** with one-line reason.

---

## Out of scope / not claimed

- No production metrics were collected in this pass  
- No comparison to earlier checkpoint docs (original); **2026-09-19** re-verify compared code to this document only  
- No code changes shipped with this audit  
- Security authorization issues are out of scope except where they force wider queries (e.g. global patient search by design)

---

## Appendix — primary files touched by this scan

```
app/Domains/Patients/Repositories/PatientRepository.php
app/Domains/Patients/Repositories/PhysioPatientListRepository.php  # searchDirectoryUsers + LIST_COLUMNS
app/Domains/Injuries/Repositories/InjuryRepository.php  # CASE_LIST_COLUMNS
app/Domains/Patients/Services/PatientSearchService.php
app/Domains/Patients/Services/AdminPatientService.php
app/Domains/Users/Support/UserPhoneComparableQuery.php
database/migrations/2026_09_19_000001_add_role_index_to_users_table.php
database/migrations/2026_09_19_000002_add_therapist_status_index_to_injuries_table.php
database/migrations/2026_09_19_000003_add_created_at_index_to_audit_logs_table.php
database/migrations/2026_09_19_000004_add_therapist_injury_date_end_date_index_to_injuries_table.php
app/Domains/Analytics/Physio/Repositories/AnalyticsRepository.php
app/Domains/Analytics/Physio/Services/AnalyticsService.php
app/Filament/Physio/Pages/Analysis.php
app/Filament/Physio/Pages/Dashboard.php
app/Domains/Notifications/Actions/BroadcastNotificationAction.php
app/Domains/Notifications/Jobs/BroadcastNotificationsJob.php
app/Livewire/NotificationBadge.php
app/Domains/Exports/Jobs/GeneratePhysioExportJob.php
app/Domains/Exports/Actions/GenerateTherapistExportAction.php
app/Domains/Patients/Actions/ExportCaseReportAction.php
app/Http/Controllers/Exports/AdminExportController.php
app/Http/Controllers/Exports/PhysioExportController.php
config/cache.php / config/queue.php / config/session.php
database/migrations/2026_04_29_000033_create_appointment_schedules_table.php
database/migrations/2026_04_29_000013_create_injuries_table.php
database/migrations/0001_01_01_000000_create_users_table.php
resources/views/filament/physio/patients/cases/detail.blade.php
resources/views/filament/physio/patients/folders/medical-history.blade.php
```
