# Case-closed patient report email — Phase 1 recon

Date: 2026-07-22  
Scope: read-only application recon; this file is the only change. No application code or tests were run.

## Executive finding

The existing patient case-report renderer can be reused directly in a queued email worker. The email must use the same `reports_access_status = approved`, current `status = closed`, and `hasReport()` gate as the portal, and it should go to the same patient-or-guardian target user used by portal activation. Missing email should be a normal audited skip, not a case-close failure.

Recommended product behavior:

1. Send one automatic report email for the first-ever close/report availability event; do not resend merely because the case was reopened and reclosed.
2. Do not send PHI before report access is approved. If the first close occurs before approval, defer delivery and dispatch it when approval later transitions to `approved`, provided the case is still closed and has a report.
3. Queue delivery after commit and re-check all eligibility in the worker. Case close must never wait for PDF rendering or mail transport.

There is one blocking inconsistency to resolve in Phase 2: current code clears `report_generated_at` on reopen, although the architecture documents and task context describe it as a permanent first-close marker. This makes every reclose look like another first close.

## 1. Existing case-close flow

### Domain entry paths

Two domain close paths exist and both converge on `InjuryRepository::withReportAvailabilityFlag()`:

- `CloseCaseAction::execute()` -> `IInjuryService::closeCase()` -> `InjuryRepository::closeCase()`.
- `UpdateCaseAction::execute()` -> `IInjuryService::updateCase()` -> `InjuryRepository::updateCase()`; the repository helper sees a resulting `status` of `closed`.

The helper adds `report_generated_at = now()` when the resulting status is `closed` and the model's current value is null. The timestamp is written in the same Eloquent update as status/end date.

Important caller detail: the current Filament production UI does not call `CloseCaseAction`. Both visible close surfaces currently call `UpdateCaseAction`:

- Patient list edit modal/status dropdown: `PatientCases::updateCase()`.
- Case-detail dedicated close modal: `PatientCaseDetail::closeCase()`.

`CloseCaseAction` remains a valid domain entry point and has focused unit coverage, but `rg` found no application caller outside its own definition/tests. Therefore the hook must live below the Livewire layer and cover both service/repository paths; placing it only in either action or either page would be incomplete.

`InjuryService::updateCase()` already detects the actual transition with `! $wasClosed && $data->status === 'closed'`; `closeCase()` rejects an already-closed case. This service layer is the natural business-logic coordination point. The repository helper is the authoritative place that decides whether report availability was newly created, but a repository should not send mail itself.

### Reopen/reclose discrepancy

The documented behavior is permanent-marker semantics:

- `TheraLink-Patient-Account-and-Portal-Architecture.md` says `report_generated_at` is set on first close and not overwritten on reopen/reclose.
- `TheraLink-PRD.md` and `TheraLink-Project-Flows.md` repeat first-close-only behavior, with current `status = closed` separately hiding a report while reopened.

The current code does something different. `InjuryService::updateCase()` adds `report_generated_at = null` for every non-closed target status. `Batch2ValidationFixesTest` explicitly asserts that reopening clears the timestamp. On a later reclose, the repository therefore sets a fresh timestamp.

This means the task's proposed trigger, “when `report_generated_at` is initially set,” currently fires again after every reopen/reclose. It cannot distinguish first-ever close from reclose.

### Recommendation: no automatic resend on reclose

Do not resend on reopen/reclose by default. A reclose is primarily a status correction/workflow transition and does not guarantee that the report changed. Sending again risks a duplicate or effectively stale attachment and is more surprising than leaving the existing portal copy available. A deliberate future “email report again” action can cover intentional retransmission.

Phase 2 should first restore the documented invariant: reopening changes current status/end date but does not clear `report_generated_at`; portal access remains hidden because its gate separately requires current `status = closed`. Dispatch eligibility can then be based on a real transition to closed plus the report timestamp changing from null to non-null.

For delivery idempotency/retry safety, do not rely only on an audit lookup. Prefer a persistent sent/claimed marker (for example `case_report_emailed_at`, or an equivalently durable delivery record) with an atomic claim. This prevents duplicate sends from concurrent close requests or queue retries. The exact schema choice is a Phase 2 design detail, but a durable marker is needed if deferred-on-approval delivery is approved.

