# Physio panel — testing checklist (task-based)

**How to check off:** in Cursor, click the checkbox in the editor (or change `[ ]` → `[x]`).

Work **one task at a time**.

---

## Setup once

- [x] Log in as physio therapist
- [x] Confirm you land on `/physio-dashboard`
- [x] Non-physio user cannot open physio URLs

---

## T1 — Dashboard

- [x] **T1 done**
- [x] Stats load (patients / today appointments / week)
- [x] Today schedule section shows or empty state
- [x] Recent patients list shows or empty state
- [x] Links open Patients / Appointments

---

## T2 — Appointments

- [x] **T2 done**
- [x] Calendar opens (day / week / month)
- [x] Create appointment with selected patient → appears on calendar
- [x] Create with typed walk-in name (no patient) → saves
- [x] Edit appointment → changes show
- [x] Complete → status completed
- [x] No-show → status no-show
- [x] Cancel → status cancelled
- [x] Reschedule / drag → new time
- [x] Filter by patient → only that patient
- [x] Filter by status → matches
- [x] Clear filters → all back
- [x] Export day / week PDF works
- [x] Cannot pick another therapist’s patient
- [x] Completed / cancelled cannot be “reopened” via normal edit

---

## T3 — Patients list

- [ ] **T3 done**
- [ ] List shows only my patients
- [ ] Search (≥2 chars) + Apply → narrows
- [ ] Status Active / Inactive + Apply → narrows
- [ ] Clear filters → full list
- [ ] Next / Prev pagination keeps filters
- [ ] Open row / profile → patient profile
- [ ] Search existing system user → link to me
- [ ] Already mine → shows already linked
- [ ] Not found → create new → appears in list
- [ ] Create with guardian fields when required
- [ ] At patient plan limit → create/link blocked
- [ ] Unlink patient with no clinical data → removed from list
- [ ] Unlink with clinical data → blocked

---

## T4 — Patient profile

- [ ] **T4 done**
- [ ] View demographics / contact
- [ ] Edit and save profile fields
- [ ] Schedule appointment from profile
- [ ] Create case from profile
- [ ] Resend activation (if eligible)
- [ ] Export PDF (scoped sections)
- [ ] Locked portal fields stay locked once set
- [ ] Tampered / other therapist patient URL → 403

---

## T5 — Cases

- [ ] **T5 done**
- [ ] Cases list for patient
- [ ] Create case → appears
- [ ] Open case detail
- [ ] Edit case info → save
- [ ] Edit physical exam → save
- [ ] Upload case document
- [ ] Close case → read-only banner
- [ ] Closed: cannot add session
- [ ] Closed: cannot edit exam / upload / mutate case
- [ ] Reopen case → editable again
- [ ] Delete case (when allowed) → gone
- [ ] Case of another therapist → 403

---

## T6 — Sessions

- [ ] **T6 done**
- [ ] Open active case → add session
- [ ] Edit session notes / pain / duration → save
- [ ] Add exercise from library to session
- [ ] Edit sets / reps → save
- [ ] Remove exercise from session
- [ ] Closed case → session mutations blocked
- [ ] Session not belonging to case → 403

---

## T7 — Clinical records

- [ ] **T7 done**
- [ ] Medical history: add / edit / delete
- [ ] Surgical history: add / edit / delete
- [ ] Rehabilitation: add / edit / delete
- [ ] Files: upload
- [ ] Files: edit metadata / delete
- [ ] Storage full → upload blocked
- [ ] Not my patient → 403

---

## T8 — Assessments & templates

- [ ] **T8 done**
- [ ] Templates list opens
- [ ] View / preview template
- [ ] Create / edit custom template (if available)
- [ ] Patient assessments → pick template → fill → save
- [ ] Entry appears in list
- [ ] Fill from case / session context when available
- [ ] Not my patient → blocked

---

## T9 — Exercises

- [ ] **T9 done**
- [ ] Library loads (default + mine)
- [ ] Filter search / body / difficulty
- [ ] Create custom exercise
- [ ] Edit my exercise
- [ ] Open details
- [ ] Session usage section loads / filters
- [ ] Delete unused own exercise → ok
- [ ] Delete in-use exercise → blocked
- [ ] Cannot delete default stock
- [ ] Cannot edit another therapist’s custom

---

## T10 — Analytics

- [ ] **T10 done**
- [ ] Period pills (weekly / monthly / yearly) update charts
- [ ] Both custom dates + Apply → charts update
- [ ] One date only + Apply → error / dates cleared
- [ ] Switch period → custom dates cleared
- [ ] Export PDF / XLSX
- [ ] Inactive patients list / export if shown

---

## T11 — Income statement

- [ ] **T11 done**
- [ ] Period pills update totals / list
- [ ] Both dates + Apply → filtered
- [ ] Incomplete dates + Apply → rejected
- [ ] Create income transaction
- [ ] Create expense transaction
- [ ] Edit / delete transaction
- [ ] Add custom category → selectable
- [ ] Rename custom category
- [ ] Delete unused custom category
- [ ] Delete category with transactions → blocked
- [ ] Currency toggle USD / LBP updates display
- [ ] Export works
- [ ] Next page of transactions keeps period

---

## T12 — Billing & subscription

- [ ] **T12 done**
- [ ] Billing page: usage meters load
- [ ] Payment history filters / clear
- [ ] Subscription history filters / clear
- [ ] Subscription page: plans visible
- [ ] Subscribe to plan (test env)
- [ ] Cancel when allowed
- [ ] Cancel when not allowed → blocked
- [ ] Over quota warnings show when over limit

---

## T13 — Notifications

- [ ] **T13 done**
- [ ] List loads
- [ ] Tabs: All / Unread / System / Activity
- [ ] Date chips + custom range
- [ ] Open detail → marks read
- [ ] Mark all as read
- [ ] Bulk select → mark read / delete
- [ ] Load more
- [ ] Cannot act on another user’s notification

---

## T14 — Settings

- [ ] **T14 done**
- [ ] Edit profile → save
- [ ] Change password → success
- [ ] Password spam → rate limited
- [ ] Display currency change → persists
- [ ] Storage quota / file count visible
- [ ] Full / warning state readable when applicable

---

## T15 — Security smoke (do last)

- [ ] **T15 done**
- [ ] Logout → physio URLs redirect to login
- [ ] Admin account → physio panel forbidden
- [ ] Patient account → physio panel forbidden
- [ ] Paste another therapist’s encrypted patient URL → 403
- [ ] Closed case deep link → read-only, mutations fail

---

## Quick pass order

- [ ] T1 Dashboard
- [ ] T3 Patients (+ add)
- [ ] T4 Profile
- [ ] T5 Cases → T6 Sessions
- [ ] T2 Appointments
- [ ] T7 Records → T8 Assessments
- [ ] T9 Exercises
- [ ] T10 Analytics → T11 Income → T12 Billing
- [ ] T13 Notifications → T14 Settings
- [ ] T15 Security

---

## Fail log (optional)

| Task | What failed | Expected | Actual |
|------|-------------|----------|--------|
| | | | |
