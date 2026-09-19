# TheraLink — Security & Performance Broader-View Audit

| Field | Value |
|---|---|
| Date | 2026-09-13 (re-verified **2026-09-19**) |
| Git SHA | original `27eb8371` · re-verify `3b80315c` |
| Method | Static code review only (app, config, routes, migrations, tests, Docker, `.env.example`) |
| Independence | **No prior checkpoint / audit docs were used as input.** Findings come from the codebase. Re-verify compared code to this document. |
| Runtime | No load test, APM, or live exploitation was performed |
| Fix status | Phases 0–10 — **⚠️ mostly still open**. Partial only: SEC-04 (phone-only role filter), SEC-10 (finfo in validator), PERF-04 (appointment window SQL). See tracker. |

---

## 1. Verdict (broad view)

TheraLink already has a **strong security baseline for a multi-tenant medical SaaS**: panel RBAC, Gate policies, EncryptedId on core clinical URLs, clinical field encryption, login lockouts + Turnstile, private R2 uploads, contact-form abuse controls, log redaction into `system_errors`, and automated cross-tenant IDOR tests.

The remaining problems are not “no auth anywhere.” They cluster into three broader themes (**2026-09-19: all three still active**):

1. ⚠️ **Identity & tenant edges** — directory search, Livewire model rehydration, and case-belonging checks that validate *patient user* but not *acting therapist*.
2. ⚠️ **At-rest / edge defense-in-depth** — contact PII still plaintext; CSP report-only; trust-all proxies; unsigned payment callbacks (mitigated by live provider status checks).
3. ⚠️ **Scale cliffs** — a few sync unbounded admin exports, PHP-side inactive-patient filtering, missing therapist-oriented injury indexes, and a every-minute reminder fan-out that filters profiles in PHP.

**Bottom line:** authorization for owned clinical CRUD is mature; privacy at the *discovery/linking* boundary and a handful of *belonging* helpers are the highest security debt. Performance debt is concentrated in admin exports, analytics inactive lists, reminder scheduling, and Livewire chart state — not in the everyday paginated patient list path.

### Status snapshot (2026-09-19)

| ID | Severity | Status |
|----|----------|--------|
| SEC-01 | Critical | ⚠️ `public Patient $patient` still on medical-history page + sections + appointments chain |
| SEC-02 | Critical | ⚠️ `caseBelongsToPatient` / export guard still `user_id` only |
| SEC-03 | High | ⚠️ Directory payload still full contact PII |
| SEC-04 | High | ⚠️ partial — phone-only SQL is role-scoped; `userByNormalizedPhone` + link path not |
| SEC-05 | High | ⚠️ Appointment create injury check still no `therapist_id` |
| SEC-06 | High | ⚠️ phone/email/DOB still plaintext |
| SEC-07–11 | Medium | ⚠️ (SEC-10 partial: finfo in `DocumentUploadValidator`) |
| SEC-12–18 | Low/Info | ⚠️ |
| PERF-01 | Critical | ✅ Admin patients XLSX queued + row-capped |
| PERF-02 | High | ⚠️ Inactive patients still PHP filter |
| PERF-03 | High | ⚠️ No `(therapist_id, status)` injury index |
| PERF-04 | High | ⚠️ partial — profile `reminder_time` still PHP; appointment window SQL exists |
| PERF-05 | High | ✅ Contact CSV queued + row-capped |
| PERF-06–20 | var | ⚠️ (PERF-07 ✅; see §4 for rest) |

---

## 2. Scope & method

### In scope

- AuthN / AuthZ / tenant isolation (Admin, Physio, Patient panels + public intake)
- Medical / PII protection (encryption, logging, exports, uploads)
- Payment callbacks (Whish)
- HTTP / infra hardening (CSP, proxies, sessions, Docker surface)
- Query patterns, indexes, cache, queues, Livewire payload, schedules

### Out of scope / blind spots

- Live penetration testing
- Production edge config (Fly/Cloudflare allowlists) not in repo
- Exhaustive `{!! !!}` / DomPDF XSS inventory
- `EXPLAIN (ANALYZE)` on production data volumes
- Legal/consent model for multi-therapist patient linking (product decision)

### Severity scale

