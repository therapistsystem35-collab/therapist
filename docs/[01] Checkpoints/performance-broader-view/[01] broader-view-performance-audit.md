# Broader-view performance audit

**Date:** 2026-09-13 (re-verified **2026-09-19** against `3b80315c`; **second pass 2026-09-19** after §1–§12 landings)  
**Scope:** TheraLink codebase (`app/`, `database/migrations/`, `config/`, `resources/views/` Livewire surfaces, queue/cache defaults)  
**Method:** Fresh static scan of hot paths only. **No prior checkpoint reports, plans, or audit markdown were read.** Re-verify: code scan only (no APM). Second pass: leftovers outside closed §1–§12.  
**Lens:** System-wide performance risk at growth (more therapists, more patients, denser calendars, larger clinical histories) — not a micro-optimization pass on one page.  
**Fix status:** Phases 1–6 + §12–§20 ✅. Phase 7 mostly ✅ (phone null fallbacks ⚠️ only). See tracker below.

---

## Verdict

The product already shows intentional performance work in several places (cursor-paginated patient lists, appointment month aggregates, versioned analytics/finance caches, queued ZIP/admin exports, Redis fail-closed, bounded clinical export hydrates). After closing §1–§15, remaining risk concentrates on **scheduler reminders**, **finance session-fee LIKE**, and a few **admin Livewire / mail / queue hygiene** leftovers.

Highest leverage themes (status **2026-09-19 second pass**):

1. ✅ **Global in-memory patient-user candidate set** for Add Patient search — SQL-bounded directory search  
2. ✅ **Analytics / inactive-patient pipelines that hydrate then filter in PHP** — SQL inactivity + UI `LIMIT`  
3. ✅ **Analysis Livewire chart fan-out + clinical islands + badges** — deferred `chartPayload`, B1 mounts, 45s badge cache  
4. ✅ **Infra Redis fail-closed** — prod/staging reject `database` cache/session/queue; distinct Redis DBs  
5. ✅ **Case / portal / patient-record hydrates bounded** (§13–§15)  
6. ✅ **Admin charts + neglected mail + hygiene** (§18–§20)  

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
| Sync DomPDF / multi-row Excel on HTTP | **Medium** | Case/report or roster size | ✅ | Physio + admin exports queued; case PDFs bounded (100 sessions / 50 form entries) |
| Config defaults (`CACHE_STORE`/`SESSION`/`QUEUE` → redis) | **Medium** | Misconfigured env | ✅ | Prod/staging fail-closed + distinct Redis DBs |
| Versioned cache bust (`Cache::increment`) | **Medium** | Write-heavy therapists | ✅ | Pattern kept; busts narrowed (sessions no longer orphan period keys) |
| Case / portal session list hydrate | **High** | Sessions per case | ✅ | Physio last-150; portal last-100 + lazy exercise docs; therapist detail aggregates |
| Patient-record PDF clinical graph | **High** | Cases × sessions × forms | ✅ | Section-aware + `PatientRecordExportLimits`; ZIP path capped |
| Fixed-time appointment reminders | **High** | Therapist count × every minute | ✅ | SQL minute range + reminder/unsent indexes |
| Finance session fees via `description LIKE` | **Medium** | Transaction volume | ✅ | `patient_id` + `session_date` + index; LIKE removed |
| Admin Analytics Livewire chart arrays | **Medium** | Period changes | ✅ | Summaries first; deferred single `chartPayload` |
| Appointment calendar range loads | **Low–Medium** | Dense schedules | ✅ ok | Month aggregate healthy; `getForRange` ≤ 62 days |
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

### 9. Medium — Versioned cache bust leaves orphaned keys until TTL — ✅ CLOSED (discipline)

**Status (2026-09-19):** ✅ Kept `Cache::increment` versioning (accepted). ✅ Narrowed over-broad busts: patient updates only on `therapist_id`; injury updates only analytics columns; session writes no longer bump the analytics version (inactive list forgotten instead). ✅ Appointment + session observers clear inactive-patients key. ✅ Case list COUNT bust only when status changes. ⚠️ Prefer Redis in real deploys (compose already; prod fail-closed = §12).

