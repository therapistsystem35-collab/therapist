# Physio panel — goals → modules → features → flows

Therapist workspace (`/physio-dashboard`). Own patients / cases / sessions only.

---

## 1. Goals

- Run daily schedule (appointments)
- Manage caseload (patients)
- Track treatment (cases → sessions → exercises)
- Keep clinical records (history, files, assessments)
- Reuse content (exercise library, form templates)
- See practice performance (analytics)
- Track money (income, billing, subscription)
- Stay informed / configure account (notifications, settings)

---

## 2. Modules

Derived from goals:

1. Dashboard
2. Appointments
3. Patients
4. Cases & sessions
5. Clinical records
6. Assessments & templates
7. Exercises
8. Analytics
9. Income statement
10. Billing & subscription
11. Notifications
12. Settings

---

## 3. Features (per module)

### Dashboard
- Today schedule preview
- Patient / appointment stats
- Recent patients
- Jump to Patients / Appointments

### Appointments
- Day / week / month calendar (**FullCalendar**)
- Create / edit / cancel / delete
- Complete / missed / reschedule (form, drag-drop, or resize)
- Walk-in (guest name, no profile) on calendar page
- Filter by patient / status (Pattern D — Livewire + calendar refresh)
- Export day / week / month PDF
- 24h WhatsApp reminder (linked patients/guardians only)

### Patients
- Search + active / inactive filter
- Add existing user or create new
- Optional guardian on create
- Open patient profile
- Unlink from list

### Cases & sessions
- List / create / edit cases
- Case detail (info, exam, sessions, docs)
- Close / reopen / delete case
- Session create / edit
- Assign / remove session exercises
- Case / session export

### Clinical records
- Medical history CRUD
- Surgical history CRUD
- Prior rehab CRUD
- Patient / case file upload / edit / delete

### Assessments & templates
- Browse templates
- Create / edit / preview template
- Fill form entry for patient / case / session
- View past entries

### Exercises
- Filter library (default + own)
- Create / edit / delete own
- View details + session usage
- Active / inactive

### Analytics
- Period / custom date range
- KPI cards + charts
- Inactive patients list
- Export PDF / XLSX

### Income statement
- Period filter
- Income / expense / net
- Transaction CRUD
- Custom categories
- Currency toggle (USD / LBP)
- Export

### Billing & subscription
- Plan usage (patients / storage)
- Payment history
- Subscription history
- Subscribe / cancel plan
- Login popups (panel mount): referral gift celebration (once, after admin grant) → then expiry/grace warning if both pending

### Notifications
- Tab + date filters
- Read / unread / bulk / delete
- Load more
- System alerts include referral gift granted (`referral_gift_granted`)

### Settings
- Profile / password
- Display currency
- Storage quota view

---

## 4. User flows (arrows + conditions)

### Dashboard
`Login → Physio dashboard → see today stats → open Appointments | Patients`

### Appointments
`Open calendar (default: today, day view) → book via slide-over OR drag slot → select / type patient → save → scheduled`

`Patient profile → Schedule / Book now → inline modal (patient locked) → save → scheduled`

`Scheduled → complete | missed | cancel | delete`

`Scheduled → drag or resize on calendar → reschedule (date/time/duration)`

`Completed | cancelled | missed → edit details (record correction) OR mark scheduled (future only)`

`Filter patient / status → FullCalendar refetch`

**Edges**
- Not my patient → blocked (403)
- Walk-in → no profile link, no WhatsApp reminder
- Calendar drag/resize → scheduled rows only
- Mark scheduled → blocked when appointment end is in the past
- Invalid status jump → error toast

### Patients — find / add
`Patients list → search / status → Apply → open profile`

`Add → search system user → found → link to me`

`Add → not found → create new (+ guardian if needed) → profile`

**Edges**
- Plan patient limit → cannot add
- Already mine → show already linked
- Unlink with clinical data → blocked
- Encrypted id / not mine → 403

### Patient profile
`Profile → edit demographics / notes / meds → save`

`Profile → schedule appointment (inline modal) | create case | resend activation | export PDF | unlink`

**Edges**
- Portal fields locked once set
- Phone change may need guardian → patient confirm

### Cases
`Profile → Cases → create case → case detail`

`Case detail → edit info / exam / docs / sessions`

`Case detail → close case → read-only`

`Closed → reopen → editable again`

**Edges**
- Closed → no new session / upload / exam edit / case edit
- Case not for this patient / therapist → 403
- Delete case → confirm; may be blocked if rules say so

### Sessions
`Open case → add session → set date / notes / pain → save`

`Session → add exercises from library → edit sets/reps → save`

**Edges**
- Case closed → cannot add / edit session or exercises
- Session not on this case → 403

### Clinical records
`Profile → Medical | Surgical | Rehab | Files → add / edit / delete`

**Edges**
- Not my patient → 403
- Storage full → upload blocked
- Upload rate limit → wait

### Assessments
`Patient / case / session → Assessments → pick template → fill → save entry`

**Edges**
- No template → cannot fill
- Not my patient → 403

### Templates
`Templates → browse → view / preview / edit`

`Create template → add fields → save → use in assessments`

**Edges**
- Nav catalog may be sample data; custom templates live in domain / patient templates

### Exercises
`Exercises → filter → open details | create own`

`Own exercise → edit | delete`

**Edges**
- Default stock → cannot delete
- In use in sessions → cannot delete
- Not mine → cannot edit others’ custom

### Analytics
`Analytics → period pill | set both dates → Apply → charts update → export`

**Edges**
- One date only → Apply rejected / cleared
- Period pill → clears custom dates

### Income statement
`Income → period / dates Apply → see totals → add transaction → pick category → save`

`Categories → add / rename / delete custom`

**Edges**
- Incomplete date range → rejected
- Category with transactions → cannot delete
- Not my transaction → 403

### Billing & subscription
`Billing → see usage + payments + history`

`Subscription → pick plan → subscribe`

`Subscription → cancel (if allowed)`

`Any physio page load → pending referral gift? → celebratory popup once → dismiss → pending expiry/grace? → warning popup`

**Edges**
- No cancellable sub → cancel blocked
- Over patient / storage quota → warn / block related actions

### Notifications
`Notifications → tab / date → open → mark read → bulk delete | load more`

**Edges**
- Other user’s notification → blocked

### Settings
`Settings → edit profile / password / currency → save`

`Settings → view storage quota`

**Edges**
- Password rate limit → wait
- Storage warning / full → shown here

---

## 5. Cross-cutting rules

- Must be physio therapist
- Only own patients (`therapist_id`)
- IDs in URLs encrypted
- Closed case → clinical mutations blocked
- Plan limits: patients + storage
- Auth / ownership fail → 403
