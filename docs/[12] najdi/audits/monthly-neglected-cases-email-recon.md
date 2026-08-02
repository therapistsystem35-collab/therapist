# Monthly Neglected Cases Email — Phase 1 Recon

Date: 2026-07-22  
Scope: investigation and recommendations only. No application code was changed and no tests were run.

## Executive summary / stop-gate recommendations

1. Reuse the Task F query definition, DTO, constant, ordering, and mapper, but **do not call
   the existing dashboard method as the report API**. The existing method always applies a
   SQL limit and is intentionally bounded. Extract its shared query/mapping internals and add
   an explicitly unbounded per-therapist repository method for the monthly report.
2. Process therapists in ID-ordered chunks and execute the canonical query once per therapist.
   The connected database currently has only 12 linked therapists, and the established expected
   roster scale is low thousands of patients per therapist. Per-therapist processing keeps memory,
   export generation, skip behavior, idempotency, and failure isolation bounded. A single global
   result grouped in PHP saves queries but can load every clinic's qualifying case rows at once and
   does not remove the need to build one workbook/email per therapist.
3. Build a new, single-sheet neglected-cases export. The Analytics inactive-patients exports are
   useful only as Maatwebsite/Excel and styling/formula-safety examples; their data definition is
   materially different and must **not** be reused as-is.
4. Send to the linked therapist user's `users.email`. The column is nullable, although the
   currently connected PostgreSQL database has **0 missing emails among 12 linked therapists**.
   Keep a runtime blank-email guard, log a warning with IDs only, and continue.
5. Use a lightweight delivery table with a database unique key on therapist plus report month as
   the authoritative duplicate guard. Scheduler overlap protection is complementary, not a durable
   record of delivery.
6. Catch failures around each therapist's query/export/send unit, log sanitized operational context,
   mark the delivery attempt failed, and continue. A successful outbound clinical-data report is
   audit-worthy; record it through `IAuditLogService`, never `AuditLog::create()`.

## 1. Reusable Task F query logic

### Exact existing API

The Task F implementation is:

```php
App\Domains\Patients\Repositories\PatientRepository::findPendingFollowUpsForTherapist(
    int $therapistUserId,
    int $limit = 6,
): Illuminate\Support\Collection
```

Its contract is declared with the same signature in
`app/Domains/Patients/Interface/Repositories/IPatientRepository.php:79-82`; the implementation is
at `app/Domains/Patients/Repositories/PatientRepository.php:269-324`. It returns
`PendingFollowUpData` objects from
`app/Domains/Patients/DTO/Patient/PendingFollowUpData.php`.

The shared domain constant is
`PatientRepository::PENDING_FOLLOW_UP_DAYS = 30` (`PatientRepository.php:36`). Open statuses are
the repository-owned `['active', 'on_hold']` constant (`PatientRepository.php:38-39`). The query:

- joins the therapist-owned patient row to the therapist-owned injury;
- qualifies at **case grain**, so one patient with two overdue open cases produces two rows;
- excludes any case having a therapist-owned workout session on or after the cutoff;
- uses `MAX(workout_sessions.session_date)` for display and oldest-first ordering;
- includes cases with no sessions because `NOT EXISTS` is true and the maximum is `NULL`;
- eager-loads the patient user in one additional constant query; and
- applies `LIMIT max(1, $limit)` unconditionally.

The method is therefore not directly reusable for a complete report. Passing an arbitrarily large
integer would obscure its bounded dashboard contract and is not a real unbounded API. Recommended
Phase 2 design:

- retain `findPendingFollowUpsForTherapist(..., $limit = 6)` for the dashboard;
- add a clearly named full-list contract, for example
  `findAllPendingFollowUpsForTherapist(int $therapistUserId): SupportCollection`; and
- make both methods use one private canonical query builder and one DTO mapper so status, cutoff,
  scoping, ordering, and never-session behavior cannot drift.

The report needs case status, which `PendingFollowUpData` does not currently expose. Select
`injuries.status` in that same canonical query and extend the DTO/read model rather than issuing a
second lookup or rebuilding the query in the export.

### Boundary wording

Task F's implemented behavior is strictly **more than 30 days**, not inclusive 30 days. On a run
date of July 22, a June 22 cutoff session is excluded because the SQL rejects sessions
`>= cutoff`; only a last session before the cutoff qualifies. The task title's “30+ days” is
therefore slightly looser wording. Because this task explicitly requires Task F's exact existing
definition, Phase 2 should preserve the strict boundary. Changing it to include exactly day 30
would be a cross-feature business-rule change and should be separately approved.

Never-session open cases are included immediately, exactly as Task F implements them; no case-age
grace period is applied.

### Per-therapist versus global query

Recommendation: iterate linked therapist profiles in `chunkById()` order, eager-load each linked
user, then run the full canonical query for that therapist.

