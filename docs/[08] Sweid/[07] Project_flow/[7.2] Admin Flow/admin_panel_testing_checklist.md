# Admin panel — testing checklist (task-based)

**How to check off:** in Cursor, click the checkbox in the editor (or change `[ ]` → `[x]`).

Work **one task at a time**. Path: `/admin-dashboard`.

---

## Setup once

- [ ] Log in as admin
- [ ] Confirm you land on `/admin-dashboard`
- [ ] Non-admin user cannot open admin URLs (403)

---

## T1 — Dashboard

- [ ] **T1 done**
- [ ] Therapist / patient / storage stats load
- [ ] Needs-attention / recent activity shows or empty state
- [ ] Quick links open Therapists / Billing / Settings (and Logs if configured)

---

## T2 — Therapists list

- [ ] **T2 done**
- [ ] List loads therapists
- [ ] Search (name/email) + Apply → narrows
- [ ] Status Active / Suspended + Apply → narrows
- [ ] Filter by subscription plan + Apply → narrows
- [ ] Ending today / week / month + Apply → narrows
- [ ] Clear filters → full list
- [ ] Next / Prev pagination keeps filters
- [ ] Create therapist → appears in list
- [ ] Edit therapist → changes show
- [ ] Activate / deactivate toggle works
- [ ] Open row → therapist details
- [ ] Delete zero-footprint mistake account → hard-deleted (user + profile gone; email/phone reusable)
- [ ] Delete blocked when any patients row exists (incl. soft-deleted) → danger toast with reason
- [ ] Delete blocked when injuries / appointments / transactions exist (even without patients) → danger toast with reason

---

## T3 — Therapist details

- [ ] **T3 done**
- [ ] Profile / status visible
- [ ] Edit profile → save
- [ ] Toggle active from detail
- [ ] Resend activation (if eligible)
- [ ] Assign plan subscription → shows in history
- [ ] Add manual validity days (1–1000) → extends
- [ ] Add patient quota increase → saves
- [ ] Adjust storage quota (MB) → saves
- [ ] Invalid quota / days → error stays in modal
- [ ] Subscription history: search / status + Clear
- [ ] Bad / missing `therapist_id` → 404

---

## T4 — Patients list

- [ ] **T4 done**
- [ ] Stats cards load
- [ ] List loads patients
- [ ] Patient search + Apply → narrows
- [ ] Therapist search + Apply → narrows
- [ ] Status Active / Disabled + Apply → narrows
- [ ] Clear filters → full list
- [ ] Next / Prev pagination keeps filters
- [ ] Export CSV respects current filters
- [ ] Add: search existing (≥2 fields or phone ≥4) → link to therapist
- [ ] Add: not found → create new (+ guardian if needed) → appears
- [ ] Add: phone duplicate → blocked
- [ ] Enable / disable account from list
- [ ] Unlink with no clinical data → removed
- [ ] Unlink with clinical data → blocked
- [ ] Open row → patient detail

---

## T5 — Patient detail

- [ ] **T5 done**
- [ ] Demographics / contact / therapists visible
- [ ] Edit identity → save
- [ ] Optional password reset from identity edit → toast if set
- [ ] Enable / disable account
- [ ] Portal activation send / resend (if eligible; rate-limited)
- [ ] Remove guardian relationship → confirm → unlinked
- [ ] Bad / missing `patient` → 404

---

## T6 — Analytics

- [ ] **T6 done**
- [ ] Summary cards load (new therapists/patients, expiring, storage limits)
- [ ] Period pills (weekly / monthly / yearly) update charts
- [ ] Both custom dates + Apply → charts update
- [ ] One date only → Apply disabled / rejected
- [ ] Clear date range → back to period
- [ ] Therapists-nearing-limits table shows or empty
- [ ] Export CSV / download works

---

## T7 — Exercises

