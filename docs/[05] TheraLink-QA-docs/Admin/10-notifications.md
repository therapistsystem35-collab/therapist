# Admin Panel — Page 10: Notifications

`/admin-dashboard/notifications` — shared `BaseNotificationsPage` (same component powers Physio and Patient inboxes) — storage, subscription expiry, account status alerts via `NotificationService`.

## 🔒 Security

- Confirm the shared `BaseNotificationsPage` component correctly scopes notifications per-panel — an Admin viewing this page must never see a notification generated for a specific therapist's or patient's personal inbox, since all three panels share the same underlying component.
- Confirm no notification body ever contains raw PHI (e.g. a storage-threshold alert should say "Therapist X is at 95% storage," not embed patient names or document contents in the message text).
- Confirm marking a notification "read" is scoped to the admin's own view state and can't be manipulated to mark/clear another admin's (if multi-admin ever becomes real) notification state.

## 🎨 UI

- Empty inbox state — confirm a clean empty state, not a broken/blank page, for a fresh system with no alerts triggered yet.
- Notification list at real volume — confirm pagination/lazy-load once alerts accumulate across many therapists over time, rather than one ever-growing unpaginated list.
- Confirm distinct visual treatment (icon/color) between notification types (storage threshold vs subscription expiry vs account status change vs referral gift) so an admin scanning quickly can prioritize correctly.
- Confirm timestamps on notifications use the system-wide date format and respect the configured `time_zone` setting, not a raw UTC timestamp.

## ⚡ Performance

- Confirm this shared component's query is properly scoped/indexed per recipient — since it's shared across three panels, a poorly-scoped query here risks becoming a system-wide bottleneck rather than an isolated per-panel one.
- Notification volume with many therapists nearing thresholds simultaneously (e.g. a scheduled batch job crossing several thresholds at once) — confirm the inbox insert/read path handles a burst without lag or dropped rows.

## 🔀 Logic Flow

- Notification volume with many therapists crossing thresholds at once (same scheduled run) — confirm the Admin inbox reflects every relevant alert without duplication or dropped entries.
- Storage threshold notification re-fires on repeat crossings (80% → below → 80% again) — confirm a new notification fires each time rather than being suppressed permanently after the first-ever occurrence.
- Subscription expiry check running against a therapist who gets deleted the same day the reminder would fire — confirm no orphaned notification references a deleted therapist, and no job error occurs trying to notify about a therapist that no longer exists.
- Confirm `expiry_reminders`/threshold settings toggled off in System Settings actually suppress notification creation at the source (not just hiding already-created ones from view) — verify this by toggling the setting off, triggering a threshold event, and confirming no new row is created at all.
- Confirm account-status-change notifications (suspend/reactivate, per Therapist Management) correctly land here promptly after the action, since this is the natural continuation of the Page 2 suspend/reactivate scenarios — a delay or drop here would mean an admin loses visibility into their own actions.
