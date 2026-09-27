# Export download UX audit

## Scope

Read-only recon of Physio-panel PDF/Excel export and download flows. No implementation changes were made.

The user-clicked Physio export surface is centralized around `PhysioExportType`:

| Export type | Trigger UI | Route / action | Queue behavior | Immediate toast |
|---|---|---|---|---|
| Analytics PDF | `resources/views/filament/physio/pages/analysis.blade.php` header `x-physio.export-form`, label `Export PDF` | `filament.physio.exports.analytics.pdf` -> `PhysioExportController::analyticsPdf()` | Queued via `RequestPhysioExportAction` -> `GeneratePhysioExportJob` | `Export queued`; `We will notify you when your file is ready.` |
| Analytics Excel | Same header, label `Export Excel` | `filament.physio.exports.analytics.xlsx` -> `PhysioExportController::analyticsXlsx()` | Queued | Same |
| Mid-treatment patients Excel | `analysis.blade.php` card action, label `Export`; there is also an unused-equivalent Livewire method `Analysis::exportUnbookedPatients()` with same toast copy | `filament.physio.exports.unbooked-patients` -> `PhysioExportController::unbookedPatients()` | Queued | Same |
| Income statement PDF | `resources/views/filament/physio/pages/finance/income-statement.blade.php` header `Export PDF` | `filament.physio.exports.income-statement` -> `PhysioExportController::incomeStatement()` | Queued | Same |
| Patient record PDF | Patient profile includes `resources/views/filament/physio/patients/partials/export-modal.blade.php`, button `Export PDF`; mounted from `resources/views/filament/physio/patients/profile.blade.php` | `filament.physio.exports.patient-record` -> `PhysioExportController::patientRecord()` | Queued | Same, after redirect back. Modal overlay says `Export queued...` while submitting, but does not explain bell/inbox delivery. |
| Case report PDF | Case detail dropdown form in `resources/views/filament/physio/patients/cases/detail.blade.php`, button `Export case` | `filament.physio.exports.case-report` -> `PhysioExportController::caseReport()` | Queued | Same |
| Daily appointments PDF | Appointments toolbar icon-only print/export form in `resources/views/filament/physio/pages/appointments.blade.php` | `filament.physio.exports.appointments.day` -> `PhysioExportController::appointmentsDay()` | Queued | Same |
| Weekly appointments PDF | Same toolbar, week view | `filament.physio.exports.appointments.week` -> `PhysioExportController::appointmentsWeek()` | Queued | Same |
| Monthly appointments PDF | Same toolbar, month view | `filament.physio.exports.appointments.month` -> `PhysioExportController::appointmentsMonth()` | Queued | Same |

All controller-backed actions are POST routes registered in `app/Providers/Filament/PhysioPanelProvider.php`. The shared form component is `resources/views/components/physio/export-form.blade.php`.

## Click Path

`PhysioExportController::queueExport()` authorizes `create` on `PhysioExportRequest`, builds `RequestPhysioExportData`, and calls `RequestPhysioExportAction::execute()`.

`RequestPhysioExportAction`:

- rejects another `pending` or `generating` export for the same therapist with `PhysioExportAlreadyInProgressException`;
- creates a `physio_export_requests` row with `status = pending`;
- dispatches `GeneratePhysioExportJob::dispatch($request->id)->afterCommit()` on the `exports` connection/queue;
- logs `physio.export_requested`.

Immediate copy on success is always:

- title: `Export queued`
- body: `We will notify you when your file is ready.`

Immediate copy on concurrent export is:

- title: `Export already in progress`
- body: `An export is already in progress. Please wait for it to finish before starting another.`

Finding: the success toast says “notify” but does not mention the notification bell, Notifications page, or that the final download appears later as an inbox item.

## Generation Path

`GeneratePhysioExportJob` is asynchronous (`ShouldQueue`) with `connection = exports`, `queue = exports`, `tries = 1`, `timeout = 1800`.

The job calls `GeneratePhysioExportAction::execute()`, which marks the request generating, generates the specific file, uploads bytes to private R2, and marks the request ready.

Generation map:

