# Admin Panel — Page 2: Therapist Management

`/admin-dashboard/therapist/therapists` — create/edit therapist accounts, plans, quota limits, dual-path activation (token vs admin-password), suspend/deactivate.

## 🔒 Security

- Admin sets an initial password on create — confirm it never lands in a log line, LogBull payload, or `audit_logs` entry en route to `Hash::make()`.
- License number as a soft uniqueness check, not a hard one — test creating a duplicate `license_nb` across two therapists; silently allowing this breaks the "verified before creation" trust model.
- Suspended therapist's active sessions aren't killed — suspend a currently-logged-in therapist and confirm their existing session is invalidated immediately, not just blocked on next login.
- Edit-therapist "new password" field sends no WhatsApp notification by design — confirm this action still writes an `audit_logs` entry, otherwise a compromised admin account could silently take over any therapist login untraceably.
- Quota Limits table write path — confirm the underlying action derives `therapist_id` from the currently-open Therapist Details page context, not from a client-supplied value that could be tampered with.
- Admin pages intentionally omit the ownership check (Admin sees any therapist) — confirm this is scoped correctly and not accidentally extended to an edit action that should be more restricted than pure view.
- Reusing a deleted/suspended therapist's email or license number for a new account — confirm no old FK references (old patients, old audit rows) get silently resurrected onto the new unrelated person.
- Confirm the "Optional password on create" flow never exposes the plaintext password anywhere in the browser network tab response body after the account is created (e.g. echoed back in a success toast or hidden form field).
- Verify a suspended therapist's API/session tokens (if any exist for future mobile use) are also invalidated, not just the web session.

## 🎨 UI

- Dual WhatsApp-path confusion in the Edit modal — Create screen's "optional password" drives two very different onboarding messages; Edit screen's "New password" fields look identical but sends nothing. Test whether this asymmetry is obvious in the UI or a silent trap.
- Storage/patient caps shown as one number when actually plan + supplemental `quota_limits` combined — confirm the UI breaks down where a cap number came from, not just "Max patients: 45."
- Status toggle (Active/Suspended/Expired) as a separate action from the main edit form — confirm no ambiguity if a partial save leaves status half-changed relative to other fields.
- Long therapist lists — responsive table at 375px with plan/discipline/license/status/storage columns; confirm it collapses sensibly rather than horizontally scrolling into unreadable soup.
- Confirmation wording on suspend/deactivate — confirm dialog text states concrete consequences (login blocked? patients still see the card? data still admin-visible?) rather than a generic "Are you sure?"
- Creation form validation error states — submit with a duplicate email, invalid phone format, and a DOB in the future; confirm each produces a field-specific error, not a generic failure banner.
- Verify the Edit therapist modal pre-fills all existing values correctly (a common regression source when models gain new fields over time — e.g. `lbp_rate`, `currency` added later).

## ⚡ Performance

- Cursor-paginated therapist list — confirm no N+1 per row (e.g. loading each therapist's patient count or storage usage via a separate query per row at render time).
- Creating a therapist triggers a synchronous WhatsApp send — confirm `TherapistAccountCreated` dispatch doesn't block the create-form submit waiting on Twilio, and that a slow/timing-out call doesn't tempt the admin into a duplicate double-submit.
- `admin:therapists:stats` cache bust on every create/update/delete — confirm invalidation is scoped to fields that actually affect the stats shown, not every unrelated field edit (a 30-therapist bulk cleanup session shouldn't cause 30 cache stampedes).
- Search/filter on the therapist list under a large network — confirm debounced input, not a query fired per keystroke.
- Quota Limits table rendering — confirm it's paginated/lazy if a single therapist accumulates many supplemental quota rows over time (admin-granted extensions, ad-hoc adjustments).

## 🔀 Logic Flow

- Password-blank vs password-set branching, revisited later — therapist self-activates via token, then admin later sets a password via Edit. Confirm this doesn't create dual valid credentials, or silently invalidate the therapist's working password with no signal to them.
- Storage/patient caps derive from plan at creation time — trace whether `therapist_profiles.max_storage`/`max_patients` are live-computed from the current plan or a snapshot copied at assignment; this determines whether editing a plan retroactively changes every assigned therapist.
- `duration_months` + `plan_id` at creation vs later admin-granted `add_validity_days` — walk through creation, a bonus-day grant, then the subscription hitting its natural boundary; confirm the bonus is correctly reflected in `subscription_ends_at`, not silently dropped.
- **Send referral gift (Jul 2026):** Admin confirms referral on Therapist Details → **Send gift** grants exactly 30 days (not configurable), creates `add_validity_days` row with notes prefix `Referral gift: `, extends `subscription_ends_at`, fires in-app `referral_gift_granted` to therapist immediately. On therapist's next login: celebratory popup once (`PhysioReferralGiftModal`); if an expiry-warning popup is also pending, gift shows first, then warning — not both at once. Second login: no gift popup. Optional admin note appears in validity-days history (truncated with full text in tooltip).
- Therapist creation transaction partial failure — if WhatsApp dispatch fails after the DB transaction already committed, confirm the admin sees an accurate success/failure state, and that a resend/retry path is reachable from Therapist Details for this exact failure mode.
- Suspend → Reactivate — does `subscription_ends_at` pause during suspension or keep ticking? Confirm this is an explicit, documented decision rather than an accident, since it's a real billing-fairness question.
- **Deleting a therapist — confirmed (Jul 2026):** hard-delete via `User::forceDelete()` once
  `TherapistDeletionGuardRepository` passes. Guard blocks when **any** `patients` row exists
  (including soft-deleted/unlinked), or any `injuries`, `appointment_schedules`, or
  `transactions` under the therapist's `users.id`. Only zero-footprint mistake accounts
  (profile + subscription/quota/tokens, no clinical/finance history) may be deleted. Admin
  sees a specific blocking reason in the danger toast. Email/phone are freed for reuse after
  hard-delete (plain `unique()` on `users`, not partial). FK cascades clean therapist-owned
  rows; R2 blobs are not deleted by cascade — guard ensures no clinical document rows exist
  through this path.
- A therapist shared-person scenario: this therapist treats a real person who is *also* a patient of another therapist (same underlying `users.id`). Confirm editing/suspending/deleting this therapist never touches the other therapist's relationship with that same person.
- Assigning a plan whose billing-period flags don't include the `duration_months` value selected on the creation form — confirm this combination is actually blocked client- and server-side, not just hidden from the dropdown.
- Re-suspending an already-suspended therapist, or reactivating an already-active one — confirm these are safe no-ops, not double-firing notifications or duplicate audit rows.
