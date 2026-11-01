# Patient · Case detail (sessions, progress, reports)

| | |
|---|---|
| Tracker id | P5 |
| URL | `/patient-dashboard/case/{encryptedInjuryId}` |
| Page class | `app/Filament/Patient/Pages/CaseDetail.php` |
| Main view | `resources/views/filament/patient/pages/case-detail.blade.php` (815 lines, includes an inline Chart.js script) |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, `play` @ 7ece837c |

---

## 1. Route and access

- **URL:** slug `case/{encryptedInjuryId}` (`EncryptedId::encode(injuries.id)`); hidden from nav; Home nav item stays active.
- **Checks in `mount()`:** patient role (403) → decode → `PatientPortalService::findInjuryById` (404) → relationship row = `findPatientForInjuryRelationship(injury.user_id, injury.therapist_id)` (404) → `userOwnsPatient(me, patient.id)` (403) → `reports_access_status === approved` (403). Stores `#[Locked] injuryId`, `patientId`.
- **Title:** injury title, fallback "Case".
- **Breadcrumbs:** Home → {therapist "First Last", fallback "Therapist"} (→ Therapist detail) → {case title}.
- PDF routes (panel routes, `throttle:pdf-exports`): `filament.patient.report.session.view` `/view/session/{id}` (inline PDF), `filament.patient.exports.session` `/exports/session/{id}`, `filament.patient.exports.case` `/exports/case/{id}` (closed cases only).

## 2. Source files

| Kind | File | Role |
|---|---|---|
| Page class | `app/Filament/Patient/Pages/CaseDetail.php` | data + 3 server calls |
| View | `resources/views/filament/patient/pages/case-detail.blade.php` | page + exercises modal + chart script |
| Export controller | `app/Http/Controllers/Exports/PatientExportController.php` (`caseReport`, `sessionReport`) | queues PDF exports |
| Inline PDF view | `PatientPanelProvider` closures → `PatientReportViewService::getSessionReportForViewing()` | |
| Components | `x-filament::page`, `x-ui.breadcrumb`, `x-ui.admin-page-header` (meta), `x-ui.empty-state` ×3, `x-form-modal` | |
| CSS | `css/filament/Patient/Pages/case-detail.css`, `css/filament/Patient/Pages/dark-overrides.css` | |
| JS | inline `@script`: lazy Chart.js 4.4.1 (from `config('vendor-assets.chart_js')`, CSP nonce from `window.__theralinkCsp`) built when the canvas scrolls into view (`IntersectionObserver`, rootMargin 120px) | |

## 3. Layout structure

```
div.cd-page [x-data: exercisesModalOpen, exercisesModalSubmitting, openExercisesModal(), closeExercisesModal(), openSignedDocument()]
├ a.pt-back-link "← Back to treatment cases"               → Therapist detail
├ x-ui.breadcrumb.pt-desktop-breadcrumb (truncate)
├ x-ui.admin-page-header title={case title | "Untitled case"} subtitle="Active since {M d, Y}" | "Closed {M d, Y}"
│   meta: span.admin-page-header__badge(--success "Active" | --muted "Closed")
├ section.pt-treatment-summary aria-label="Treatment activity"
│   div > span.pt-treatment-summary__value {total} + span.pt-treatment-summary__label "Session(s) recorded"
│   div > span.pt-treatment-summary__value.pt-treatment-summary__value--date {latest M j, Y | "No sessions yet"} + label "Latest session"
├ [sessions with pain data > 0] section.cd-progress-section aria-label="Pain progression"
│   div.cd-progress-stats > div.cd-progress-stat (value + "Session(s) with pain data") [+ closed: a.cd-case-download-btn "Download case report"]
│   [hasChart] div.cd-pain-chart-card > .cd-pain-chart-card__head ("Pain progression" / "Before and after pain levels across sessions")
│                                      > .cd-pain-chart-card__canvas-wrap > canvas#cd-pain-chart-canvas role=img
│              script#cd-pain-chart-payload type=application/json  (payload)
├ [closed and no pain data] div.cd-case-download-row > a.cd-case-download-btn "Download case report"
├ section.cd-sessions-section
│   div.pt-section-heading > h2.cd-section-label "Session history" + span.pt-section-hint ("Newest first" | "Newest {shown} of {total}")
│   DESKTOP: div.cd-table-wrap > table.cd-table  columns Date · Duration · Exercises · Payment · Actions
│     Date cell: span.cd-session-dot.cd-session-dot--{neutral|red|amber|green} + span.cd-session-number "Session {ordinal}" + date (M d, Y)
│     Duration "{n} min" | "—" · Exercises (comma list | "—") · Payment span.cd-payment-badge(--paid "Paid" | --unpaid "Not paid") with __dot
│     Actions div.cd-action-group: a.cd-download-icon-btn "View report" (new tab) · a "Download PDF" · button "Exercises"
│   MOBILE: div.cd-session-cards > article.cd-session-card
│     head: label (dot + "Session {n}" + " · Latest" on first) + p.cd-session-card__title (date) + payment badge
│     dl.cd-session-card__details: Duration · Exercises (--full)
│     div.cd-session-card__actions (same 3 actions)
│   or x-ui.empty-state icon=calendar-days "No sessions yet" / "Sessions for this case will appear here once your therapist logs them."
└ div[x-trap.inert.noscroll] > x-form-modal "Session exercises" / "Sets, reps, and attachments for this session." (dialog-id patient-session-exercises, modal-class cd-exercises-modal)
    div.cd-exercises-modal-body
      [no session] compact empty-state "Select a session" / "Choose Exercises on a session row to load details."
      div.cd-session-exercises-panel
        p.cd-session-exercises-date
        [notes/feedback/treatment] div.cd-session-info-block > .cd-session-info-field × (label "Session notes" / "Feedback" / "Treatment" + text)
        article.cd-exercise-card × n
          h3.cd-exercise-card__title
          dl.cd-exercise-meta > div.cd-stat-chip × (sets "sets" · reps "reps" · duration_seconds "sec" · weight "kg", 1 decimal trimmed) — each with icon, value, unit, hidden dt
          [equipment] p.cd-exercise-equipment · [notes] p.cd-exercise-notes
          [attachments] div.cd-exercise-attachments > p "Attachments" + ul > li
              a.cd-attachment-link--video "Watch video" (exercise.video_url, new tab)
              button.cd-attachment-link--image|--file {file name | "Image" | "Document"}
        or compact empty-state icon=heart "No exercises yet" / "No exercises recorded for this session."
    div.tm-footer > button.tm-btn.tm-btn--cancel "Close"
```
Pain dot by `pain_level_after`: null → neutral, ≥7 red, ≥4 amber, else green.
Session ordinal = SQL `ROW_NUMBER()` over the whole case (oldest = 1); fallback total − index.

