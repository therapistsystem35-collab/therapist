# Admin Panel — Page 1: Dashboard

`/admin-dashboard/` — therapist/patient/storage stats (cached), revenue/subscriptions/activity feed placeholders.

## 🔒 Security

- Placeholder widgets leaking implied data — revenue/subscription/insights sections are static placeholders; confirm no leftover demo/seed numbers look real enough for an admin to act on them.
- Stat cards computed via cache — confirm no other role can reach this route (direct URL hit as Physio/Patient session must 403/redirect before any admin numbers partially render).
- Cache key collision across environments — if `admin:patients:stats`/`admin:therapists:stats` aren't environment-namespaced, confirm staging can't read production's cached numbers or vice versa.
- Retired observability quick-link exposure — visible whenever `RETIRED_OBSERVABILITY_ENV` is set (local and Fly). Link targets `RETIRED_OBSERVABILITY_ENV` or `` (Fly: run `fly proxy` first). Confirm the retired observability UI is not publicly reachable — only the private tunnel/proxy path.
- Confirm dashboard stat totals can't be used to infer another therapist's private business volume by a lower-privileged actor who briefly gains admin-adjacent access (e.g. a shared admin account, weak session handling).
- Verify no admin action can be triggered directly from this page's quick-links without a fresh CSRF token / re-auth check (e.g. a "suspend therapist" shortcut widget, if one exists).

## 🎨 UI

- Placeholder sections visually indistinguishable from live data — a new admin could file a false "revenue tracking is broken" bug because nothing labels it as not-yet-implemented.
- Storage/therapist/patient stat cards during a cache-backend blip (Fly's `database` cache driver) — broken zero, infinite spinner, or graceful "temporarily unavailable"?
- Empty-system first-run state (0 therapists, 0 patients) looks identical to a silently broken query — confirm there's any way to tell them apart.
- Responsive behavior at 375px with real multi-digit numbers — cards tested with single-digit demo data may overflow once counts hit 4–5 digits.
- Check that quick-access buttons (if any exist) have consistent hover/active/disabled states across Admin's brand color (#3E6AB3) vs Physio's (#207FBF) — easy to accidentally copy-paste the wrong panel's CSS token.
- Verify no console errors/warnings fire on a completely empty (new install) dashboard load.

## ⚡ Performance

- Three separate cached stat calls per load — confirm parallel/batched fetch, not sequential round-trips, especially now that Fly uses `database` cache driver instead of local Redis.
- 60-second TTL under concurrent admin usage — confirm no cache-stampede (multiple simultaneous expensive recomputations) right as a key expires.
- Storage stats computation cost as therapist count grows — confirm SQL-level aggregation (SUM/COUNT), not loading every therapist's documents into PHP memory.
- Database-driver cache TTL parity — confirm the `database` cache driver on Fly actually expires entries correctly and doesn't silently serve permanently-stale data in production only (invisible in local Redis-backed dev).
- Confirm dashboard load doesn't trigger any N+1 query hidden inside the dashboard API payload (e.g. a "recent signups" list rendering avatar/therapist name per row via lazy relationship access).

## 🔀 Logic Flow

- `admin:patients:stats` staleness after physio-side patient create/unlink — the one **confirmed, documented gap**. Walk it end to end and verify current actual behavior, don't assume it's fixed.
- Order of cache-read vs cache-write on the first request after a fresh deploy (empty cache store) — confirm no race where a second concurrent request reads a half-populated cache state.
- What triggers the "revenue" placeholder to eventually go live — confirm no half-wired code path could start showing a real-but-misleading "$0.00" before Billing is actually finished, which would look authoritative but actually mean "unimplemented."
- Reconciliation interaction — `ReconcileStorageUsage` clears `admin:storage:stats` only when `$fixed > 0`; trace the window between a real storage discrepancy occurring and the next scheduled reconciliation run, and what the admin sees meanwhile.
- Confirm dashboard numbers are internally self-consistent — e.g. "active therapists" count on Dashboard should never exceed "total therapists" shown on the Therapist Management page for the same instant.
- Trace what happens to the dashboard immediately after a therapist is hard-deleted (see Therapist Management page) — confirm `admin:therapists:stats` cache busts via `TherapistService::forgetStatsCache()` on the delete path and the therapist count drops on next dashboard load.