**Where**

- `AnalyticsRepository::bustAnalyticsCache()` → `Cache::increment(version)`  
- Same pattern: finance stat cards, physio patient list version invalidator  

**Why it matters**

- Correct for correctness; each bust abandons prior version keys until TTL (analytics ~120s, inactive 300s, etc.)  
- High write therapists (appointments/sessions) churn versions → temporary cache bloat, especially if `CACHE_STORE=database`  

**Done (2026-09-19)**

- Avoid busting when the metric does not depend on the write (patient pin/notes; injury referral/notes; session → full analytics version)  
- Explicit `forgetInactivePatientsCache` on appointment/session mutations  
- Prefer Redis + short TTLs (unchanged); versioning pattern retained  

---

### 10. Medium — Request-path PDF/Excel vs queued exports — ✅ CLOSED (2026-09-19)

**Status (2026-09-19):** ✅ Physio ZIP/PDF/Excel go through `RequestPhysioExportAction` / exports queue. ✅ Admin analytics CSV, patients Excel, and contact CSV go through `RequestAdminExportAction` / `GenerateAdminExportJob` (dedicated `exports` connection, R2 + notify when ready). ✅ Single-case PDFs stay sync but hydrate at most `CaseReportExportLimits::MAX_SESSIONS` (100) / `MAX_FORM_ENTRIES` (50).

**Healthy**

- Physio/Therapist ZIP exports: queued (`GeneratePhysioExportJob` / therapist export, dedicated `exports` connection, chunked patient processing, 1800s timeout)  
- Analysis inactive-patient export goes through `RequestPhysioExportAction`  
- Admin multi-row exports: queued (`GenerateAdminExportJob`), hard-capped at `AdminExportLimits::MAX_ROWS` (10_000)  
- Case / patient-portal case PDFs: bounded session (+ form-entry) eager-loads  

**Watch**

- DomPDF still CPU-heavy on workers for large-but-bounded case reports; raise queue memory if needed  
- Prefer Redis for the `exports` connection (see §12)  

**Direction (done)**

- Keep anything multi-patient or multi-chart on the exports queue  
- For single case PDF, enforce max session/answer bounds (async only if bounds prove insufficient)  

---

### 11. Low–Medium — Other unbounded or growth-sensitive spots — ✅ CLOSED (2026-09-19)

**Status (2026-09-19):** ✅ Dashboard follow-ups limited (6). ✅ Batch `findAllPendingFollowUpsForTherapist()` soft-capped (1 000) + architecture guard (no Filament/Livewire/HTTP). ✅ Contact UI paginates; export `listAll` requires a hard limit. ✅ Payment unbounded `listAll` removed (paginate-only). ✅ Discount plan lists soft-capped (200). ✅ `getForRange` rejects spans > 62 days. ✅ Dropdown search remains `LIMIT`-bounded. ⚠️ Leading-wildcard LIKE on large tables — mitigated by trigrams where present; **won’t rewrite** this pass.

| Spot | Risk | Outcome |
|------|------|---------|
| `findAllPendingFollowUpsForTherapist()` | Batch mail only | Soft cap 1 000 + UI call-site guard |
| Contact / payment admin lists | Unbounded `get()` | Contact paginates; payment `listAll` deleted; export requires limit |
| `DiscountSubscriptionPlanRepository` | Tiny catalogs | Soft cap 200 |
| Appointment `getForRange` | Year-long hydrate | Max 62 inclusive days |
| Patient dropdown search | Correlated subqueries | Still `LIMIT`-bounded — OK |
| LIKE `'%term%'` admin search | Leading wildcard | Trigram-mitigated; won’t-fix |

---

### 12. Infra posture (broader ops view) — ✅ CLOSED (2026-09-19)

**Status (2026-09-19):** ✅ Config defaults for cache/session/queue are `redis`. ✅ `AssertProductionInfraConfiguration` fail-closed on production/staging if any driver is not Redis or if `REDIS_DB` == `REDIS_CACHE_DB`. ✅ `CheckDependencyHealth` always pings Redis in production/staging. ✅ `.env.example` / compose / staging docs set `REDIS_DB=0`, `REDIS_CACHE_DB=1`.