| Level | Meaning |
|---|---|
| **Critical** | Cross-tenant PHI read/write or production OOM / request collapse under realistic growth |
| **High** | Clear privacy leak, weak belonging check, or hot path that degrades linearly with caseload |
| **Medium** | Defense-in-depth gap or moderate scale risk |
| **Low / Info** | Consistency, config hygiene, speculative |

---

## 3. Security findings

### 3.1 Critical / High

#### SEC-01 — Critical — Livewire public `Patient` models enable cross-tenant PHI reads — ⚠️ OPEN

**Status (2026-09-19):** ⚠️ Still unlocked `public Patient $patient` on `PatientMedicalHistory`, four `Patient*Section` Livewires, and `PatientAppointmentsChain` (chain also has `#[Locked] int $patientId`). Contrast: `PatientCaseDetail` correctly uses Locked IDs only.

**Evidence**

Unlocked Eloquent props (not `#[Locked]`):

- `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php` — `public Patient $patient`
- `app/Filament/Physio/Patients/Livewire/PatientMedicationsSection.php`
- `PatientSurgicalHistorySection.php`, `PatientRehabilitationSection.php`, `PatientGeneralMedicalHistorySection.php`
- `PatientAppointmentsChain.php` — also `public Patient $patient` (alongside a Locked id)

Livewire dehydrates models by primary key. A tampered snapshot can swap the bound patient. Section loaders (e.g. medication paging) then use `$this->patient->user_id` **without** re-running ownership. Mutations often call `$this->authorize('update', $patient)` (writes blocked), but **reads/render do not**.

Contrast (correct pattern): `PatientCaseDetail.php` uses `#[Locked] int $patientId` and documents why the model must not be public state.

**Impact:** Therapist A can read Therapist B’s patient’s medical-history PHI if they obtain/guess another patient PK in the Livewire snapshot.

**Fix:** Store only `#[Locked]` encrypted or integer IDs; resolve via `PatientService::findForTherapist()` / `authorize('view')` on every request and every section load. Never expose Eloquent models as public Livewire state.

---

#### SEC-02 — Critical — Case export belonging ignores `injury.therapist_id` — ⚠️ OPEN

**Status (2026-09-19):** ⚠️ `InjuryRepository::caseBelongsToPatient`, `PhysioCaseSessionGuard`, `PhysioExportController::authorizeCaseBelongsToPatient`, and `GeneratePhysioExportAction` still match `user_id` only.

**Evidence**

```php
// InjuryRepository::caseBelongsToPatient — user_id only
Injury::query()->whereKey($injuryId)->where('user_id', $patientUserId)->exists();

// PhysioExportController::authorizeCaseBelongsToPatient — same
DB::table('injuries')->where('id', $caseId)->where('user_id', $patientUserId)->exists();
```

Also used by `GeneratePhysioExportAction`, `PhysioCaseSessionGuard`, and several Filament concerns via `AuthorizesPhysioPatientAccess`.

UI mount paths that call `InjuryService::findForPatient(..., therapistUserId)` are safer. Export / guard paths that only check patient user can authorize Therapist A to export Therapist B’s case when the same user is linked to both caseloads (or when an EncryptedId for B’s case is known).

**Impact:** Cross-therapist case report / clinical export for a shared patient user.

**Fix:** Every case/session belonging helper must also require `injuries.therapist_id === actingTherapistId` (and sessions similarly). Prefer one shared guard used by UI + export + jobs.

---

#### SEC-03 — High — System-wide patient directory returns full contact PII — ⚠️ OPEN

**Status (2026-09-19):** ⚠️ `buildResultPayload()` still returns `full_name`, `phone`, `email`, `dob` unmasked.

**Evidence**

`PatientSearchService::buildResultPayload()` returns `full_name`, `phone`, `email`, `dob` for directory hits. Search paths intentionally look across patient-role users (not just the acting therapist’s caseload).

**Impact:** Any therapist can discover contact identity of patients who never consented to their practice (competition intelligence, stalking, unwanted outreach).

**Fix (product + code):** Mask PII until link confirmation; require stronger match gates (exact phone + DOB); audit every lookup; consider consent/opt-in linking only.

---

#### SEC-04 — High — Phone fallback can surface / link non-patient users — ⚠️ PARTIAL

**Status (2026-09-19):** ⚠️ partial. Phone-only candidate query is role-scoped to Patient. ⚠️ `userByNormalizedPhone()` still has **no role filter** and is used when `$totalFound === 0`. Link/`existingUserId` path still lacks explicit `UserRole::Patient` assert.