At the connected environment's current 12 therapists, the difference between 12 indexed case
queries and one global query is negligible. At the expected low-thousands-of-patients-per-therapist
scale, per-therapist execution has the more useful bound: only one therapist's DTO collection and
workbook bytes need to exist at a time. It also naturally supports “no rows means no email,” a
per-therapist delivery guard, and catch/continue failure isolation. Existing indexes documented in
Task F support the therapist/case/session predicates.

A global query ordered by therapist could reduce database round trips at a very large therapist
count, but grouping a normal collection would make peak memory proportional to the entire clinic.
It is not recommended at current/expected scale. A streaming global reader could be revisited only
after measurements demonstrate that per-therapist query overhead is material.

## 2. Existing scheduler, Excel, and mail conventions

### Scheduler and command registration

Laravel 12 loads console routes through `bootstrap/app.php`'s `commands` route. Scheduled tasks are
registered in `routes/console.php`, not an application console kernel. Current command examples are:

- `theralink:reconcile-storage` daily at 02:00;
- `theralink:grant-subscription-expiry-grace` daily at 06:00; and
- `theralink:check-subscription-expiry` daily at 08:00.

`GrantSubscriptionExpiryGraceCommand` is a thin command delegating to
`SubscriptionExpiryGraceService`; `CheckSubscriptionExpiryCommand` contains older orchestration
logic and its own duplicate check. The thin-command/service pattern is the better fit for this task.
The Docker `scheduler` service runs `php artisan schedule:work`, and application time is
`Asia/Beirut` (`config/app.php:82`).

Recommended registration is a named monthly schedule in `routes/console.php`, for example
`monthlyOn(1, '09:00')`, with `withoutOverlapping()`. `onOneServer()` is also reasonable because the
project uses shared Redis, but neither scheduler mutex replaces the database delivery guard: mutexes
do not cover a later manual command invocation or provide delivery history.

### Excel exports and the Analytics discrepancy

The project has `maatwebsite/excel ^3.1`. Relevant examples are:

- `AnalyticsExport`, a `WithMultipleSheets` workbook that includes `InactivePatientsSheet`;
- `InactivePatientsExport`, a standalone `FromCollection` export; and
- `ExportPhysioInactivePatientsExcelAction`, which uses `Excel::raw(..., XLSX)` and returns an
  `ExportBinary` containing bytes, filename, and XLSX MIME type.

Those are good precedents for generating attachment bytes, headings/styles, auto-sizing, and
`SpreadsheetFormulaGuard` use. The new export must sanitize every patient/case string that could
begin with spreadsheet formula syntax.

The existing inactive-patient data logic is **not semantically reusable**. In
`AnalyticsRepository::fetchInactivePatients()` (`app/Domains/Analytics/Repositories/AnalyticsRepository.php:562-617`), it:

- derives “last session” from the date of a completed `appointment_schedule`, not from
  `workout_sessions.session_date`;
- treats only injury status `active` as open, omitting `on_hold`;
- substitutes `patients.created_at` for never-appointment patients;
- operates at patient grain and reports an open-case count rather than one row per qualifying case;
- hydrates all candidates, then filters/sorts them in PHP; and
- uses a separate 300-second cache for the UI path (the export bypasses that cache but still uses
  the mismatched query).

`InactivePatientsSheet` also has a fixed five-column Analytics layout and consumes that Analytics
array shape. Reusing it would silently change Task F's definition and omit the required case title
and status. Create a dedicated neglected-cases export/sheet fed only by the canonical Patient domain
DTOs. Reuse export infrastructure and safe styling patterns, not the Analytics query or sheet.

### Mail / Mailtrap conventions

There is one repository-native Laravel mailable: `ContactFormReceived`. It uses the modern
`Envelope` and `Content` methods with HTML and text Blade views. `ContactSubmissionService` sends it
synchronously with `Mail::to(...)->send(...)` and catches `Throwable`, logging a structured error
without exposing the submitted email or exception message.

There is no existing attachment-bearing mailable to copy. The new mailable should follow the same
`Envelope`/`Content` style and add Laravel's `attachments(): array`, attaching the in-memory
`Excel::raw()` bytes with an `.xlsx` filename and
`application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` MIME type. Keeping workbook
creation in an export/action and attachment declaration in the mailable preserves the existing
layering.

Mailtrap is not coupled through a project-specific class. Mail delivery uses Laravel's configured
mailer: `.env.example` defaults to `MAIL_MAILER=log`, while the environment parity recon records
production as SMTP. The SMTP transport can point to Mailtrap without application code changes.

The named `TherapistAccountCreated` activation path is not an email precedent: it dispatches a
queued listener that sends an activation message through `IMessageChannel`/WhatsApp. It is still a
useful failure-isolation precedent because it catches delivery failures, logs them, and prevents the
failure from escaping its unit of work.

## 3. Recipient and workbook content

### Recipient source and missing email handling

`TherapistProfile` belongs to `User`; email exists only on `users.email`. The users migration defines
email as nullable, so missing email is a valid persisted state. Use the linked non-soft-deleted user
and normalize with `trim((string) $user->email)` before deciding whether to send.