| Layer | `config` default | Compose / `.env.example` |
|-------|------------------|---------------------------|
| Cache | `redis` | `redis` |
| Session | `redis` | `redis` |
| Queue | `redis` | `redis` |
| Redis DBs | queue `0` / cache `1` | same (required distinct) |
| DB | `sqlite` in config default | Postgres in real deploys |

**Risk (mitigated):** Misconfigured prod/staging cannot silently push cache, sessions, and jobs onto the primary DB — boot / health check throws.

**Exports queue** remains separated (`connection = exports`) — good isolation for heavy ZIP/PDF work **when workers are running**.

---

## Second-pass leftovers (2026-09-19) — after §1–§12

Static re-scan of repositories, Filament pages, schedules, and export actions. Items below are **new open findings** (or still-open PERF overlaps). Do not re-open closed §1–§12.

### 13. High — Physio case detail loads every session (full decrypt) — ✅ CLOSED

**Status (2026-09-19):** ✅ Closed. `SessionRepository::listForCase()` uses `CASE_LIST_COLUMNS` (omits encrypted `notes` / `feedback` / `treatment`; keeps `progression_evaluation` for pain-chart tooltips), `ROW_NUMBER() … AS case_ordinal` over the full case, and soft `CASE_LIST_MAX` 150 (newest first). Carousel + chart share this list; full clinical text still loads via `CaseSessionPanel` / `findById` for the selected session only.

**Where (was):** `SessionRepository::listForCase()` → `PatientCaseDetail` sessions / pain chart — unbounded `get()` decrypting unused bulk text.

**Overlap:** security-performance **PERF-10** (physio + portal list paths closed).

---

### 14. High — Patient portal case page hydrates full session tree — ✅ CLOSED

**Status (2026-09-19):** ✅ Closed. `findInjuryForPortalCaseDetail()` caps newest `PortalCaseDetailLimits::MAX_SESSIONS` (100) with narrow session columns (no encrypted `notes` / `feedback` / `treatment`), window `case_ordinal`, and `sessionExercises.exercise` only — **no** exercise documents on page load. Exercises modal loads one session via `findSessionForPortalExercisesModal()`. Therapist detail uses `withCount` + `withMax(session_date)` instead of hydrating every case’s sessions. Summary count uses `workout_sessions_count`.

**Where (was):** Uncapped eager tree of sessions + exercises + documents; therapist-detail sibling loaded all sessions per injury.

**Overlap:** **PERF-10** (portal path closed).

---

### 15. High — Patient-record PDF still hydrates entire clinical graph — ✅ CLOSED

**Status (2026-09-19):** ✅ Closed. `ExportPatientRecordAction` is section-aware (only loads relations for requested sections), soft-caps via `PatientRecordExportLimits` (50 cases, 100 sessions/case, 50 forms/case, 100 notes forms, 200 history rows), and fail-soft truncates with a PDF notice. Therapist ZIP chunk path uses the same caps with per-case nested loads. Intake-only ZIP PDFs no longer pull cases/sessions.

**Where (was):** Unconditional full graph + unbounded `FormEntry::get()` regardless of `$sections`.

**Overlap:** **PERF-06** ✅.

---

### 16. High — Fixed-time reminders: every minute + PHP `reminder_time` filter — ✅ CLOSED

**Status (2026-09-19):** ✅ Closed. `QueueFixedTimeAppointmentRemindersAction` filters `reminder_time` in SQL with a sargable minute range (`>= H:i:00` and `< next minute`, midnight-safe). Indexes: `(reminder_mode, reminder_time)` on `therapist_profiles`; partial `(therapist_id, date, time)` on unsent scheduled appointments (`status = scheduled`, `reminder_sent_at IS NULL`, `patient_id IS NOT NULL`). Appointment batch window SQL was already in place.

**Overlap:** **PERF-04** ✅.

---

### 17. Medium — Session fees matched via `description LIKE` — ✅ CLOSED

