# F1 Physio notifications

URL `/physio-dashboard/notifications`. Filament `Notifications` redirects to `/next` when the preview is on. Livewire tests still hit the page class directly.

The inbox is the shared `NotificationsPage` and `GET /api/me/notifications`. Search, tabs, period, selection, the detail modal, mark read, and delete are the same as Patient. Physio does not get the admin broadcast button. Page CSS is `form-modal.css`, `shared/notifications.css`, and the Physio `pcd` bundle.