A count-only query run inside the application Docker container against the currently connected
PostgreSQL database found:

- linked therapist profiles: 12;
- linked therapist profiles with `NULL` or blank `users.email`: 0.

This is an environment snapshot, not a production invariant. Phase 2 must still skip a blank email,
write a `Log::warning` containing `therapist_profile_id`, `therapist_user_id`, and report month (but
not an email or patient data), increment the command's skipped count, and continue. An admin
notification is not recommended for this first version: it introduces a second notification policy
and recipient choice not present in the requirement. Logs make the operational defect visible
without blocking other therapists.

Under the literal “each therapist” requirement, do not introduce an unrequested subscription,
`is_active`, or `blocked_at` eligibility filter; select every current profile with a linked,
non-soft-deleted user. If disabled/blocked therapists must be excluded from clinical emails, that is
a recipient-policy change requiring explicit approval before implementation.

### Recommended rows and columns

Use one row per qualifying open case, matching Task F's case-grain definition. A patient may appear
more than once when multiple cases independently qualify. Recommended columns:

1. Patient name
2. Case title
3. Case status (`Active` or `On hold`)
4. Last session date in an unambiguous date format, or `Never`
5. Days since last session, or `Never` for a never-session case

Therapist name is redundant in a therapist-specific workbook and should instead appear in the
email/workbook title or filename if desired. Omitting it also avoids repeating the same value in
every row. The report should not add phone, email, file number, or unrelated clinical fields.

## 4. Idempotency, failures, logging, and audit

### Durable monthly duplicate guard

Logs are not a reliable idempotency store, and a cache-only marker can expire or be lost. Add a
small delivery ledger owned by the report domain, with at least:

- therapist user/profile foreign key;
- `report_month` stored canonically as the first day of the month;
- state such as `processing`, `sent`, or `failed`;
- `started_at`, `sent_at`, and timestamps; and
- a database unique constraint on `(therapist_user_id, report_month)`.

The service/action should atomically claim the month before generating/sending. A second scheduled
or manual execution skips a `sent` or currently `processing` claim. A caught failure marks the claim
`failed`, allowing a deliberate retry while still proving that no successful second send occurs in
the same month. Stale `processing` recovery should be conservative and logged because no relational
transaction can atomically commit an SMTP delivery and a PostgreSQL row; there is always a narrow
crash ambiguity around external delivery. This table plus `withoutOverlapping()` gives the requested
practical duplicate protection and a testable source of truth.

Do not create a delivery record for therapists with zero qualifying rows or no email: neither case
sent a report. Query qualification should happen before the claim, and the report service—not the
command—should own the “who gets an email” decision.

### Failure isolation and operational logs

Wrap each therapist's query, export, mailable construction, send, and delivery-state update in its
own `try/catch (Throwable)`. On failure:

- best-effort mark that therapist/month claim failed;
- `Log::error` a stable event name with therapist IDs, report month, stage if known, exception class,
  and a redacted message only if useful;
- do not log the recipient email, patient names, case titles, workbook bytes, or secrets; and
- continue to the next therapist.

The command should finish with sent/skipped/failed counts. A per-recipient failure should not make
the whole batch abort; returning a successful command exit after completing the batch is consistent
with the requirement, while the nonzero failed count remains visible in logs/console output.

This matches the structured catch-and-log approach in `ContactSubmissionService` and the
catch/continue behavior of activation delivery. Existing subscription and storage scheduled batches
are not audit-logged. Appointment reminder deliveries are audit-logged through `IAuditLogService`,
and patient report downloads plus admin analytics exports also have audit precedent; ordinary
physio Analytics downloads currently do not, so existing export audit coverage is inconsistent.

Because this operation automatically sends a patient-identifying clinical workbook outside the
application, recommendation is to audit each **successful** report delivery through
`IAuditLogService`, targeting the therapist user and recording only report month, row count, format,
and channel. Missing-email skips and delivery failures belong in operational logs, not audit rows.
No inline `AuditLog::create()` should be added.

## Phase 2 proposed architecture

- Artisan command: orchestration/output only; delegates once to a report batch service/action.
- Batch service/action: chunks therapists, asks a per-therapist service/action to process each, and
  isolates failures.
- Patient repository: shared canonical Task F builder/mapper plus the explicit full-list method.
- DTO/read model: add case status while retaining patient/case/session fields.
- Dedicated export: receives already-qualified DTO rows; does not query Analytics.
- Dedicated mailable: email copy plus in-memory XLSX attachment.
- Delivery repository/model/table: atomic monthly claims and state transitions.
- Audit: successful sends only through `IAuditLogService`; operational issues through `Log`.
- Schedule: first day of each month in the application `Asia/Beirut` timezone, named and protected
  against overlap.

## Stop gate

Phase 1 is complete. No production code or tests have been changed or run. Phase 2 should not begin
until the recon recommendations—especially the strict Task F day-30 boundary, case-grain rows,
per-therapist processing, dedicated export, database delivery ledger, and successful-send audit—are
explicitly approved.