**Evidence**

`PatientSearchService::userByNormalizedPhone()` queries `users.phone_normalized` with **no role filter**.

`searchPhoneOnly()` when `$totalFound === 0` falls back to that method and still returns `buildResultPayload(...)`.

Link/create paths that accept `existingUserId` should assert `UserRole::Patient` (verify on `PatientService::createForTherapist` / add-existing flows).

**Impact:** Knowing a staff member’s phone can surface their card in add-patient search; linking may attach a non-patient user into a therapist caseload.

**Fix:** Role-filter phone lookup and search fallback; reject link unless `role === Patient`; never return staff from patient search.

---

#### SEC-05 — High — Appointment create links foreign therapist’s injury — ⚠️ OPEN

**Status (2026-09-19):** ⚠️ `AppointmentService::create()` injury check still `id` + `user_id` only (same on update resolve).

**Evidence**

`AppointmentService::create()` (~59–65): injury check is `id` + `user_id` only — **not** `therapist_id`.

**Impact:** Appointment can be tied to another therapist’s case for a shared patient user (wrong clinical graph; UI leakage).

**Fix:** Require `injuries.therapist_id === $data->therapistId`.

---

#### SEC-06 — High — Identity/contact fields plaintext at rest — ⚠️ OPEN

**Status (2026-09-19):** ⚠️ Unchanged — `phone` / `email` / `date_of_birth` plaintext; `address` encrypted.

**Evidence**

`User` casts: `address` encrypted; `phone`, `email`, `date_of_birth`, and searchable `phone_normalized` remain plaintext. Clinical models (`Patient`, `Injury`, histories, `FormAnswer`, session notes) widely use `'encrypted'`.

**Impact:** DB/backup compromise exposes contact identity for all users even when clinical notes are ciphertext.

**Fix:** Encrypt or tokenize phone/email; keep one-way searchable index (HMAC of normalized phone); encrypt blood type if stored on user; treat `APP_KEY` as backup-critical.

---

### 3.2 Medium

| ID | Title | Status | Evidence | Fix |
|---|---|---|---|---|
| SEC-07 | Whish callbacks lack authenticity (CSRF excepted) | ⚠️ | `bootstrap/app.php` `validateCsrfTokens(except: ['whish/callback/*'])`; fulfill after live `getPaymentStatus` | Provider signature / shared-secret HMAC; rate-limit per `externalId`; IP allowlist if available |
| SEC-08 | Trust all proxies | ⚠️ | `bootstrap/app.php` `trustProxies(at: '*')` | Trust only LB / Fly CIDRs — spoofed `X-Forwarded-For` weakens IP rate limits |
| SEC-09 | CSP still report-only + loose script/style | ⚠️ | `.env.example` `CSP_REPORT_ONLY=true`; `ApplyContentSecurityPolicy` allows `'unsafe-eval'` / `'unsafe-inline'` styles | Enforce after cleanup; shrink `unsafe-*`; keep nonces |
| SEC-10 | Upload MIME trust | ⚠️ partial | `DocumentUploadValidator` uses finfo/`getMimeType()` ✅; client extension still used on some R2 path builders | Server-side finfo / mime map everywhere; safe extension from sniffed type |
| SEC-11 | Waiting list weaker than contact form | ⚠️ | `routes/web.php`: waiting-list = throttle only; contact = `ProtectContactForm` + throttle | Reuse honeypot/token or Turnstile |
| SEC-12 | Shared medical history keyed by `user_id` only | ⚠️ | Medication/history tables lack `therapist_id` | Document as intentional shared record **or** scope per therapist; interacts badly with SEC-01 |

### 3.3 Low / Info

| ID | Title | Status | Notes |
|---|---|---|---|
| SEC-13 | `SESSION_ENCRYPT` default false | ⚠️ | Enable in production |
| SEC-14 | Export download numeric `{exportRequest}` | ⚠️ | Mitigated by ownership policy; EncryptedId for consistency |
| SEC-15 | Exercises use raw numeric IDs | ⚠️ | Policy mitigates; enumeration + unlocked Livewire `exerciseId` remain |
| SEC-16 | Broad `User::$fillable` includes security fields | ⚠️ | Speculative unless unguarded mass-assign path exists |
| SEC-17 | Child medical models lack dedicated policies | ⚠️ | Rely on parent `authorize`; new Livewire methods can forget |
| SEC-18 | Prod nginx listens :80 in compose | ⚠️ | Secure only with upstream TLS terminator |