**Status (2026-09-19):** ✅ Closed. Session-fee transactions store structured `patient_id` + `session_date` (day-scoped equivalent to a session FK; fees remain per calendar day, not per workout row). `sumSessionPayments` / `sessionPaymentPaidFlagsByDates` query those columns + category (indexed `(therapist_id, patient_id, session_date)`). Description kept for display only. Migration backfills `session_date` from legacy description tails where possible.

**Overlap:** **PERF-12** ✅.

---

### 18. Medium — Admin Analytics still dehydrates large public chart arrays — ✅ CLOSED

**Where:** `Filament\Admin\Pages\Analytics` via `loadAnalytics()` / `loadChartSeries()`.

**Evidence:** Every period change assigned multiple `public array` series. Physio Analysis already deferred to `chartPayload` (§3 ✅).

**Why it matters:** Livewire re-serialized chart payloads on each filter interaction (admin-only, but cold + chatty).

**Status (2026-09-19):** ✅ Closed. First paint loads summaries + tables only (`summary`, `revenueAvailability`, `therapistLimits`, `storageOverview`). Chart series load via deferred `loadChartSeries()` into one `chartPayload` bag (browsers: `queueMicrotask` → `$wire.loadChartSeries()`; tests: sync). Per-chart public Livewire props (`therapistGrowth`, `patientGrowth`, `subscriptionBreakdown`) removed; Blade + Chart.js read the JSON payload / `chartsRevision` key.

**Overlap:** **PERF-09**.

---

### 19. Medium — Monthly neglected-cases mail is sync on the command path — ✅ CLOSED

**Where:** `MonthlyNeglectedCasesReportService::send` → `SendMonthlyNeglectedCasesReportJob` → `deliverForTherapist`.

**Evidence:** Excel build + `Mail::to(…)->send(…)` previously ran inside `chunkById(100)` during the monthly command. Follow-up fetch soft-capped at 1 000 (§11 ✅).

**Why it matters:** One slow SMTP/therapist serialized the whole monthly run.

**Status (2026-09-19):** ✅ Closed. Command only enqueues one `SendMonthlyNeglectedCasesReportJob` per automation-eligible, non-locked therapist. Excel + mail (+ delivery claim / audit) run on the worker via `deliverForTherapist`.

**Overlap:** **PERF-13**.

---

### 20. Medium / Low — Hygiene leftovers — ✅ CLOSED

| Spot | Severity | Status | Overlap |
|------|----------|--------|---------|
| `FormEntryRepository::listForCase`, `InjuryDocumentRepository::listForCase`, template usage count | Medium | ✅ last-N 50; `countCaseUsagesForTemplate()` | PERF-10 |
| `config/queue.php` `after_commit` | Medium | ✅ `true` on database/redis/exports/… | PERF-16 |
| `SESSION_ENCRYPT` | Medium (ops/sec) | ✅ prod example + staging docs; AssertProductionInfra | SEC-13 |
| `clean-livewire-tmp` | Medium ops | ✅ `CleanLivewireTemporaryUploadsAction` (`files()` + age + delete cap) | PERF-15 |
| `AppointmentRepository::visitNumbersFor` | Low–Medium | ✅ removed unused hydrate helper (UI uses `visitNumberFor` COUNT) | PERF-11 |
| `ClearStaleDeviceFingerprintSessionsAction` | Low–Medium | ✅ age-scoped + `MAX_PER_SCHEDULED_RUN`; DB driver SQL-only | — |
| Phone digit typeahead | Low–Medium | ✅ SQL `phone_normalized` + LIMIT (no therapist-wide hydrate) | — |

**Still intentionally deferred:** null-`phone_normalized` PHP fallbacks (§ heatmap / Phase 7) until production backfill verified.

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

**Rule:** one phase ≈ one PR. Do Phases 0→4 in order for scale cliffs; 5–7 landings done; **8–10 are the post-§12 leftovers**. Mark ☐ → ✅ here when done (⚠️ = still open after 2026-09-19 re-verify / second pass).  
**Overlap:** SEC tenant / Livewire PHI fixes live in `security-performance-broader-audit/[01]` — do not duplicate them here. PERF IDs in §13–§20 map to that doc where noted.

