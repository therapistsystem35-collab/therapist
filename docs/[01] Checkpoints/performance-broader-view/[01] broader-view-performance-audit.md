# Broader-view performance audit

**Date:** 2026-09-13  
**Scope:** TheraLink codebase (`app/`, `database/migrations/`, `config/`, `resources/views/` Livewire surfaces, queue/cache defaults)  
**Method:** Fresh static scan of hot paths only. **No prior checkpoint reports, plans, or audit markdown were read.**  
**Lens:** System-wide performance risk at growth (more therapists, more patients, denser calendars, larger clinical histories) — not a micro-optimization pass on one page.

---

## Verdict

The product already shows intentional performance work in several places (cursor-paginated patient lists, appointment month aggregates, versioned analytics/finance caches, queued ZIP exports). The remaining risk is **concentration**: a few unbounded or PHP-side workflows will dominate cost as the patient-user population and clinical history grow, while Livewire request chatter and encrypted-column hydration quietly tax every interactive panel.

Highest leverage themes:

1. **Global in-memory patient-user candidate set** for Add Patient search  
2. **Analytics / inactive-patient pipelines that hydrate then filter in PHP**  
3. **Encryption + Livewire payload tax** on clinical pages  
4. **Cache versioning without key GC** (stale metric keys accumulate)  
5. **Infra defaults that fall back to DB for cache/session/queue** if Redis is not wired  

---

## Risk heatmap (broader view)

| Area | Severity | Scale trigger | Notes |
|------|----------|---------------|-------|
| Add Patient search (`allUsersWithPatients`) | **Critical** | Total patient-role users system-wide | Full Eloquent hydrate into cache; PHP filter; per-match patient lookup |
| Physio Analytics inactive patients | **High** | Therapist roster size | Loads all patients with open cases, filters/sorts in PHP |
| Physio Analytics page mount | **High** | Every period change | Many metric calls + large public Livewire arrays |
| Broadcast notifications | **High** | Audience size | One INSERT per recipient in a single job; full ID list in job payload |
| Encrypted clinical columns | **High** | Any list/detail hydrate of Patient/Injury/Session/FormAnswer | CPU decrypt cost; cannot index/search ciphertext |
| Nested Livewire on case / medical history | **Medium–High** | Page complexity | Multiple child components + remorph cost |
| Sidebar badge `wire:poll` (15s) | **Medium** | Concurrent open tabs | Steady COUNT traffic while visible |
| Phone backfill fallbacks (`phone_normalized` null) | **Medium** | Unbackfilled rows | Full `get()` then PHP match |
| Injuries indexes for therapist analytics | **Medium** | Appointment/case volume | `therapist_id` FK exists; no `(therapist_id, status)` / `(therapist_id, injury_date)` tailored composites found |
| Audit log time-range browsing | **Medium** | Log growth | Entity/user indexes present; no `created_at` index on create migration |
| Sync DomPDF paths (when hit on request) | **Medium** | Case/report size | Heavy when invoked on HTTP; large exports correctly queued |
| Config defaults (`CACHE_STORE`/`SESSION`/`QUEUE` → database) | **Medium** | Misconfigured env | Compose/prod examples use Redis; bare defaults do not |
| Versioned cache bust (`Cache::increment`) | **Medium** | Write-heavy therapists | Old versioned keys expire only by TTL; churn amplifies Redis/DB cache size |
| Appointment calendar range loads | **Low–Medium** | Dense schedules | Month view is aggregate; day/week hydrate full rows with relations (appropriate but unbounded by count) |
| Patient / Admin list pages | **Low** | Roster growth | Cursor/offset pagination present |

Severity = impact × likelihood at realistic growth, not “code smell score.”

---

## Findings

### 1. Critical — Global patient-user search loads the entire role set into PHP

**Where**

- `PatientRepository::allUsersWithPatients()` — caches `User::query()->where('role', Patient)->get()` under `system:patients_user_list` (TTL 120s)  
- `PatientSearchService::search()` — filters that collection in PHP; for each match (up to 20) runs a separate `Patient::query()->…->first()`  
- Fallback phone path can still scan null-`phone_normalized` users via `UserPhoneComparableQuery::firstNullComparableMatch()` / `nullPartialComparableMatches()` (`->get()` then PHP)  
- `users.role` has **no dedicated index** in the users create migration (only name LOWER indexes + later phone/email helpers)

**Why it hurts**

- Cost scales with **platform-wide** patient accounts, not the therapist’s roster  
- Eloquent hydrates full models (including encrypted `address` cast) into the cache payload  
- Cache stampede risk every 2 minutes under concurrent Add Patient usage  
- N+1 patient-row lookups after filtering  

