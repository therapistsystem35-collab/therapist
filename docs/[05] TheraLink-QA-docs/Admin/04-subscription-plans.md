# Admin Panel — Page 4: Subscription Plans

Plan CRUD, billing-period flags (`has_1_month`…`has_12_month`), `max_patients`/`max_storage_mb` per plan, `discount_subscription_plans` promotional pricing.

## 🔒 Security

- Confirm only Admin can create/edit/delete plans — no plan-mutation route reachable from the Physio panel even via a crafted request, since plans directly gate storage/patient limits (a compromised therapist account escalating its own limits would be a serious issue).
- Discount plan creation/editing — confirm discount percentages/amounts can't be set to a negative or absurd value that would produce a negative `total_price` on a `Subscription`.
- Deleting a plan that active therapists are currently assigned to — confirm this is blocked, or handled gracefully via the `plan_json` snapshot, rather than leaving live subscriptions referencing a `plan_id` that resolves to nothing (a null/dangling `plan_id` state that's already technically possible per schema).
- Confirm plan edit history is auditable — a `SubscriptionPlan` field change (e.g. quietly lowering `max_storage_mb` from 5000 to 500) affecting many therapists at once is a significant systemic action that should be traceable in `audit_logs`, not just a silent UPDATE.

## 🎨 UI

- Billing-period flag checkboxes (`has_1_month` through `has_12_month`) — confirm the UI clearly shows which durations are currently enabled for a plan, and that toggling one off mid-edit doesn't silently break an in-progress "assign this plan" flow open in another admin tab.
- Discount plan association — confirm it's visually clear which base plan a `discount_subscription_plans` row applies to and for what time window, not just a bare percentage floating unattached in a list.
- `max_patients`/`max_storage_mb` input fields — confirm sane input constraints (no negative numbers, no zero unless zero is a genuinely valid "unlimited-blocked" state) and clear units (MB vs GB) displayed right next to the field.
- Plan list responsiveness — confirm the plan comparison table (Basic vs AI Plan per PRD, plus any custom plans) is legible at 375px, not compressed into unreadable columns.
- Confirm an admin editing a plan sees a clear "N therapists currently on this plan" indicator before saving a change that affects them all — this is exactly the kind of systemic-impact context an admin needs before committing a change.

## ⚡ Performance

- Confirm assigning a plan to a therapist doesn't trigger a full recomputation/rewrite of every other therapist's `plan_json` snapshot on the same plan — should be an isolated write per therapist, not a fan-out update.
- Plan list page load — confirm it doesn't eagerly join every subscription/therapist currently on each plan just to show a summary count (should be a cheap aggregate query, not a full join-and-count in PHP).

## 🔀 Logic Flow

- Downgrading a plan below a therapist's current usage — therapist has 40 patients/8GB used; admin reassigns them to a plan with `max_patients=20`/`max_storage=5GB`. Confirm the system blocks *new* patient/upload creation going forward without retroactively breaking or hiding the existing 20 "over quota" patients.
- Editing a plan's `max_patients`/`max_storage_mb` after therapists are already subscribed — confirm whether their effective limit comes from the frozen `plan_json` snapshot (taken at subscription time) or the live plan row; the UI showing "your plan limit" to the therapist must match whichever value is actually enforced, or you get a genuinely confusing support ticket.
- `add_validity_days` bonus stacked with a plan change — grant a therapist +30 bonus days, then reassign their plan entirely; confirm the bonus survives the plan swap, is recalculated sensibly, or is explicitly and visibly dropped (not silently).
- `quota_limits` supplemental rows vs plan-derived caps under a downgrade — therapist has a +10-patient supplemental quota row; admin downgrades their plan. Confirm whether the supplemental quota still applies on top of the new (lower) plan cap.
- Disabling a billing-period flag (e.g. `has_6_month`) while a therapist is actively subscribed at that exact duration — confirm the existing subscription remains valid until its natural end date, and nothing breaks at next renewal attempt.
- Discount plan expiring mid-subscription — confirm whether the therapist is bumped to full price automatically at their next renewal, and whether this is communicated via notification before it happens (a silent price increase is a real trust issue for a small Lebanese clinic market).
- Nullable `plan_id` on `Subscription` (already possible per schema, e.g. after a plan is deleted) — confirm the therapist's effective limit correctly falls back to the `plan_json` snapshot rather than breaking or defaulting to zero/unlimited unexpectedly.
- Two admins editing the same therapist's plan simultaneously (race) — confirm which one wins, and that the denormalized `therapist_profiles.max_storage`/`max_patients` copy stays consistent with whichever `Subscription` row actually persisted, not a mixed half-state from both edits.
- Assigning the "AI Plan" (per PRD, still Phase 3+/planned) to a real therapist today — confirm the UI either doesn't allow this yet, or if it technically does, that nothing downstream assumes AI-plan features exist and breaks when they don't.
