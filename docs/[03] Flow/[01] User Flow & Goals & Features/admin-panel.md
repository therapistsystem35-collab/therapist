# Admin Panel — Goals & Features

Scope list checked against the current Admin Filament panel (`/admin-dashboard`).
Corrections vs first draft: assign patient lives under Patients; discounts are create / view / activate–deactivate only (no edit or delete UI); notifications are inbox management (not full create-CRUD); Templates, Dashboard, and Logs were missing from the first draft.

---

## 0. Dashboard

- view key metrics
- quick links to main modules

---

## 1. Manage therapists

- create therapist
- edit therapist
- delete therapist (hard-delete; mistake-account only — guarded, see flow chart)
- search / filter therapists
- activate / deactivate therapist
- view therapist details
- resend activation link

**Delete guard (Jul 2026):** blocks when the therapist has any `patients` row (including
soft-deleted), any `injuries`, any `appointment_schedules`, or any `transactions` under their
`users.id`. Only a zero-footprint account (profile + subscription/quota/tokens only) may be
hard-deleted; admin sees a specific blocking reason otherwise.

### 1.1 Therapist limits (on therapist details)

- assign / change subscription plan
- add validity days
- send referral gift (1 free month; admin-confirmed)
- add max patients (quota)
- view storage usage
- adjust storage quota (gated / later phase in UI)

---

## 2. Manage patients

- create patient
- edit patient
- delete / unlink patient from therapist
- assign patient to therapist
- view patient details
- activate / deactivate patient
- search / filter patients
- export patients
- portal activation / resend (WhatsApp) where applicable

---

## 3. Manage subscription plans

- create plan
- edit plan
- delete plan
- list / search plans
- view plan details
- view comparison table (view mode)
- view subscriptions on a plan

### 3.1 Discounts (on plan details)

- create discount
- view discount
- activate / deactivate discount

---

## 4. Manage exercises

- create exercise
- edit exercise
- delete exercise
- list / filter / search exercises
- view exercise details

---

## 5. Manage templates

- create template
- edit template
- list templates

---

## 6. Monitor billing

- view billing stats
- view all payment records
- filter payments (status, plan, order, search)
- open related therapist from a payment row

---

## 7. Monitor storage usage

- view system storage stats
- view usage progress per therapist
- search therapists by usage
- open therapist details from storage list

---

## 8. Manage notifications

- list notifications (tabs / filters)
- view notification details
- mark as read
- mark all / bulk mark as read
- bulk delete
- view system vs activity notifications

---

## 9. Configure system

- maintenance mode
- change own account password
- notification preference switches (reminders)
- open Logs (external LogBull)

---

## Notes (scope hygiene)

| Topic | Status in project |
|-------|-------------------|
| Assign patient on Therapists page | Not here — done in Patients create / assign |
| Discount edit / delete | Not implemented |
| Notification create (admin compose) | Not implemented — inbox only |
| System Errors / Audit UI page | Backend stores errors; no Admin Errors page yet |
| Storage adjust quota | Code exists; UI often disabled / later phase |
