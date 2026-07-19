# Admin Panel — Page 8: Storage Overview

`/admin-dashboard/storage` — system-wide storage usage, per-therapist quota adjustment, R2-backed.

## 🔒 Security

- Confirm no signed R2 download URL is ever generated or exposed from this admin overview page itself — Admin should see aggregate usage numbers, not a way to browse into and download any therapist's actual patient documents from a storage-management screen.
- Confirm adjusting a therapist's `max_storage` here is properly audited (who changed it, old value, new value), since storage limits are a billing-adjacent and abuse-prevention control.
- Verify this page can't be used to infer the *contents* of a therapist's storage (e.g. file-type breakdown revealing something sensitive) beyond raw byte totals — should be strictly aggregate.

## 🎨 UI

- Confirm byte totals are displayed in sensible human units (MB/GB) consistently, not a raw byte count that's hard for an admin to reason about at a glance.
- Warning/full badges (80%/95%/100%) — confirm they render with the correct semantic color at each threshold and don't all look identical at a glance across many therapist rows in a list.
- Confirm the per-therapist quota-adjustment control has sane min/max input validation (can't set a negative limit, can't set a limit below what's already in use without at least a warning).
- Large therapist count — confirm this list is paginated/searchable rather than one long unfiltered table once there are many therapists.

## ⚡ Performance

- System-wide storage stats computation — confirm this is a SQL aggregate (SUM per therapist, or a maintained running total), not an iteration in PHP over every document row across every therapist on every page load.
- Confirm the `ReconcileStorageUsage` scheduled command's cost scales reasonably — as document counts grow across the whole system, verify this doesn't become a slow, resource-heavy job that risks colliding with peak usage hours.
- Confirm `admin:storage:stats`/`therapist:{id}:storage_used_bytes` cache invalidation on upload/delete doesn't create a stampede when many therapists upload concurrently (e.g. right after a product announcement encouraging bulk document upload).

## 🔀 Logic Flow

- Confirm reconciliation logic: `ReconcileStorageUsage` clears the relevant caches only when `$fixed > 0` — trace a scenario where actual usage has drifted from cached usage (e.g. a failed upload that partially wrote to R2 but didn't complete the DB record, or vice versa) and verify the next reconciliation run correctly detects and fixes it.
- Adjusting a therapist's storage limit *below* their current actual usage from this page — confirm new uploads are blocked going forward without retroactively breaking access to already-stored documents.
- Confirm this page's system-wide total is the literal sum of all `therapist:{id}:storage_used_bytes` values, and investigate whether any documents could exist that aren't attributed to any therapist's running total (e.g. orphaned R2 objects left behind after a therapist or patient deletion, per the cascade-risk scenarios) — if such orphans exist, this page's "system-wide" total would be an undercount relative to actual R2 billing/usage.
- Confirm alerts fire to Admin (not just the therapist) when a therapist approaches their limit, per PRD §3.6 — verify this is actually wired end-to-end and not just a Physio-side-only notification.
