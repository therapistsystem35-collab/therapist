# A2 — Admin notifications

Same inbox as the shared React page (`pages/shared/NotificationsPage.tsx`). Admin adds the broadcast control in the page header.

- Route: `/admin-dashboard/notifications` → `/next/admin-dashboard/notifications` while `REACT_PREVIEW` is on.
- Inbox stays `GET/POST/DELETE /api/me/notifications`.
- Broadcast: `GET /api/admin/notifications/broadcast` (active plans), `GET .../users` (search), `POST .../preview` (count), `POST .../broadcast` (`BroadcastNotificationAction`).
- Specific-user sends immediately. Every other audience opens the confirm modal first.
- User and plan ids in JSON are `EncryptedId`. The response is a recipient count, not a list of ids.