## 4. Interactive elements

| # | Trigger | Type | What opens or changes | File:line | Alpine / Livewire |
|---|---|---|---|---|---|
| I1 | back link / breadcrumbs | link | Therapist detail / Home | :56 | — |
| I2 | "Download case report" (closed cases) | link → server redirect | queues a case PDF export, toast, back | :~95/:~130 | GET route → redirect back |
| I3 | "View report" | link (new tab) | inline session PDF | table + cards | GET route |
| I4 | "Download PDF" | link → server redirect | queues a session PDF export, toast | table + cards | GET route |
| I5 | "Exercises" (row or card) | form modal | loads session exercises, then opens modal; ignored while loading | :244, :332 | Alpine `openExercisesModal(id)` → `$wire.openSessionExercises(id)` |
| I6 | modal Close / × / Esc / overlay | close | | :562 | Alpine `closeExercisesModal()` → `$wire.closeSessionExercises()` |
| I7 | "Watch video" | link | exercise video URL (new tab) | modal | — |
| I8 | attachment button | signed URL | opens a temporary signed URL in a new tab (images inline, files as download) | :524 | Alpine `openSignedDocument(id, download)` → `$wire.exerciseDocumentUrl(id, download)` |
| I9 | pain chart | chart (hover tooltips) | tooltip title = point label, extra line "Progression: {x}" | script | Chart.js |

Body scroll locked while the modal is open (`x-effect`); focus trapped (`x-trap.inert.noscroll`).

## 5. Data loaded

| Block | Source | When |
|---|---|---|
| case + sessions + exercises | `PatientPortalService::findInjuryForPortalCaseDetail(id)` → repository: injury with `workout_sessions_count`, `user`, `therapist`, newest **100** sessions (`PortalCaseDetailLimits::MAX_SESSIONS`, `SESSION_LIST_COLUMNS`) ordered date desc + id desc, each with `case_ordinal`, `sessionExercises.exercise` | mount |
| relationship | `findPatientForPortalDetail(patientId)` | mount |
| paid flags | `TransactionService::sessionPaymentPaidFlagsByDates(therapistId, patientId, [Y-m-d…])` → `{date: bool}` (session fee transactions matched by patient + date) | mount |
| pain chart | `PainProgressionService::buildChartPayload(sessions)` → `{hasChart, points[{label 'M j', ordinal, before, after, progression}], totalSessions, sessionsWithPainData}`; chart needs ≥2 sessions with pain data | mount |
| exercises modal | `findSessionForPortalExercisesModal(sessionId, injuryId)` with `sessionExercises.exercise.documents` (ordered created_at, id) | on open |

## 6. Actions and backend functions