---

## 4. Performance findings

### 4.1 Critical / High

#### PERF-01 — Critical — Admin patients XLSX is sync + unbounded — ✅ CLOSED

**Status (2026-09-19):** ✅ Queued via `RequestAdminExportAction` / `GenerateAdminExportJob`; rows hard-capped at `AdminExportLimits::MAX_ROWS` (10_000).

**Evidence:** `AdminExportController::patients()` → `AdminPatientsExport` → `AdminPatientRepository::listAllWithFilters()` → `->get()` on the HTTP request.

**Impact:** Memory/timeouts grow with patient × therapist graph; first production cliff for admins.

**Fix:** Queue like physio exports; chunk/stream rows; require filters / hard caps.

---

#### PERF-02 — High — Inactive patients loads full open-case caseload into PHP — ⚠️ OPEN

**Status (2026-09-19):** ⚠️ Unchanged hydrate-then-filter.

**Evidence:** `AnalyticsRepository::fetchInactivePatients()` — `Patient::…->get()->filter(...)->sortBy(...)`.

**Impact:** Memory/CPU scale with all open-case patients even when UI needs a short inactive list.

**Fix:** Express inactivity in SQL (`HAVING` / subquery on last completed appointment); `LIMIT`; separate export path.

---

#### PERF-03 — High — `injuries` missing therapist-oriented indexes — ⚠️ OPEN

**Status (2026-09-19):** ⚠️ No migration added `(therapist_id, status)`.

**Evidence:** `2026_04_29_000013_create_injuries_table.php` indexes `(user_id, therapist_id)`, `(user_id, status)`, `(template_id, status)` — **no** `(therapist_id)`, **no** `(therapist_id, status)`.

**Impact:** Open-case / therapist case scans degrade as injuries grow.

**Fix:** Add `index(therapist_id, status)` (and optionally date columns used by reports).

---

#### PERF-04 — High — Fixed-time reminders: every minute + PHP filter — ⚠️ PARTIAL

**Status (2026-09-19):** ⚠️ Still every-minute schedule; `QueueFixedTimeAppointmentRemindersAction` still filters profiles by `reminder_time` in PHP. ✅ Appointment batch query uses a SQL time window in `AppointmentReminderRepository`.

**Evidence:** `routes/console.php` schedules fixed-time reminders every minute; `QueueFixedTimeAppointmentRemindersAction` loads all fixed-time profiles then `filter`s by `reminder_time` in PHP. Reminder claim columns (`reminder_sent_at`, `reminder_job_id`) lack partial indexes suited to “unsent scheduled” scans.

**Impact:** Scheduler + DB load every minute; worsens with therapist count and daily bookings.

**Fix:** Filter `reminder_time` in SQL; sargable date/time window; partial index on unsent scheduled rows.

---

#### PERF-05 — High — Contact submissions CSV sync + unbounded list — ✅ CLOSED

**Status (2026-09-19):** ✅ Queued via `RequestAdminExportAction` / `GenerateAdminExportJob`; `listAll` accepts hard cap (`AdminExportLimits::MAX_ROWS`).

**Evidence:** Admin contact export via `ExportContactSubmissionsAction` / `listAll` pattern on request path.

**Impact:** Same class of cliff as PERF-01 for intake volume.

**Fix:** Queue + chunk/stream.

---

#### PERF-06 — High — Patient-record PDF hydrates entire clinical graph — ⚠️ OPEN

**Status (2026-09-19):** ⚠️ `ExportPatientRecordAction` still loads full graph (queued physio path hides latency, not memory).

**Evidence:** `ExportPatientRecordAction` (consumed by queued `GeneratePhysioExportAction`) loads injuries → sessions → exercises → form answers → documents, etc.

**Impact:** Queue worker memory spikes for long-history patients (long timeouts hide the cost).

**Fix:** Cap sections; chunk per case; fail-soft for oversized records.

---

#### PERF-07 — High — Queue/cache/session config defaults to `database` — ✅ CLOSED