### Tracker

| Phase | Findings | Theme | Status |
|------:|----------|-------|--------|
| 0 | — | Measure baselines (search, Analysis, case detail) | ⚠️ |
| 1 | §1 Critical | SQL-bounded Add Patient search (kill global hydrate) | ✅ |
| 2 | §12 / infra | Prod Redis fail-closed for cache/session/queue | ✅ |
| 3 | §2 | SQL-ify inactive patients + paginate Analysis list | ✅ |
| 4 | §5, §8 | Encrypted-column `select()` on lists + injury indexes | ✅ |
| 5 | §4 | Chunk / bulk broadcast notification writes | ✅ |
| 6 | §3, §6, §7 | Analysis Livewire shrink + clinical islands + badge poll | ✅ |
| 7 | §8–11 leftovers | Audit-log index, phone null fallbacks, PDF bounds, cache churn | ⚠️ (phone only) |
| 8 | §13, §14, §15 | Case/portal session caps + patient-record PDF graph | ✅ |
| 9 | §16, §17 | Reminder SQL + finance `session_id` | ✅ |
| 10 | §18–§20 | Admin charts, neglected mail, queue/session/tmp hygiene | ✅ |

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

### Phase 2 — Redis fail-closed for prod infra (§12) ✅

**Goal:** Misconfigured env cannot silently push cache/session/queue onto the primary DB.

**Done (2026-09-19)**
1. `AssertProductionInfraConfiguration` on boot + health: production/staging require Redis for cache/session/queue and distinct `REDIS_DB` / `REDIS_CACHE_DB`.
2. Config defaults: cache/session/queue → `redis`; cache Redis DB default `1`.
3. `.env.example`, compose prod/staging/local, staging docs document Redis DB split.
4. `CheckDependencyHealth` always pings Redis in production/staging.

**Verify:** staging/prod boot with `CACHE_STORE=database` or shared Redis DB fails closed; health check fails if Redis unreachable.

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
| Request-path DomPDF/Excel | Bounds / async if case reports grow; keep multi-patient on exports queue | ✅ (admin queued + case PDF bounds) |
| Versioned cache churn | Prefer Redis; avoid busting metrics that don’t depend on the write | ✅ (busts narrowed; Redis = §12) |
| Unbounded `listAll` / pending follow-ups | Confirm UI never calls them; keep batch-only | ✅ (caps + call-site guard; payment listAll removed) |
| Memoize case/patient computed loads | Cut case-detail query multiplication | ✅ (`RequestMemo` + exists guard) |

**Done when:** phone row ✅ or **Won’t fix** with one-line reason after backfill verified.

---

### Phase 8 — Clinical history hydrate bounds (§13–§15) ✅

**Goal:** Interactive case/portal pages and patient-record PDFs stop loading unbounded session/form graphs.

**Touch:** `SessionRepository::listForCase`, `PatientPortalRepository::findInjuryForPortalCaseDetail`, `ExportPatientRecordAction`; related Filament/Livewire consumers.

**Do**
1. ✅ Narrow session list `select()`; last-N (`CASE_LIST_MAX` 150) + window ordinals for physio case chrome + pain chart (§13).
2. ✅ Cap / lazy-load portal case session + exercise document tree (§14).
3. ✅ Patient-record PDF: load only requested sections; per-case caps + fail-soft (§15 / PERF-06).

**Verify:** Case with 200+ sessions does not hydrate all encrypted note columns for list chrome; patient-record job memory stays bounded.

---

### Phase 9 — Reminders SQL + finance session FK (§16–§17) ✅

**Goal:** Kill every-minute PHP profile filter and description-LIKE session fee matching.

**Touch:** `QueueFixedTimeAppointmentRemindersAction`, `routes/console.php`, `TransactionRepository`, payment UI/portal paid-flag callers.