## 2. Existing report generation and access gate

### Renderer reuse

`RenderPatientCaseReportAction::execute(Injury)` is reusable as-is by a queue worker:

- It accepts only an `Injury` model.
- It eager-loads the patient/user, therapist/profile, ordered sessions, and session exercises.
- It calls DomPDF's `Pdf::loadView('exports.patient-case-report', ...)` and returns a `DomPdf` object.
- It does not read authentication, request, session, route, response, or portal state.
- Authorization is explicitly the caller's responsibility.
- It performs no storage write. A mail action can obtain the PDF bytes from the returned DomPDF object and attach those bytes, producing the same Blade-rendered content as portal view/download.

The Blade view is also transport-neutral: pure HTML/inline CSS with the report data and shared export logo. It contains diagnosis, clinical summary/notes, session history, exercise names, and pain data, so the attachment and any associated logging must be treated as PHI.

One timing consequence of on-demand rendering: the worker renders current database state, not a stored close-time snapshot. Closed-case mutation guards largely stabilize that state. The worker must nevertheless reload the case and re-check that it is still closed before rendering; if it was reopened while queued, skip/defer rather than emailing a report for an open case.

### Existing access rules

Both `PatientExportController::caseReport()` and `PatientReportViewService::getCaseReportForViewing()` require:

- the authenticated portal user owns the patient relationship (patient or linked guardian);
- `Patient.reports_access_status === PatientReportsAccessStatus::Approved`;
- `Injury.status === 'closed'` and `Injury::hasReport()`.

The public policies page also states that patients/guardians see clinical reports only after approving the therapist's report-access request. Sending the same clinical report as an email attachment is another disclosure channel, not a reason to bypass consent.

### Recommendation: gate and defer until approval

Do not send when the relationship is `not_applicable`, `pending`, or `declined`, even if an email exists. Sending anyway would bypass the product's explicit consent state and disclose the most sensitive report contents outside the protected portal.

Prefer defer-until-approval over a permanent skip:

- At close: record/audit `not_approved` and do not send.
- In `PatientPortalService::approveReportsAccess()`: after the state transition commits, enqueue eligible first-close reports for that exact patient-therapist relationship that are still closed, have a report, and have not already been emailed.
- A declined or expired request remains unsent. A later approved re-request may trigger the deferred send.

This adds a second dispatch trigger (approval) but keeps one shared eligibility/send action. A long-delayed queue job is not appropriate because approval may never occur and because polling a consent state is unnecessary. If the product chooses simple skip instead, no later automatic email will occur; the portal download remains available after approval. Recon recommendation is **defer on approval**, subject to explicit approval at the stop gate.

## 3. Patient/guardian contact resolution

Email lives on `users.email` and is nullable. The `patients` relationship identifies the clinical patient user through `Patient.user_id`; guardian contacts are `guardian_patients.guardian_user_id -> users`.

The established portal-activation target pattern is `IAccountActivationService` / `AccountActivationService`:

1. Use the patient user when the patient has their own activation phone.
2. Otherwise use the first linked guardian by oldest `guardian_patients.created_at`.
3. `resolveActivationTargetUser()` avoids treating a user who also owns a patient row as the guardian activation proxy and otherwise falls back safely to the patient user.

`PatientPortalActivationService` uses this resolver to label the activation destination as patient or guardian. `NotificationDispatcher` contains similar private phone-only logic, but it is duplicated and returns only a phone string; it is not the best reusable boundary for email.

Recommendation: extract/generalize a portal-contact target-user resolver from the existing activation logic (or add an email-target method at that service boundary), then read the selected user's email. Keep the established identity/routing semantics; do not silently reroute to a different person's email merely because the intended target has none. For guardian-managed patients, the selected guardian receives the attachment addressed as the guardian/representative, while the PDF remains the patient's report.

There is no separate `guardian_managed` flag. Current routing is derived from the patient user/contact plus oldest guardian link. Multiple-guardian selection is therefore deterministic but simplistic; Phase 2 should preserve it rather than invent a new guardian-priority rule within this task.