- [ ] **T7 done**
- [ ] Library loads (cards / list)
- [ ] Filter search / body / difficulty
- [ ] Filter status Active / Inactive
- [ ] Filter library Default / Custom
- [ ] Clear filters → full library
- [ ] Create exercise → appears
- [ ] Edit exercise → changes show
- [ ] Open details

---

## T8 — Exercise details

- [ ] **T8 done**
- [ ] Metadata visible
- [ ] Edit → save
- [ ] Session usage table loads
- [ ] Session usage: search / therapist filter + Reset
- [ ] Delete unused exercise → ok
- [ ] Delete in-use exercise → blocked
- [ ] Missing exercise → 404

---

## T9 — Templates

- [ ] **T9 done**
- [ ] Templates list opens
- [ ] Create template (admin or therapist owner) → appears
- [ ] Edit template → save
- [ ] Assign therapist when owner is therapist

---

## T10 — Billing

- [ ] **T10 done**
- [ ] Payment stats cards load
- [ ] Payments table loads
- [ ] Search therapist + status / plan / order filters
- [ ] Clear filters → full payments list
- [ ] Open therapist from payment row

---

## T11 — Subscription plans

- [ ] **T11 done**
- [ ] Plans list loads
- [ ] Filter status Active / Inactive
- [ ] Filter billing period (1 / 3 / 6 / 12)
- [ ] Create plan → appears
- [ ] Edit plan → save
- [ ] Open plan details
- [ ] View mode preview (active plans only)

---

## T12 — Plan details

- [ ] **T12 done**
- [ ] Plan fields visible
- [ ] Edit plan → save
- [ ] Create discount → appears
- [ ] Toggle discount active / inactive
- [ ] Filter discounts by type / status
- [ ] Invalid discount (% > 100 / fixed > price / past expiry) → blocked
- [ ] Only one active discount at a time enforced
- [ ] Delete plan with no subscriptions → ok
- [ ] Delete plan with subscriptions → blocked
- [ ] Bad `plan_id` → 404

---

## T13 — Storage

- [ ] **T13 done**
- [ ] System storage stats load
- [ ] Per-therapist usage list loads
- [ ] Search therapist → narrows
- [ ] Clear search → full list
- [ ] Adjust quota (MB) → saves
- [ ] Invalid quota → modal error
- [ ] Link opens therapist details

---

## T14 — Settings

- [ ] **T14 done**
- [ ] Save general settings (e.g. maintenance mode)
- [ ] Save notification prefs (payment / expiry reminders)
- [ ] Change password → success
- [ ] Password spam → rate limited
- [ ] Confirm dialogs before save where expected

---

## T15 — Notifications

- [ ] **T15 done**
- [ ] List loads
- [ ] Tabs: All / Unread / System / Activity
- [ ] Date chips + custom range
- [ ] Open detail → marks read
- [ ] Mark all as read
- [ ] Bulk select → mark read / delete
- [ ] Load more
- [ ] Cannot act on another user’s notification

---

## T16 — Logs

- [ ] **T16 done**
- [ ] If LogBull configured: Logs nav visible → opens external UI
- [ ] If not configured: Logs nav hidden / inaccessible

---

## T17 — Security smoke (do last)

- [ ] **T17 done**
- [ ] Logout → admin URLs redirect to login
- [ ] Physio account → admin panel forbidden
- [ ] Patient account → admin panel forbidden
- [ ] Tampered encrypted therapist / patient URL → 404 / denied

---

## Quick pass order

- [ ] T1 Dashboard
- [ ] T2 Therapists → T3 Therapist details
- [ ] T4 Patients → T5 Patient detail
- [ ] T11 Plans → T12 Plan details → T10 Billing
- [ ] T6 Analytics
- [ ] T7 Exercises → T8 Exercise details → T9 Templates
- [ ] T13 Storage → T14 Settings
- [ ] T15 Notifications → T16 Logs
- [ ] T17 Security

---

## Fail log (optional)

| Task | What failed | Expected | Actual |
|------|-------------|----------|--------|
| | | | |
