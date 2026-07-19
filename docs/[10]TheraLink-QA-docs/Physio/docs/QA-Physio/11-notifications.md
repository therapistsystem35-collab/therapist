# Physio Panel — Page 11: Notifications

`/physio-dashboard/notifications` — shared `BaseNotificationsPage` (same component as Admin/Patient) — subscription expiry, storage threshold, account status alerts.

## 🔒 Security

- Confirm the shared `BaseNotificationsPage` component strictly scopes notifications to the logged-in therapist — since Admin, Physio, and Patient all share this component, a scoping bug here is a realistic cross-role PHI/business-data leak vector, not a cosmetic issue.
- Confirm no notification body ever embeds patient-identifying PHI (e.g. a generic "storage at 95%" alert should never accidentally include a specific patient's document name in its text).
- Confirm marking a notification read/unread only affects this therapist's own inbox state, not shared or global state that could affect another user's view of what's "new."

## 🎨 UI

- Empty inbox state for a brand-new therapist — confirm a clean, encouraging empty state rather than a blank/broken-looking page.
- Notification type visual distinction — confirm storage-threshold, subscription-expiry, and account-status notifications are each clearly iconified/colored so a therapist scanning quickly can triage by urgency (e.g. subscription expiring in 1 day should visually stand out more than a routine storage warning).
- Timestamps — confirm these respect the system-wide date format and configured timezone, not raw UTC.
- Notification volume over time — confirm pagination/lazy-load once a therapist has accumulated many historical notifications, rather than one ever-growing unpaginated list that gets slower to load every month.

## ⚡ Performance

- Confirm this shared component's underlying query is properly indexed per-recipient, since it's reused across three panels — a poorly scoped query here risks becoming a system-wide bottleneck, not just a Physio-panel-local one.
- Confirm marking a notification read doesn't trigger a full re-fetch of the entire notification list, just an update to the single row's read state.

## 🔀 Logic Flow

- Storage threshold notification re-fires on repeat crossings — cross 80%, delete files to drop below, cross 80% again; confirm a fresh notification each time, not permanently suppressed after the first occurrence.
- Subscription expiry alerts (7-day, 1-day) — confirm these respect `AdminSetting.expiry_reminders` (if disabled by Admin, no new expiry notifications should be created, not just hidden from view).
- Account suspension/reactivation by Admin — confirm the corresponding in-app notification lands promptly in this therapist's inbox, and that a suspended-then-immediately-reactivated therapist (rapid toggle) doesn't end up with confusing duplicate or contradictory notifications.
- Confirm a therapist whose subscription has already fully expired (past the 1-day warning, into actual expiry) gets an appropriately escalated final notification, not just silence after the last warning — walk the full expiry timeline end to end, not just the two documented warning points.