**Broader implication**

This is the clearest “works in demo, fails at multi-clinic scale” pattern in the codebase.

**Direction (not a patch here)**

- Replace with SQL-bounded search (trigram / `phone_normalized` / constrained OR) + `LIMIT`  
- Never cache a full `User` collection under one global key  
- Batch `patients` existence with one `whereIn` for result IDs  

---

### 2. High — Inactive patients analytics: hydrate-all then filter in PHP

**Where**

- `AnalyticsRepository::fetchInactivePatients()`  
  - `Patient::…->with(['user'])->withCount(…)->withMax(…)->whereHas(open injuries)->get()`  
  - then `->filter()` / `->sortBy()` / `->map()` in PHP  

**Why it hurts**

- Every patient with an active case is loaded even if most are active recently  
- `withMax` / `withCount` / `whereHas` are fine individually; together on an unbounded `get()` they amplify memory and decrypt work on related user fields  

**Direction**

- Push the 30-day inactivity predicate into SQL (`HAVING` / subquery on last completed appointment)  
- Cap / paginate the Analysis UI list; keep full set only for queued export  

---

### 3. High — Physio Analysis page is a multi-metric fan-out on every period change

**Where**

- `Filament\Physio\Pages\Analysis::loadAnalytics()` on mount and every period/date change  
- Public Livewire properties hold full chart payloads (`statCards`, `bookedVsCompleted`, `inactivePatients`, …)  
- Metrics are individually cached (~120s, versioned) — good — but a cold miss still runs many queries in one request  
- `getStatCards()` also fetches a previous-period comparison set  

**Why it hurts**

- Livewire re-serializes large public arrays on each interaction  
- Feature gating calls `FeatureAccessService` repeatedly (memoized per request for subscription, but still plan lookup + cache)  
- Chart islands use `wire:ignore` in design standards, but the **PHP component state** still carries the series  

**Direction**

- Lazy-load secondary charts after first paint (or JSON endpoints pattern B1)  
- Keep only summary keys public; stash series in a single computed/cached DTO not re-diffed unnecessarily  
- Consider one SQL round-trip / materialized period snapshot for “dashboard pack”  

---

### 4. High — Broadcast job: O(n) inserts, O(n) job payload

**Where**

- `BroadcastNotificationAction` resolves all recipient IDs (`pluck`) then dispatches `BroadcastNotificationsJob`  
- Job loops `foreach ($recipientUserIds as …) { $notificationRepository->create(...) }` — no chunked bulk insert  

**Why it hurts**

- “All patients” or “all therapists” becomes a huge serialized job + long transaction/time window (`$timeout = 120`)  
- Unread badges and notification inboxes feel the write burst immediately  

**Direction**

- Chunk recipients into multiple jobs; `insert` batches; optional outbox table  
- Cap audience size or require confirmation above N  

---

### 5. High — Encryption tax is systemic (by design, but still a performance budget)

**Where (casts `'encrypted'`)**

- `Patient` — many clinical/PII fields  
- `Injury` — complaint, notes, diagnose, discharge, activities, …  
- `WorkoutSession`, medical/surgical/medication histories, `FormAnswer.value`, `User.address`  

**Why it hurts**

- Every hydrate decrypts selected attributes in PHP  
- Ciphertext cannot use normal B-tree search; any future “search inside notes” would force decrypt-all  
- List endpoints that `select *` on patients/injuries pay decrypt cost for fields the UI never shows  

**Direction**

- Strict column `select()` on list/card queries (already done in some exercise/appointment paths — extend to patient/case lists)  
- Never search encrypted columns in SQL; keep searchable facets in plain, indexed columns only  

---

### 6. Medium–High — Nested Livewire trees on clinical pages

**Where**

- Case detail Blade mounts `CaseSessionPanel` + `PatientCaseFieldModals`; session panel mounts exercise/payment modals  
- Medical history folder mounts multiple section Livewires (general / rehab / surgical / medications)  
- Subjective info mounts overview + clinical intake sections  

**Why it hurts**

- Each child is a separate Livewire component lifecycle (boot, dehydrate, morph)  
- Case detail also uses computed `getPatientProperty` / `getCaseProperty` that re-fetch/load relations when accessed — correct for avoiding public model state, but easy to multiply queries per request if many methods touch `$this->patient` / `$this->case`  

**Direction**

- Keep B1 rule: don’t mount heavy panels until needed (already noted for session panel)  
- Request-level memoization for patient/case aggregates inside the Page  
- Prefer one island + Alpine for read-mostly sections  

---

### 7. Medium — Continuous sidebar polling