| # | UI action | Method / route | Service | Authorization | Result |
|---|---|---|---|---|---|
| A1 | open exercises | `openSessionExercises(int $sessionId)` | session must be in the loaded case list, then `findSessionForPortalExercisesModal` | patient; 404 otherwise | sets `viewingExercisesSessionId`; Alpine opens modal after the call resolves |
| A2 | close | `closeSessionExercises()` | — | — | clears id |
| A3 | open attachment | `exerciseDocumentUrl(int $documentId, bool $download)` | `ExerciseDocumentService::temporaryUrlForPatient(documentId, me, patientId, injuryId, download)`: owner check + document must be assigned to this case → `temporaryUrl()` (signed storage URL) | patient + ownership; `InvalidArgumentException` otherwise | returns URL → `window.open(url, '_blank', 'noopener,noreferrer')` |
| A4 | Download case report | GET `/patient-dashboard/exports/case/{encInjuryId}` → `PatientExportController::caseReport` | checks owner + approved + `injury.status === 'closed'` → `RequestPatientExportAction` (`PatientExportType::CaseReportPdf`, payload `{injury_id}`) | 403/404 | redirect back + toast success "Preparing your PDF" / "You will get a notification with a download link when it is ready."; if one is running: warning "Export already in progress" / exception message. Ready file arrives as an `export_ready` notification (auto download, see Notifications) |
| A5 | Download PDF (session) | GET `/patient-dashboard/exports/session/{encSessionId}` → `sessionReport` | same checks (no closed requirement) → `SessionReportPdf`, payload `{session_id}` | | same toasts |
| A6 | View report | GET `/patient-dashboard/view/session/{encSessionId}` | `PatientReportViewService::getSessionReportForViewing(id, me)` → DomPDF output inline (`Content-Disposition: inline`) | inside the service | PDF in new tab |

## 7. Logic flows

**Flow 1 — check progress:** open case → summary + pain chart (lazy) → session history.
**Flow 2 — see a session's exercises:** "Exercises" → server load → modal with notes/feedback/treatment and exercise cards → attachments open via signed URLs.
**Flow 3 — get a PDF:** "Download PDF" (session) or "Download case report" (closed) → toast "Preparing your PDF" → later the bell notification → auto download.

## 8. States

| State | When | What is shown |
|---|---|---|
| No sessions | 0 sessions | empty-state "No sessions yet"; summary "No sessions yet" |
| Capped | > 100 sessions | hint "Newest 100 of {total}" |
| No pain data | 0 sessions with pain values | progress section hidden |
| Pain data but < 2 points | `hasChart` false | stats only, no chart |
| Closed case | status ≠ active | "Download case report" button (in progress stats, or its own row when no pain data) |
| Modal loading | `exercisesModalSubmitting` | second clicks ignored (no spinner) |
| Session without exercises | | compact empty-state "No exercises yet" |

## 9. Realtime and polling

None directly (the export-ready notification is handled by the global realtime script).

## 10. Rules and edge cases

- Max 100 sessions listed; total count still shown.
- Payment status is matched by **date**, not session id (`TransactionService::sessionPaymentPaidFlagsByDates`).
- Case report only for closed cases (enforced server-side too).
- Chart colors come from CSS variables on `.cd-pain-chart-card` (`--cd-chart-before-color` #d4846a, `--cd-chart-after-color` #4cae93, soft fills, grid, ticks, tooltip colors) so the 3 themes restyle the chart. Chart options: line, tension 0.3, y 0–10 step 1, legend bottom-start with circle points, index tooltips. Labels `#{ordinal}`.
- Equipment field is spelled `eequipment` on `session_exercise`.

## 11. React mapping

| Method | Path | Request | Response | Calls |
|---|---|---|---|---|
| GET | `/api/patient/cases/{encInjuryId}` | — | `{ case: {title, status, injuryDate, endDate}, therapist: {name, encryptedPatientId}, totalSessions, capped, sessions: [{id, encId, ordinal, date, durationMinutes, exercises: [names], paid, painDot}], pain: {payload} }` | §5 |
| GET | `/api/patient/cases/{encInjuryId}/sessions/{sessionId}/exercises` | — | `{ date, notes, feedback, treatment, exercises: [{name, sets, reps, durationSeconds, weight, equipment, notes, videoUrl, documents: [{id, name, isImage}]}] }` | A1 |
| POST | `/api/patient/cases/{encInjuryId}/documents/{documentId}/url` | `{download}` | `{url}` | A3 |
| POST | `/api/patient/exports/case/{encInjuryId}` | — | 202 / 409 (in progress) | A4 (replace GET redirect) |
| POST | `/api/patient/exports/session/{encSessionId}` | — | 202 / 409 | A5 |
| GET | `/patient-dashboard/view/session/{encSessionId}` | — | PDF (keep as is) | A6 |

Components: `PageFrame`, `InPageBreadcrumb`, `AdminPageHeader`, `EmptyState`, `FormModal`, `ChartCanvas` (same options as §10), toast. New: `SessionHistoryTable`, `SessionCard`, `ExerciseCard`, `PainChartCard`.
CSS imports: `Patient/Pages/case-detail.css`, `Patient/Pages/dark-overrides.css`.

## 12. Open questions

- Exports are GET links that change state and redirect back; the React version should call a POST endpoint and show the same toasts (the route names can stay for the PDF view).
