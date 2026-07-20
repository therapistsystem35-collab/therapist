# Physio Panel — Page 8: Analytics

`/physio-dashboard/analysis` — period filters (weekly/monthly/yearly/custom), Patient/Session/Case analytics, inactive-patients table + exports, export-lock UX.

## 🔒 Security

- Confirm every analytics query is strictly scoped to the logged-in therapist — analytics aggregates are exactly the kind of feature where a scoping bug could leak cross-therapist volume/business data (e.g. total session counts) without leaking individual PHI, which is easy to overlook as "not sensitive" but is still competitively/contractually sensitive.
- Excel/PDF export — confirm the export action re-validates therapist scope server-side at generation time, not just trusting whatever filter state the client last displayed.
- Inactive-patients export — confirm it contains only this therapist's own patients, even if the underlying query shares code with any admin-level aggregate reporting.
- Confirm exported files (Excel/PDF) don't get cached/served from a shared or predictable temp path that another authenticated user could guess and download.

## 🎨 UI

- Export lock (Alpine) — confirm rapid double-clicking the PDF or Excel export button doesn't queue two overlapping export jobs or produce two conflicting downloads; the lock should visibly disable the button while a download is in flight.
- Custom period range — confirm invalid ranges (end date before start date, a range spanning years for a "custom" pick) are rejected with clear messaging rather than silently producing an empty or nonsensical chart.
- Inactive-patients table — confirm the "Days inactive" column recalculates correctly relative to "now," not a stale value cached alongside the rest of the page's period-scoped data.
- Confirm charts render correctly (not blank) after Filament SPA navigation away and back, per the confirmed `@script`/`$wire.on()` re-render pattern used elsewhere — regression-check this specific page's chart wiring, since analytics has several charts (session/case breakdowns) that all need the same treatment.
- Flagged-count badge on the inactive-patients section — confirm it updates immediately when the period filter changes, not lagging behind the rest of the page.

## ⚡ Performance

- Period filter switching (weekly → monthly → yearly → custom) — confirm each switch triggers a properly scoped, indexed query rather than pulling all-time data and filtering in PHP.
- Multi-sheet Excel export (`AnalyticsExport`) for a therapist with a large historical dataset (years of sessions/cases) — confirm this doesn't time out or exceed memory building all sheets in PHP before streaming.
- `therapist:{id}:inactive_patients` cache (300s TTL, invalidated via `AppointmentScheduleAnalyticsObserver`) — confirm this observer actually fires on every relevant appointment/session mutation, not just some, or the "days inactive" figure could silently drift from reality for extended periods.
- Confirm the analytics page doesn't recompute all four category breakdowns (Patient/Session/Case/Financial-placeholder) even when only one is currently visible/expanded in the UI, if the sections are collapsible.

## 🔀 Logic Flow

- Patient Analytics demographic breakdown (gender/age/nationality) — confirmed as partially unconfirmed/incomplete; confirm exactly what currently exists rather than assuming full PRD §4.8.1 coverage.
- Financial Analytics section (PRD §4.8.4) — confirm this is genuinely absent here (distinct from the separate Income Statement manual ledger) rather than a half-wired section that could show misleading partial revenue figures.
- Session Analytics status breakdown (Completed/Cancelled/No-show) — confirm this correctly reflects the *actual* current status of each appointment, including any that were auto-transitioned to No-show by the scheduled job, not just manually-set statuses.
- Case Analytics average duration (open-to-close) — confirm a case that's been reopened and reclosed multiple times calculates duration sensibly (e.g. total open time, or just first-open-to-latest-close) and that this calculation method is a deliberate, documented choice rather than an accidental artifact of whatever query was easiest to write.
- Inactive-patient flagging interacting with patient deactivation — confirm a patient who's been manually deactivated (`is_active = false`) doesn't also show up as "flagged inactive" in a confusing double-signal way; these are two different concepts (administrative deactivation vs behavioral inactivity) that shouldn't visually blend into one ambiguous status.