**Where**

- `resources/views/livewire/notification-badge.blade.php` — `wire:poll.visible.15s="refresh"`  
- Same pattern for contact-submission badge  
- Therapist export progress uses `wire:poll.3s.keep-alive` while in progress (acceptable, scoped)  

**Why it hurts**

- Every open panel tab with a visible sidebar issues a Livewire round-trip + unread COUNT every 15s  
- Multiplies with concurrent therapists/admins  

**Direction**

- Lengthen interval; debounce with visibility; or push via Echo/Reverb when available  
- Cache unread counts briefly (5–15s) per user  

---

### 8. Medium — Schema gaps that will show up under analytics load

| Table / query pattern | Observation |
|----------------------|-------------|
| `injuries` | Indexes on `(user_id, therapist_id)`, `(user_id, status)`, legacy template pairs — **no** explicit `(therapist_id, status)` or `(therapist_id, injury_date, end_date)` despite frequent therapist-scoped status/date filters in analytics |
| `users.role` | No index; full patient-role scans rely on sequential filter |
| `audit_logs` | Indexes on entity and `(user_id, action)` — time-ordered admin browsing likely sorts/filters `created_at` without a dedicated index on create migration |
| `appointment_schedules` | Strong: `(therapist_id, date)`, `(therapist_id, status)`, `(date, time, status)`, `patient_id` — calendar path is comparatively healthy |
| Name search | Trigram + metaphone migrations exist — good for SQL search paths that use them; Add Patient in-memory path bypasses that investment |

---

### 9. Medium — Versioned cache bust leaves orphaned keys until TTL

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

### 10. Medium — Request-path PDF/Excel vs queued exports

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

### 11. Low–Medium — Other unbounded or growth-sensitive spots

| Spot | Risk |
|------|------|
| `findAllPendingFollowUpsForTherapist()` (no limit) used by monthly neglected-cases command | OK as batch job; dangerous if ever called from UI |
| `ContactSubmissionRepository` / payment repos returning `->get()` for filtered admin lists | Confirm all UI callers paginate |
| `DiscountSubscriptionPlanRepository` / small catalogs `->get()` | Fine while catalogs stay tiny |
| Appointment `getForRange` full hydrate | Fine for a week; avoid reusing for year-long ranges in UI |
| `PatientRepository::searchDropdown` correlated subqueries ×3 per row | Bounded by `limit` (5) — acceptable |
| LIKE `'%term%'` on phone / names in several admin searches | Mitigated where trigram indexes apply; leading-wildcard still costly on large tables |

---

### 12. Infra posture (broader ops view)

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

## Prioritized backlog (suggested)

| Priority | Item | Expected win |
|----------|------|--------------|
| P0 | Replace `allUsersWithPatients` + PHP filter with SQL-bounded Add Patient search | Latency + memory at platform scale |
| P0 | Ensure prod always uses Redis for cache/session/queue; alert on `database` driver | Prevents silent degradation |
| P1 | SQL-ify inactive patients; paginate Analysis list | Analysis page + export prep |
| P1 | Column-select lists that touch encrypted models | CPU on every clinical list |
| P1 | Chunk/bulk broadcast notification writes | Admin blast safety |
| P2 | Lazy-load Analysis chart packs; shrink Livewire public state | Interactiveness |
| P2 | Add `(therapist_id, status)` / date composites on `injuries` after EXPLAIN | Analytics CPU/IO |
| P2 | Cache or slow-poll notification badges | Baseline QPS |
| P3 | `audit_logs(created_at)` index if admin activity UI filters by time | Admin ops |
| P3 | Remove phone_normalized null PHP fallbacks after backfill verified | Dead weight + hazard |
| P3 | Memoize case/patient computed loads per Livewire request | Case detail query count |

---

## Out of scope / not claimed

- No production metrics were collected in this pass  
- No comparison to earlier checkpoint docs  
- No code changes shipped with this audit  
- Security authorization issues are out of scope except where they force wider queries (e.g. global patient search by design)

---

## Appendix — primary files touched by this scan

```
app/Domains/Patients/Repositories/PatientRepository.php
app/Domains/Patients/Services/PatientSearchService.php
app/Domains/Users/Support/UserPhoneComparableQuery.php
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
config/cache.php / config/queue.php / config/session.php
database/migrations/2026_04_29_000033_create_appointment_schedules_table.php
database/migrations/2026_04_29_000013_create_injuries_table.php
database/migrations/0001_01_01_000000_create_users_table.php
resources/views/filament/physio/patients/cases/detail.blade.php
resources/views/filament/physio/patients/folders/medical-history.blade.php
```