### Missing email

If the resolved patient/guardian target has a null/blank email, return normally without throwing or retrying. This is expected in a WhatsApp-first product and must not affect the already-completed close.

Record a structured audit such as `patient.case_report_email_skipped` with a non-PHI reason (`no_email`, `not_approved`, `case_reopened`, or `already_sent`) and recipient kind/user ID where useful. Any operational log should use only IDs, reason codes, and `LogRedactor::maskContact()` for a contact if one must be included. Never log the PDF bytes, diagnosis, notes, mail body, raw email, or an unredacted exception message.

## 4. Queueing, failure handling, and audit

### Queue recommendation

Use a queued job or queued listener implementing `ShouldQueue`, with `Queueable`, `InteractsWithQueue`, and `SerializesModels` as appropriate. Dispatch only an injury ID/delivery ID rather than serializing PDF bytes. Generate and attach the PDF inside the worker.

This matches the project's queue-backed external-delivery patterns, notably `SendTherapistActivationMessageListener` and `SendAppointmentReminderJob`, and avoids blocking Livewire case close. The configured queue connections use `after_commit = false`, so dispatch should explicitly use `afterCommit()` (or an after-commit event contract) to ensure the worker cannot read pre-close state.

The worker should re-query and re-check, in order:

1. injury and exact patient-therapist relationship still exist;
2. current status is closed and `hasReport()` is true;
3. reports access is approved;
4. intended patient/guardian target resolves and has a nonblank email;
5. the delivery has not already been claimed/sent.

Mail/PDF failure should use bounded retries/backoff appropriate for an external send. It must never roll back or surface as a close failure. Exception context written to logs/audit must pass through `LogRedactor::maskSensitiveSubstrings()`; do not include report content.

### Audit convention

Existing portal report disclosure actions use `IAuditLogService`:

- `patient.case_report_downloaded`
- `patient.case_report_viewed`

Reports-access decisions likewise use `patient.reports_access_approved` / `patient.reports_access_declined`. Automated appointment reminders audit sent, skipped, armed, and final-failure outcomes through the same service. The consistent convention is therefore to audit automatic report-email outcomes through `IAuditLogService`, never `AuditLog::create()`.

Recommended action names:

- `patient.case_report_emailed` after confirmed mail handoff/send;
- `patient.case_report_email_skipped` for terminal expected skips, with a reason code;
- `patient.case_report_email_failed` only on final failure after retries, with redacted exception metadata.

Target the `Injury`. Use actor `null` for the queue/system action, optionally retaining the initiating actor ID only as non-PHI metadata if product audit requirements need it. Safe metadata is limited to channel, recipient kind/user ID, attempt count, and reason; raw contact and clinical fields should not enter `old_values`/`new_values`.

## Phase 2 proposed shape (not implemented)

Keep orchestration below Livewire:

1. Correct/preserve the permanent `report_generated_at` invariant on reopen.
2. At a genuine first transition to closed/report-created, call one case-report delivery coordinator after the close write.
3. The coordinator either queues immediately when approved or records the consent-gated deferred state.
4. On `pending -> approved`, invoke the same coordinator for eligible closed, unsent reports.
5. A queued worker delegates to a service/action that resolves contact, renders with `RenderPatientCaseReportAction`, sends the mailable attachment, and audits the result.
6. Use durable idempotency so reclose, duplicate dispatch, concurrency, and retries cannot send duplicates.

Focused Phase 2 tests should cover only the requested matrix: approved + email sends with the real PDF attachment; missing email skips/audits; reopen/reclose does not resend; not-approved close defers and approval sends (plus no send while still unapproved). No full suite.

## Decisions requested at stop gate

Please explicitly approve or change these two recommendations before Phase 2:

1. **Reopen/reclose:** one automatic email on first-ever report availability; no automatic resend on reclose. Restore `report_generated_at` as the documented permanent marker.
2. **Consent gate:** never email before `reports_access_status = approved`; defer and enqueue on later approval if the case remains closed and has not already been emailed.

Also acknowledge the durable idempotency marker/delivery-record need; without it, the first-close-only and deferred-delivery guarantees are not race/retry safe.
