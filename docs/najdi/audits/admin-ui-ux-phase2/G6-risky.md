# G6 Risky pages

No destructive, payment or seed action was run. Tests use mocks only.

## Files changed
- pages/admin/ExerciseLibraryImport.tsx: Import card, Danger zone card, typed confirms, 768 grid fix.
- pages/admin/SystemErrors.tsx: type badge, message-only list, formatted date, More actions menu, typed clear-all, ListRow status on phones, `primary` message column, `sticky: 'end'` actions.
- pages/admin/WhishPay.tsx: two-column config with copy buttons, secondary Pay $1 with live-charge confirm, status badge.
- pages/admin/Seeds.tsx: secondary buttons, description only in the confirm.
- pages/admin/SystemSettings.tsx: PageHeader, one card per section with its own Save, toggle rows, Maintenance card, phone-width select, phone label.
- pages/admin/BroadcastModal.tsx: confirm shows recipient impact.
- pages/shared/NotificationsPage.tsx: admin-only variant (panel === 'admin'), strings via useCopy; Patient/Physio code paths and `portal.*` keys unchanged.
- pages/shared/NotificationsPageAdminRow.tsx (new): admin row, checkbox beside the open button.
- Tests: the six page tests plus NotificationsPage.test.tsx.
- lang/en/admin.php, lang/ar/admin.php: keys in seeds, whish_pay, system_errors, exercise_library_import, system_settings, broadcast_modal, and a new `notifications_page` group (ar mirrors English). php -l clean; i18n:export run.

## Parity tables (before -> after)
**Library import**: Import all / Import range / Attach missing images -> same, now in "Import" card with progress; Delete by name, filters (Status, Body area, Target muscle), Wipe all, Wipe matching filters -> same, in "Danger zone", danger-outline. Wipe confirms: count in `impact`, type WIPE. Delete by name: form button now "Review deletion", then a confirm naming the exercise, type DELETE. Select grid is 1/2/3 columns (was 3 at 768).
**System errors**: When, User, URL, Preview, actions -> When, Type (new badge), User, URL, Message, actions. Same data; Clear all is under More actions. Delete (row, details) unchanged, details gets Type and danger-outline Delete.
**Whish Pay**: all config values kept (Enabled, Credentials ready, Currency, API base, Website URL, Public callback base, Example success callback); intent list, detail, event log, provider response, Check status kept. Status is now a badge.
**Seeds**: label and run button per row; description, confirm title and body now only in the confirm.
**Notifications**: every control, tab, period, selection, mark read, delete, mark all, detail dialog, broadcast kept.
**Settings**: all 7 sections and every toggle/field kept. Maintenance mode moved to its own card (same Switch, same payload).

## Relabels (old -> new)
- Library import: subtitle "Queue Excel library imports, attach missing covers, or wipe library rows. Progress updates while this page is open." -> "Import the exercise library from the Excel file, attach missing images, or remove exercises."; "Import actions" section -> "Import"; "Delete library" section stays as a Danger-zone block; card text for import and wipe rewritten without file paths; delete-by-name submit "Delete exercise" -> "Review deletion"; wipe confirm now "Delete exercise" final button for single delete.
- System errors: "Preview" -> "Message"; "Clear all" -> "Clear all errors" (menu item and confirm button); subtitle "Operational exceptions and failure events persisted in the application database." -> "Errors and failures the system has recorded."; "Message & stack trace" -> "Message and stack trace"; other three dev sentences shortened (see lang).
- Whish: websiteUrl -> Website URL; externalId -> External ID; "API base" -> "API base URL"; yes/no -> Yes/No; subtitle -> "Run a live $1 test payment and follow up on failed payments."; dev note and empty-state sentence reworded.
- Seeds: subtitle "...Each action is idempotent and requires confirmation." -> "...Each one is safe to run more than once and asks you to confirm first."
- Settings: switch labels "On"/"Off" -> the setting name (state is the switch itself) plus a one-line consequence; page now has a visible "Settings" title with subtitle "Platform settings, reminders and your account security."; save-confirm hint reworded.
- Notifications (admin only): same English words, now from `admin.notifications_page.*`.

## Removed duplicates / dead code
No data removed. Unused keys removed: system_errors.clear_all, system_errors.preview, system_settings.on, system_settings.off, exercise_library_import.queue_excel_library_imports_attach_missing_covers_or.

## Test changes (deliberate)
- SystemErrors.test: "Clear all" button -> More actions menu item "Clear all errors"; confirm needs typing CLEAR; row names use "Jan 5, 2026, 10:00 AM"; added tests for typed word and type badge/JSON-in-details.
- Seeds.test: description no longer on the page, asserted in the confirm.
- WhishPay.test: "Credentials readyyes" -> "Credentials readyYes"; Pay $1 now needs the "Start a live $1 charge?" confirm and "Charge $1 now" (mocked).
- ExerciseLibraryImport.test: wipe needs typing WIPE; delete by name goes Review deletion -> confirm -> type DELETE; section test now checks Import card and Danger zone card.
- SystemSettings.test: switch named by setting; maintenance has its own card and Save; cancel test makes a change first (Save is off until changed); section h2 list is ['General Settings', 'Maintenance mode']; added tests for Save-disabled, toggle help, phone label.
- NotificationsPage.test: added one admin test (no nested interactive). Physio tests untouched and pass.

## Needs backend
- System errors: payload has no `type`, so type is read from the leading `[event]` tag in the trace; add `type` to SystemErrorRowResource. Date is a server string; `datetime_full` ISO would be safer.
- Whish: `amount_label`, event `at`, intent `summary` are server strings; send raw amount, currency and ISO time.
- Seeds: no environment in the payload, so no environment banner; seeder `confirm_body` may carry password text (Q1).
- Notifications: row has no "expired" flag; the red tint uses `exportFailed`. Toasts come from lib/api/shared/notifications.ts (portal keys).

## Needs from another group
- Nothing blocking. G0 note: NotificationRow (components) still has a button inside a role=button row; the admin page avoids it with its own row, Physio keeps the shared one. The `expired` status badge was not added to notification rows (no expired flag).

## Skipped
- Sentence-case of "General Settings", "System Errors", "Data export" titles: tests pin them; left.
- Seeds "Developer" sidebar grouping: G0.

## Results
- npx tsc --noEmit: only the 4 known errors.
- oxlint: warnings only, same kinds as before (role/tag).
- Vitest: ExerciseLibraryImport, SystemErrors (14), WhishPay, Seeds, SystemSettings, BroadcastModal, NotificationsPage (16, Physio included): 7 files pass.