- `AnalyticsPdf` -> `ExportPhysioAnalyticsPdfAction`
- `AnalyticsXlsx` -> `ExportPhysioAnalyticsExcelAction`
- `UnbookedPatientsXlsx` -> `ExportPhysioUnbookedPatientsExcelAction`
- `PatientRecordPdf` -> `ExportPatientRecordAction`
- `CaseReportPdf` -> `ExportCaseReportAction`
- `IncomeStatementPdf` -> `ExportIncomeStatementAction`
- `AppointmentsDayPdf` -> `ExportAppointmentsDayPdfAction`
- `AppointmentsWeekPdf` -> `ExportAppointmentsWeekPdfAction`
- `AppointmentsMonthPdf` -> `ExportAppointmentsMonthPdfAction`

`SharedExportLifecycle::completeWithContents()` stores the object at `R2PathBuilder::physioExportPath(...)`, under:

`physio-exports/{therapistId}/{type}_{timestamp}_{uuid}.{extension}`

`SharedExportLifecycle::markReady()` sets:

- `status = ready`
- `generated_at = now()`
- `expires_at = now()->addHours(48)`
- `r2_path`
- `file_name`
- `mime_type`

## Ready Notification And Download URL

After generation, `GeneratePhysioExportJob` sends `ExportReady` through `NotificationService`.

`ExportReady` payload:

- `therapist_name`
- `expires_at`, formatted as `M d, Y H:i UTC`
- `export_label`, from `PhysioExportType::label()`

`ExportReady` metadata:

- `action_url` = `route('filament.physio.exports.download', $request)`
- `action_expires_at` = request `expires_at` ISO string

Important: the notification does not store the R2 signed URL. It stores an app URL:

`/physio-dashboard/physio-exports/{exportRequest}/download`

That route is handled by `PhysioExportDownloadController`, which authorizes `download`, calls `GeneratePhysioExportDownloadUrlAction`, then redirects away to a fresh R2 temporary URL.

`ExportDownloadUrlEngine`:

- requires requester match for Physio exports via `ExportTenantStrategy::physio()`;
- rejects pending/generating/failed/expired requests with 409-style messages;
- creates a 5-minute R2 temporary URL with `ResponseContentDisposition: attachment; filename="..."`;
- logs `physio.export_downloaded`.

Ready notification copy from `SystemMessageBuilder` is:

- title: `Export Ready`
- with label: `Your {Export Label} is ready — download before {M d, Y H:i UTC}.`
- fallback without label: `Export ready for {Therapist Name} — download before {M d, Y H:i UTC}.`

Failed notification copy is:

- title: `Export Failed`
- with label: `Your {Export Label} failed: {reason}`

## Notification Inbox And Bell Behavior

Notification rows are stored by `NotificationRepository::create()` with:

- `title`
- `message` / `body`
- `type`, e.g. `export_ready`
- `status = unread`
- `metadata`, including `action_url` and `action_expires_at`

Realtime path:

- `NotificationService::create()` calls `NotificationInboxRealtime::publishCreated()`.
- `NotificationInboxUpdated` broadcasts on private channel `App.Domains.Users.Models.User.{id}` as `notification.inbox.updated`.
- `resources/views/filament/shared/notification-inbox-echo.blade.php` is rendered in Physio panel scripts and loads `resources/js/filament/notification-inbox.js`.
- JS updates the sidebar badge via Livewire event `notification-inbox-unread`.
- If the browser is already on `/notifications`, JS also dispatches `notification-inbox-updated`, and `BaseNotificationsPage::onNotificationInboxUpdated()` refetches list/counts.
- If the user is not on `/notifications`, the UI signal is a client-side toast plus the updated bell count.

Fallback polling:

- `NotificationBadge` renders `wire:poll.visible.120s="refresh"`.
- Comment notes Echo is the intended healthy path and 120s polling is fallback.

Inbox behavior:

- Physio Notifications page is `app/Filament/Physio/Pages/Notifications.php`, backed by `BaseNotificationsPage`.
- Opening a notification item calls `openNotificationDetail()`, which marks unread notifications as read immediately, refreshes counts, and opens the detail modal.
- Notification list rows in `notification-item.blade.php` are generic rows. They differ visually only by unread/selected state. There is no export-specific icon, color, CTA, or row class for `export_ready`.
- The row itself does not navigate to the download. Clicking opens the detail modal and marks it read.
- The detail modal reads `metadata['action_url']` and, if `action_expires_at` is absent or future, shows a `Download` link.
- The `Download` link is inside the modal footer, opens in a new tab (`target="_blank"`), and points to the app download route, not directly to R2.