**Do**
1. ✅ Filter `reminder_time` in SQL; index `(reminder_mode, reminder_time)`; partial unsent appointment index (§16 / PERF-04).
2. ✅ Structured `patient_id` + `session_date` on session-fee transactions; stop `description LIKE` (§17 / PERF-12).

**Verify:** Reminder command does not `filter()` profiles in PHP; session-fee lookups use patient/date index.

---

### Phase 10 — Admin charts + mail/queue hygiene (§18–§20) ✅

**Goal:** Shrink admin Livewire chart fan-out; stop sync monthly mail; close queue/tmp footguns.

**Do**
1. ✅ Admin Analytics: mirror physio deferred `chartPayload` / JS JSON (PERF-09 / §18).
2. ✅ Queue one neglected-cases job per therapist (PERF-13 / §19).
3. ✅ `after_commit => true` on mutating queue connections; `SESSION_ENCRYPT` enforced in prod/staging (PERF-16 / SEC-13 / §20).
4. ✅ Livewire tmp cleanup without full `allFiles` materialization (PERF-15 / §20).
5. ✅ Bound form/document lists + template `COUNT(*)`; remove unused `visitNumbersFor`; bound fingerprint sweep; SQL phone typeahead (§20).

**Verify:** Admin analytics Livewire payload smaller on period change; monthly command only dispatches jobs; queue config shows `after_commit` true for redis/exports.

---

## Out of scope / not claimed

- No production metrics were collected in this pass  
- No comparison to earlier checkpoint docs (original); **2026-09-19** re-verify + second pass compared code to this document only  
- Second pass added §13–§20 / Phases 8–10 as **documentation + backlog** (no code changes in that pass)  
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
app/Domains/Exports/Jobs/GenerateAdminExportJob.php
app/Domains/Exports/Actions/RequestAdminExportAction.php
app/Domains/Patients/Actions/ExportCaseReportAction.php
app/Http/Controllers/Exports/AdminExportController.php
database/migrations/2026_09_19_000005_create_admin_export_requests_table.php
app/Core/Bootstrap/AssertProductionInfraConfiguration.php
app/Domains/Sessions/Repositories/SessionRepository.php  # CASE_LIST_COLUMNS + CASE_LIST_MAX + window ordinals
app/Domains/PatientPortal/Repositories/PatientPortalRepository.php  # portal case cap + therapist aggregates
app/Domains/PatientPortal/Support/PortalCaseDetailLimits.php
app/Domains/Patients/Actions/ExportPatientRecordAction.php  # section-aware + PatientRecordExportLimits
app/Domains/Exports/Support/PatientRecordExportLimits.php
app/Domains/Exports/Actions/GenerateTherapistExportAction.php  # per-case capped loads
app/Domains/Appointments/Actions/QueueFixedTimeAppointmentRemindersAction.php  # SQL reminder_time minute range
database/migrations/2026_09_19_000006_add_fixed_time_reminder_indexes.php
app/Domains/Finance/Repositories/TransactionRepository.php  # patient_id + session_date (no LIKE)
database/migrations/2026_09_19_000007_add_patient_session_date_to_transactions_table.php
app/Filament/Admin/Pages/Analytics.php  # deferred chartPayload
app/Domains/Patients/Services/MonthlyNeglectedCasesReportService.php  # dispatch only
app/Domains/Patients/Jobs/SendMonthlyNeglectedCasesReportJob.php  # Excel + mail on worker
config/queue.php  # after_commit true
app/Core/Storage/Actions/CleanLivewireTemporaryUploadsAction.php
app/Core/Auth/Actions/ClearStaleDeviceFingerprintSessionsAction.php  # bounded sweep
app/Core/Bootstrap/AssertProductionInfraConfiguration.php  # SESSION_ENCRYPT
routes/console.php  # clean-livewire-tmp
config/cache.php / config/queue.php / config/session.php
database/migrations/2026_04_29_000033_create_appointment_schedules_table.php
database/migrations/2026_04_29_000013_create_injuries_table.php
database/migrations/0001_01_01_000000_create_users_table.php
resources/views/filament/physio/patients/cases/detail.blade.php
resources/views/filament/physio/patients/folders/medical-history.blade.php
```
