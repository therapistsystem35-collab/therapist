# Admin Panel — Page 5: Billing

`/admin-dashboard/billing` — currently a static placeholder; no live payment-management UI (pending Lebanon payment-collection integration: OMT/Whish/manual transfer).

## 🔒 Security

- Confirm no button on this placeholder page silently performs a real, unintended write (e.g. a "mark as paid" control wired to a real `Payment` row update despite the page being described as a placeholder) — a half-wired placeholder is a real risk of accidental state mutation.
- Since `Subscription`/`Payment` models are already used during therapist creation (assigning a plan), confirm this placeholder page can't accidentally expose real payment records from that flow before the Billing feature is actually finished — i.e., that "placeholder" truly means "no data access," not just "no polish."
- Confirm any future payment-management build here plans for PCI-adjacent handling correctly (no raw card data ever touching TheraLink's own database, given Lebanon's payment methods — OMT/Whish/manual transfer — are the intended path, not card processing).

## 🎨 UI

- Placeholder page doesn't imply real payment state — confirm it's clearly labeled (banner, disabled controls, "coming soon") rather than looking like a fully functional billing dashboard with zero data, which could give an admin false confidence about payment tracking during a demo or real usage.
- Confirm every button/link on this page either does nothing with a clear "not yet available" message, or is entirely absent — a dead button that appears clickable but silently fails is worse than no button.
- Check this page for any leftover mockup/lorem-ipsum content that could be mistaken for real historical payment data by a new admin unfamiliar with the current build status.

## ⚡ Performance

- N/A in current state — page is static; confirm it doesn't unnecessarily run any real payment-aggregation queries in the background "for later" that would slow down page load for a page not yet showing anything.

## 🔀 Logic Flow

- "Mark invoice paid/unpaid" per PRD §3.5 — confirm whether this exists at all currently; if not, document it as not-yet-built rather than assuming it's a broken feature to file a bug against.
- Confirm the relationship between this future Billing page and the already-real `Subscription`/`Payment` data created during therapist onboarding is clearly planned — i.e., when Billing does get built, will it read the *existing* `Payment` rows from onboarding, or will it need a data-migration/backfill step to reconcile historical records created before Billing existed?
- Confirm there's no silent partial implementation where *some* payment data flows correctly (e.g. from therapist creation) but *most* billing actions (recording a new payment, generating a report by date range/therapist per PRD §3.5) are entirely unbuilt — document the exact boundary of what's real vs placeholder so it doesn't get assumed complete during a demo.