**Status (2026-09-19):** ✅ Defaults are `redis`; production/staging fail-closed via `AssertProductionInfraConfiguration`; `REDIS_DB=0` / `REDIS_CACHE_DB=1` documented and defaulted.

**Evidence:** `config/queue.php`, `cache.php`, `session.php` default to `database` if env missing. `.env.example` prefers Redis but is not a runtime guarantee. `REDIS_DB` and `REDIS_CACHE_DB` both default to `0`.

**Impact:** Misconfigured prod turns every request into extra DB IO; cache/queue key collision risk.

**Fix:** Deploy fail-closed checks; distinct Redis DBs; treat Redis as required for prod.

---

### 4.2 Medium

| ID | Title | Status | Evidence | Fix |
|---|---|---|---|---|
| PERF-08 | Analysis Livewire public chart arrays | ⚠️ | `Filament/Physio/Pages/Analysis.php` many `public ?array` series | Keep series server-side or JS JSON; shrink dehydrate |
| PERF-09 | Admin Analytics same pattern | ⚠️ | `Filament/Admin/Pages/Analytics.php` | Same |
| PERF-10 | Unbounded case history lists | ⚠️ | `SessionRepository::listForCase`, appointment/document/form lists | Paginate / default last N |
| PERF-11 | `visitNumbersFor` loads full patient appointment history | ⚠️ | `AppointmentRepository::visitNumbersFor` | Windowed SQL / lookback limit |
| PERF-12 | Finance session fees via `LIKE` on description | ⚠️ | `TransactionRepository::sumSessionPayments` | Structured `session_id` FK + index |
| PERF-13 | Monthly neglected-cases mail sync | ⚠️ | `LaravelMonthlyNeglectedCasesMailer` `Mail::send` | Queue per therapist |
| PERF-14 | Broadcast notifications one-by-one | ⚠️ | `BroadcastNotificationsJob` | Bulk / chunked inserts |
| PERF-15 | Livewire tmp cleanup `allFiles()` | ⚠️ | `routes/console.php` daily | Prefix-scoped age cleanup |
| PERF-16 | Queue `after_commit => false` | ⚠️ | `config/queue.php` | Prefer `true` for mutating dispatches |
| PERF-17 | Correlated next-appointment subquery per patient row | ⚠️ ok at page 20 | `PatientRepository::listForTherapist` / physio list | OK at page size 20; revisit if page grows |

### 4.3 Low / Info

| ID | Title | Status | Notes |
|---|---|---|---|
| PERF-18 | Many separate cached metric queries on Analysis cold start | ⚠️ | Pack into one CTE / one cache key |
| PERF-19 | Unbounded `listAll` / `listForTherapist` helpers still exist | ⚠️ | Footguns for future callers |
| PERF-20 | Config DB default `sqlite` | ⚠️ info | Harmless if env always set |

---

## 5. Cross-cutting themes (broader view)

These are the patterns that matter more than any single ticket:

### A. “Patient user” ≠ “this therapist’s case”

Several belonging helpers prove `injury.user_id === patient.user_id` and stop. In a product that allows multi-therapist linkage / shared users, **tenant = therapist_id on the clinical row**. Gaps: case export, case/session guard, appointment injury attach. UI services that already pass `therapistUserId` are the model to standardize on.

### B. Livewire state is a security boundary

The codebase already knows this (`#[Locked]` used heavily on case/session IDs). Medical-history islands and a few pages still bind full `Patient` models — the highest-leverage inconsistency for PHI.

### C. Discovery vs ownership

Owned clinical CRUD is well-gated. The **add-patient directory** is a deliberate cross-tenant read surface. Treat it as a privacy product surface (masking, audit, match strength), not only as UX search.

### D. Sync work vs queued work

Physio exports are queued on a dedicated Redis `exports` connection — good. Admin patients / contact exports and some mail paths still run on the request or schedule thread — the first scale cliffs.

### E. Indexes must match predicates

Appointments are generally well indexed for therapist+date. Injuries and reminder “unsent” scans are not aligned with how the app actually queries.

### F. Defense in depth after the edge

RBAC + policies are strong. Remaining gaps are classic defense-in-depth: CSP enforcement, proxy trust, session encryption, webhook authenticity, upload sniffing.

---

## 6. Positive controls (keep these)

**Security**

