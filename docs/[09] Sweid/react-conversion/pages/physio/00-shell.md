# F0 Physio shell

`/next/physio-dashboard` renders `PhysioShell`. Colored, white, and dark come from `useTheme`. The sidebar, page search, breadcrumbs, account menu, and collapse cookie are the shared shell. The header sparkles button opens the daily briefing. Referral gift, the expiry notice, and the briefing stay one at a time, from `GET /api/physio/popups`. The unread badge is the shared notification count.

The dashboard page itself is F17. Until then the shell home is the not-migrated placeholder.