Finding: clicking an `Export Ready` row does not download the file. It marks the notification read and opens a modal. The actual download requires a second click on the modal `Download` button.

## Existing Polling / Livewire / Broadcast Signals

There is no export-specific polling or export-status UI for Physio exports after clicking the export button.

Existing signals are notification-level:

- Echo broadcast when the notification row is created.
- Sidebar badge Livewire update through `notification-inbox-unread`.
- Notifications page refresh through `notification-inbox-updated` only when currently on `/notifications`.
- 120s visible polling fallback for the sidebar badge.

There is no visible per-export progress, no route returned in the initial toast, and no direct toast action once the export is ready. The bell/inbox notification is the only durable in-app download surface.

Contrast: Admin therapist bulk export has explicit progress UI in `resources/views/filament/admin/TherapistPage/therapist-details.blade.php` with `wire:poll.3s.keep-alive="refreshExportStatus"`. I did not find an equivalent Physio export status surface.

## Inconsistencies / UX Risks

1. Button labels imply immediate file action, but every Physio export is queued.
   Examples: `Export PDF`, `Export Excel`, icon-only appointment print/export buttons. The immediate outcome is not a download.

2. The immediate toast is generic and identical across export types.
   It does not name the export type, mention “notification bell,” “Notifications,” or “Download button in the notification.”

3. Patient record modal has extra local loading copy (`Export queued...`) before the redirect/toast.
   Other `x-physio.export-form` buttons do not show this intermediate overlay.

4. Appointment day/week/month controls use different accessible/title copy:
   Day says `Print today's schedule as PDF`; week/month say `Export this week's/month's schedule as PDF`.
   All three actually queue the same export flow.

5. `Analysis::exportUnbookedPatients()` exists as a Livewire method with the same queue/toast logic, but the Blade currently uses the POST route via `x-physio.export-form`.
   This appears to be a duplicate or leftover trigger path.

6. Multiple `Export Ready` notifications can appear visually identical.
   The title is always `Export Ready`; only the preview message contains the export label. Three ready notifications from separate export requests will all look like generic system rows, with no export-specific visual grouping or direct download action in the row.

7. Only one Physio export can be pending/generating per therapist, regardless of type.
   This prevents simultaneous generation but does not prevent several completed `Export Ready` notifications from accumulating from repeated sequential actions.

8. “Monthly export” can mean two different systems:
   Monthly appointments PDF is a user-clicked queued Physio export and uses bell delivery.
   Monthly neglected cases report is a scheduled email attachment flow (`ExportMonthlyNeglectedCasesReportAction`, `MonthlyNeglectedCasesReportService`) and does not use the Physio export-request download UX.

## Open Questions For Phase 2

1. Should Phase 2 target only Physio `PhysioExportRequest` exports, or also admin/therapist bulk exports that share parts of the lifecycle?

2. Is the `exports` queue normally fast enough for a short-poll or optimistic “preparing your file” UI, or should UX assume exports may take minutes?

3. Is Echo/Reverb reliable in production for all Physio users, or must any improved ready-state UX work without websockets beyond the 120s badge fallback?

4. Should ready-state downloads stay behind the existing app route (`/physio-dashboard/physio-exports/{id}/download`) so the 5-minute R2 URL is generated only on click?

5. Should the initial queued toast include a link to the Notifications page, or should ready notifications/toasts include the direct download action when available?

6. Should clicking an `Export Ready` notification row download directly, or keep the modal and make the download CTA more prominent?

7. Should `Export Ready` notifications remain unread after opening the detail modal until the user clicks Download, or is the current “open equals read” behavior intended?

8. Should duplicate/sequential ready notifications be grouped or labeled more strongly by export type, period, patient/case, or requested time?

9. Is the unused `Analysis::exportUnbookedPatients()` Livewire method intentionally kept for another trigger, or can Phase 2 treat the POST route as the only active UI path?