- Panel middleware: `EnsureUserIsAdmin` / `EnsureUserIsPhysioTherapist` / `EnsureUserIsPatient`
- Broad `Gate::policy()` registration in `AppServiceProvider`
- EncryptedId + `DecryptsRouteIds` / `AuthorizesPhysioPatientAccess` on core clinical routes
- Feature tests including `tests/Feature/Security/CrossTenantIdorProtectionTest.php`
- Clinical `'encrypted'` casts; hashed OTPs / activation tokens (SHA-256)
- Login throttling + `LoginAttemptService` lockouts; Turnstile
- Contact honeypot + one-time token; public rate limiters
- Private R2 + short-lived URLs; upload size/mime allowlist; `UploadGuard` quota
- `LogRedactor` + `UncaughtExceptionReporter` → `system_errors`
- Security headers, sensitive response no-cache, Force HTTPS URL generation
- Whish fulfillment gated on live provider `collectStatus === success` (not callback alone)

**Performance**

- Cursor-paginated physio patient lists with `with('user')` / `withExists`
- Versioned analytics/finance caches; short-TTL dashboard appointment stats
- Physio PDF/XLSX exports queued (`GeneratePhysioExportJob`, Redis `exports`, long timeout)
- Appointment day/week eager loads; month view aggregated (not full model hydrate)
- Case report email via queued job/listener
- Appointment reminder send jobs are `ShouldQueue`
- Monthly neglected report chunks therapists

---

## 7. Hot paths that degrade first

1. Admin patients export / contact export (PERF-01, PERF-05)
2. Physio Analysis inactive list + cold cache + Livewire chart state (PERF-02, PERF-08)
3. Fixed-time reminder minute tick (PERF-04)
4. Patient case detail / full record PDF for long histories (PERF-10, PERF-06)
5. Injury filters by therapist without `(therapist_id, status)` (PERF-03)
6. Misconfigured non-Redis cache/queue (PERF-07)

---

## 8. Phased fix plan (edit this report as you complete)

**Rule:** one phase ≈ one PR. Do Phases 0→7 in order. Phases 8–10 may parallelize after Phase 2. Mark ☐ → ✅ when done (⚠️ = still open after 2026-09-19 re-verify).

### Tracker

| Phase | IDs | Theme | Status |
|------:|-----|-------|--------|
| 0 | — | Inventory + shared belonging / Livewire contract | ⚠️ |
| 1 | SEC-01 (+ SEC-12 note) | Lock public Livewire `Patient` models | ⚠️ |
| 2 | SEC-02 | Case/session/export belonging needs `therapist_id` | ⚠️ |
| 3 | SEC-05 | Appointment → injury tenant check | ⚠️ |
| 4 | SEC-04 | Patient-only phone search & link | ⚠️ partial |
| 5 | SEC-03 | Directory search privacy redesign | ⚠️ |
| 6 | PERF-01, PERF-05 | Queue admin + contact exports | ✅ |
| 7 | PERF-02, PERF-03, PERF-04 | Inactive SQL, injury indexes, reminders SQL | ⚠️ (PERF-04 partial) |
| 8 | SEC-07–11 | Whish, proxies, CSP, uploads, waiting list | ⚠️ (SEC-10 partial) |
| 9 | SEC-06, PERF-07, PERF-16 | Contact encryption + Redis / `after_commit` | ⚠️ (PERF-07 ✅ Redis fail-closed) |
| 10 | PERF-06, PERF-08–15, PERF-17–20, SEC-13–18 | Payload, lists, leftovers | ⚠️ |

---

### Phase 0 — Baseline inventory & shared contracts ⚠️

**Goal:** One belonging helper + one Livewire-state rule so later phases do not invent three variants.

**Do**
1. Inventory every caller of `caseBelongsToPatient` / export authorize / `PhysioCaseSessionGuard`, and every `public Patient $…` Livewire prop.
2. Agree contract: tenant = `injuries.therapist_id`; EncryptedId ≠ authorization; Livewire uses `#[Locked]` IDs + `authorize('view')` on mount and each section load.
3. Add failing Pest stubs for patient-key swap and foreign-injury export.

**Done when:** inventory exists; contracts agreed; no production behavior change yet.

---

### Phase 1 — SEC-01: Lock Livewire `Patient` state ⚠️

**Goal:** Medical-history / appointments-chain islands cannot be pointed at another therapist’s patient via snapshot tampering.

