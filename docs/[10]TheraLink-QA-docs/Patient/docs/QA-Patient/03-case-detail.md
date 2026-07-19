# Patient Panel — Page 3: Case Detail (Drill-down)

`/patient-dashboard/case/{injuryId}` — case title/status, closed-case report banner (view + download), session history, on-demand case/session PDFs via DomPDF.

## 🔒 Security

- **`mount(int $injuryId)` resolves the matching `patients` row and re-validates `userOwnsPatient()` + approved status** — confirm this is re-derived fresh from the `injuryId`, not assumed from whatever context the previous page (Therapist Detail) already validated; a direct URL hit with a crafted `injuryId` belonging to an unrelated relationship must be rejected independently at this page too.
- **`downloadSessionReport(int $sessionId)` must verify the session belongs to the *mounted* injury** — confirm a crafted request substituting a `sessionId` from a *different* case (even one belonging to the same patient, or worse, a different patient entirely) is rejected, not just checked against "does this session belong to some case this patient can see."
- **Case report gate: `approved` + `status = closed` + `hasReport()`.** Confirm all three conditions are independently required — test each failing alone: relationship approved and case closed but `report_generated_at` never set (shouldn't show); relationship approved and report exists but case status somehow shows `active` (reopened) — confirm report is hidden again per the documented reopen-hides-report rule.
- **Inline view routes (`/patient-dashboard/view/case/{injuryId}`, `/view/session/{sessionId}`) use the same panel auth middleware** — confirm these GET routes can't be hit by an unauthenticated request or a session belonging to a different role (Physio/Admin) even by directly pasting the URL.
- **Audit logging for view vs download must be genuinely distinct events** (`*_viewed` vs `*_downloaded`) — confirm both fire correctly and that repeatedly refreshing an inline-view URL doesn't spam duplicate audit rows in a way that would make the audit trail noisy/useless for a real investigation.
- **Confirm the PDF itself never embeds another patient's data** — since DomPDF renders server-side from the mounted injury's data, verify there's no shared-template caching bug where a rapid sequence of different patients' report generations could ever cross-contaminate (a real risk if any part of the render pipeline uses a shared/reused temp file name).

## 🎨 UI

- **Closed-case report banner clarity** — confirm the banner clearly distinguishes "View" (inline, `Content-Disposition: inline`) from "Download" (force-save via `streamDownload()`), since these are two different actions with different browser behavior that a patient should understand before clicking.
- **Case report unavailable state (before first close)** — confirm this reads as "not ready yet" rather than looking like a broken/missing feature; a patient with an active ongoing case shouldn't be confused into thinking something is wrong.
- **Session history list** — confirm each session's download availability is clear per-session (not every session may have a report ready, depending on completion status) — a patient shouldn't tap a session expecting a PDF and get a silent failure.
- **Reopened-case banner disappearance** — confirm that when a case is reopened (report hidden again), the patient sees a clear, non-alarming explanation ("Your therapist has reopened this case — a new report will be available once it's closed again") rather than the report link just vanishing with no context, which could look like data loss.
- **Responsive PDF viewing at 375px** — confirm the inline-view experience is usable on mobile (many patients will realistically be viewing this on a phone browser's built-in PDF viewer), not assuming desktop-only PDF rendering.

## ⚡ Performance

- **DomPDF generation is synchronous, on-demand, at view/download time** (nothing pre-generated or cached, per architecture) — confirm generation time stays acceptable for a case with a long session history and rich assessment data; a patient shouldn't face a long unexplained wait with no loading indicator.
- **Signed/inline view routes — confirm no unnecessary re-generation of the same PDF on rapid repeated requests** (e.g. a patient accidentally double-clicking View) — consider whether short-lived caching of a just-generated PDF is warranted here to avoid redundant DomPDF renders for the same immutable closed-case data.
- **Session history for a long-running case (years, many sessions)** — confirm the list is paginated or otherwise bounded rather than rendering every historical session at once on a single page load.

## 🔀 Logic Flow

- **Case reopened after report was already downloaded once.** Patient downloaded the original closed-case PDF; therapist reopens the case, does more sessions, closes it again. Confirm the patient's *next* download reflects the updated data (new sessions included), not a stale cached copy of the first-close version — and confirm there's no ambiguity about which "version" of the report a patient has in hand if they compare an old downloaded file to a newly generated one.
- **Session report requested for a session that's Planned or Cancelled, not Completed.** Confirm the system correctly withholds a session-report download for non-completed sessions (only completed sessions should produce a meaningful report) rather than generating an empty/nonsensical PDF.
- **Consent (`reports_access_status`) flips to `declined` while a patient has this exact Case Detail page open in a stale tab.** Confirm any further action on the stale page (attempting a download) is rejected server-side on the *next* interaction, even though the page was validly loaded before the decline happened.
- **Two different sessions within the same case both flagged with high pain scores (pre/post) — confirm the case-level report correctly aggregates/displays this data consistent with how the therapist-side case timeline color-codes it, so the patient-facing PDF and the therapist-facing timeline never tell visually inconsistent stories about the same clinical data.
- **A guardian downloads a case report on behalf of a ward, then the ward later claims their own account.** Confirm the audit trail correctly attributes the historical download to the guardian's `user_id` at the time it happened (not retroactively reattributed to the child's new independent identity), preserving an accurate historical record of who actually accessed what and when.