**Touch:** `PatientMedicalHistory`, `Patient*Section` Livewires, `PatientAppointmentsChain`.

**Do**
1. Replace `public Patient $patient` with `#[Locked] int $patientId`.
2. Resolve via Service/Repo scoped to acting therapist; `authorize('view')` on mount **and** every PHI read path.
3. Feature test: tamper dehydrated patient key → 403/404.
4. Document SEC-12 (shared history by `user_id`) as intentional or follow-up — no schema change here.

**Verify:** dehydrate swap attack fails closed.

---

### Phase 2 — SEC-02: Therapist tenant on case/session belonging ⚠️

**Goal:** Export / guard / session entry cannot treat “same patient user” as “this therapist’s case.”

**Touch:** `InjuryRepository::caseBelongsToPatient`, `PhysioExportController`, `GeneratePhysioExportAction`, `PhysioCaseSessionGuard`, `AuthorizesPhysioPatientAccess` callers.

**Do**
1. Require `injuries.therapist_id === actingTherapistId` **and** patient-user match (prefer one shared guard for UI + export + jobs).
2. Pest: Therapist A + shared patient + B’s injury EncryptedId → 403.

**Verify:** no remaining user_id-only case export / guard path.

---

### Phase 3 — SEC-05: Appointment → injury attach ⚠️

**Goal:** Appointment create cannot attach another therapist’s injury for a shared patient.

**Touch:** `AppointmentService::create()` injury check.

**Do:** Require `id` + `user_id` + `therapist_id === $data->therapistId` (reuse Phase 2 helper if available).

**Verify:** foreign injury rejected in unit/feature test.

---

### Phase 4 — SEC-04: Patient-only phone search & link ⚠️ partial

**Goal:** Staff phones never appear in add-patient search; link rejects non-patients.

**Touch:** `PatientSearchService::userByNormalizedPhone`, `searchPhoneOnly`, link/create `existingUserId` paths.

**Do**
1. Role-filter phone lookup to `UserRole::Patient`.
2. Reject link unless role is Patient.
3. Tests: staff phone → empty; link staff id → rejected.

**Partial (2026-09-19):** phone-only list query is role-scoped; `userByNormalizedPhone` + link assert still open.

**Verify:** staff never linkable via search.

---

### Phase 5 — SEC-03: Directory privacy redesign ⚠️

**Goal:** Cross-caseload directory hits do not dump full contact PII by default.

**Pick one product option then implement**
| Option | Behavior |
|--------|----------|
| A (preferred) | Mask phone/email/DOB until confirm link; stronger match (exact phone + DOB) |
| B | Search only within therapist network + invite-only linking |
| C | Keep discovery; audit every lookup + rate-limit + minimal fields |

**Also:** audit log for lookups; feature tests for masked vs confirmed payloads.

**Verify:** unmasked PII not returned until confirm (or chosen option B/C equivalent).

---

### Phase 6 — PERF-01 / PERF-05: Queue admin & contact exports ✅

**Goal:** Admin exports never `->get()` the full graph on the HTTP request.

**Touch:** `AdminExportController::patients`, `AdminPatientsExport`, `AdminPatientRepository::listAllWithFilters`, contact `ExportContactSubmissionsAction` / `listAll`.

**Do:** Mirror physio exports — job on Redis `exports`, chunk/stream, hard caps / required filters; HTTP returns queued/download-when-ready.

**Verify:** controller dispatches job; no sync full `get()` on request.

**Done (2026-09-19):** `RequestAdminExportAction` + `GenerateAdminExportJob` + `admin_export_requests`; analytics/patients/contact POST → queue; download via signed R2 URL; `MAX_ROWS` 10_000.

---

### Phase 7 — PERF-02 / PERF-03 / PERF-04: Hot-path SQL & indexes ⚠️

**Goal:** Fix the three daily growth cliffs.

| Sub | ID | Work | Status |
|-----|-----|------|--------|
| 7a | PERF-02 | `fetchInactivePatients` → SQL filter/sort + `LIMIT`; no hydrate-then-filter | ⚠️ |
| 7b | PERF-03 | Migration `index(therapist_id, status)` (+ optional date cols) | ⚠️ |
| 7c | PERF-04 | Reminder `reminder_time` in SQL; sargable window; index unsent rows | ⚠️ partial |

**Verify:** `EXPLAIN` on inactive + reminders; injury index in schema.

---

### Phase 8 — Edge hardening (SEC-07–11) ⚠️

| Sub | ID | Work | Status |
|-----|-----|------|--------|
| 8a | SEC-07 | Whish HMAC/shared secret and/or IP allowlist; rate-limit per `externalId` | ⚠️ |
| 8b | SEC-08 | `trustProxies` → LB/Fly CIDRs only (config-driven) | ⚠️ |
| 8c | SEC-09 | Shrink `unsafe-*`; CSP enforce after staging soak | ⚠️ |
| 8d | SEC-10 | Server-side finfo / mime map; extension from sniffed type | ⚠️ partial |
| 8e | SEC-11 | Waiting list: honeypot/token or Turnstile like contact | ⚠️ |

**Verify:** staging with real proxy IPs; bad Whish signature rejected; waiting-list abuse control present.

**Must not:** flip CSP enforce in prod without staging soak.

---

### Phase 9 — SEC-06 + PERF-07 / PERF-16: Contact at rest + Redis ⚠️

**Goal:** Contact identity harder after DB theft; misconfigured prod cannot silently use DB cache/queue.

**Do**
1. Encrypt/tokenize phone/email/DOB; searchable HMAC strategy; staging backfill plan.
2. Fail-closed Redis checks; distinct `REDIS_DB` vs `REDIS_CACHE_DB`.
3. Prefer queue `after_commit => true` for mutating dispatches.

**Verify:** encrypt round-trip; Redis DBs separated; deploy fails if Redis missing in prod.

---

### Phase 10 — Payload, lists, leftovers ⚠️

| Batch | IDs | Work | Status |
|-------|-----|------|--------|
| Charts | PERF-08, PERF-09 | Series server-side / JS JSON — not large public Livewire arrays | ⚠️ |
| Case lists | PERF-10, PERF-11 | Paginate / last-N; window `visitNumbersFor` | ⚠️ |
| PDF | PERF-06 | Cap/chunk clinical graph; fail-soft oversized | ⚠️ |
| Finance | PERF-12 | Structured `session_id` instead of `LIKE` | ⚠️ |
| Jobs / ops | PERF-13–15 | Queue neglected mail; chunk broadcasts; prefix-scoped tmp cleanup | ⚠️ |
| Hygiene | PERF-17–20, SEC-13–18 | Session encrypt prod; EncryptedId consistency; child policies; no new unbounded `listAll` | ⚠️ |

**Done when:** each row ✅ or **Won’t fix** with one-line reason next to the ID in §3–§4.

---

## 9. Verification matrix

| After phase | Verify |
|------------:|--------|
| 1 | Feature: dehydrate patient key swap → 403/404 |
| 2 | Feature: shared patient + foreign injury → export/guard 403 |
| 3 | Appointment create with foreign injury fails |
| 4 | Staff phone search empty; link non-patient rejected |
| 5 | Masked directory until confirm; audit row written |
| 6 | Admin/contact export job dispatched |
| 7 | `EXPLAIN` inactive + reminders; injury index present |
| 8 | Staging proxies / Whish / waiting-list controls |
| 9 | Staging restore + Redis separation + encrypt round-trip |
| 10 | Analysis payload smaller; case lists paginated |

---

## 10. Appendix — key file map

| Concern | Primary locations |
|---|---|
| Livewire Patient binding | `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php`, `…/Livewire/Patient*Section.php`, `PatientAppointmentsChain.php` |
| Case belonging | `InjuryRepository::caseBelongsToPatient`, `PhysioCaseSessionGuard`, `PhysioExportController`, `GeneratePhysioExportAction` |
| Directory search | `PatientSearchService` |
| Appointment injury | `AppointmentService::create` |
| Proxies / CSRF except | `bootstrap/app.php` |
| Admin export | `AdminExportController`, `AdminPatientsExport`, `AdminPatientRepository` |
| Inactive patients | `AnalyticsRepository::fetchInactivePatients` |
| Reminder fan-out | `QueueFixedTimeAppointmentRemindersAction`, `routes/console.php` |
| Injury indexes | `database/migrations/2026_04_29_000013_create_injuries_table.php` |
| User encryption | `app/Domains/Users/Models/User.php` casts |

---

*End of independent broader-view security & performance audit. Re-verified 2026-09-19 against `3b80315c`.*
