# Physio panel — manual list testing cycle

Business-logic checklist for list screens under `/physio-dashboard`, plus a few related admin checks that prove live presence and AI brief usage.  
Use this for a full manual pass before release (or after large clinical/finance/AI changes).

**Out of scope here:** UI chrome, loading states, selectors, Livewire/Alpine internals, performance, security craft requests.  
**Deeper page notes:** `docs/[05] TheraLink-QA-docs/Physio/docs/QA-Physio/`.

**Prep**

- [ ] Log in as a physiotherapist with an **active** subscription (or still in grace).
- [ ] Have an **admin** account for Users online + AI Usage checks.
- [ ] Have at least two therapists’ data available if you can (A vs B) for isolation checks.
- [ ] Seed / use real-ish data: patients with open + closed cases, portal activated + not activated, custom + default exercises/templates, income rows, appointments, notifications.
- [ ] For case brief: therapist must have case-brief access / remaining quota, and an open case.

**Pass / Fail:** tick when the **business outcome** matches expectation. Note date + who ran it at the bottom.

---

## 0. Cross-cutting (every list)

- [ ] Therapist A never sees Therapist B’s patients, cases, appointments, exercises (custom), templates (custom), income rows, or notifications.
- [ ] After creating a record from a list, it appears under that therapist with default filters.
- [ ] True empty list copy differs from “no results for these filters / search”.
- [ ] With subscription fully expired (past grace), Clinical / Business list pages are not usable from the nav.

### Exports (patient record / case PDF, and any other physio export)

- [ ] On **Export** (start) a **yellow** toast appears right away (queued / generating).
- [ ] When the export finishes, the file **downloads automatically** to the device (no extra click).
- [ ] The same completed export also shows up normally in **Notifications** (inbox) for this therapist.

---

## 1. Patients — `/physio-dashboard/patients`

**What you should see per row:** name, phone, email (or —), portal badge (Active / Not activated), case badge (Open / Closed), pin.

### Caseload & create

- [ ] List shows only this therapist’s patients.
- [ ] Add patient → patient appears in the list.
- [ ] Opening a row goes to that patient’s profile.
- [ ] Same phone under two therapists: each therapist only sees their own cases / open-closed status for that person.

### Search & filters

- [ ] Search by name (incl. middle), phone, or email finds the right patient (use Apply; short queries under 2 characters do not search).
- [ ] Case filter **Open** = patient has at least one case that is active or on hold for this therapist.
- [ ] Case filter **Closed** = patient has no open (active/on hold) cases for this therapist.
- [ ] Portal filter **Active** vs **Not activated** matches whether the patient has claimed the portal — independent of case open/closed.
- [ ] Practice filter (Clinic / Private / Both) matches how the patient is marked for this practice.
- [ ] Combining search + filters narrows correctly (AND).
- [ ] Clearing filters restores the full caseload view.
- [ ] Stat cards (total / open / closed) match the unfiltered caseload picture.

### Pins

- [ ] Pin / unpin works; pinned patients sort first when filters are at defaults.
- [ ] Cannot pin more than **10** patients (clear message at the limit).
- [ ] With non-default filters applied, pin order is not the primary sort (list is still filter-correct).

---

## 2. Cases on patient profile — `/physio-dashboard/patients/{patient}` (cases section)

**What you should see per row:** title, body area, severity, assessment, status (Active / On hold / Closed), start date.

- [ ] Only cases for this patient **and** this therapist appear.
- [ ] Sort order prefers Active, then On hold, then Closed.
- [ ] Title search finds / hides cases correctly; empty “no cases yet” vs “no match” are distinct.
- [ ] New case starts as **Active** and shows on the list immediately.
- [ ] Closed case cannot be edited from the list flow until reopened (“reopen to make changes” style outcome).
- [ ] Row opens the correct case detail.

---

## 3. Appointments — `/physio-dashboard/appointments`

**What you should see:** calendar events for this therapist’s patients and guests; status / location meaning visible in the schedule.

### Visibility & filters

- [ ] Only this therapist’s appointments appear.
- [ ] Status filter: Scheduled / Completed / Cancelled / Missed each show the right set.
- [ ] Location filter: Clinic / Private matches booking location.
- [ ] Search (≥2 characters) by patient or guest name scopes the calendar correctly.

### Booking & status outcomes

- [ ] Book for an existing patient → event appears for the right person/time.
- [ ] Book a **guest** → stays a guest until explicitly linked to a patient (no silent merge).
- [ ] Complete / Cancel from detail updates status and how the event shows on the calendar.
- [ ] Reschedule (move) keeps the same patient/guest and updates the time shown.
- [ ] Duration change keeps the appointment meaningful (same patient, new length).
- [ ] Day / session **Paid / Not paid** matches whether a Session Fees income exists for that patient on that calendar day.

### Stats (sanity)

- [ ] Today / remaining this week / missed this week counts feel consistent with what you see on the calendar for those filters.

---

## 4. Exercises library — `/physio-dashboard/exercises`

**What you should see on cards:** name, body/tags, inactive watermark when inactive, default vs mine, pin on own custom.

### Catalog rules

- [ ] Default library exercises are visible; another therapist’s custom exercises are not.
- [ ] Create custom exercise → appears under **Mine**, owned by this therapist.
- [ ] Edit own custom exercise; shared default definition is not rewritten as “yours”.
- [ ] Default **Inactive** for this therapist = hidden from this therapist’s active library (does not delete the shared admin exercise).
- [ ] Admin-deactivated default cannot be turned back on by the therapist.
- [ ] Deactivating / hiding an exercise does not erase historical session assignments that already used it.

### Filters & pins

- [ ] Search, source (All / Default / Mine), status (Active only / include inactive / inactive only), body area, muscle, difficulty, and sort each change the set as labeled.
- [ ] Default status view is **Active only**.
- [ ] Pin own custom only; pin cap **15**.

---

## 5. Templates — `/physio-dashboard/templates`

**What you should see on cards:** System vs Custom, Active / Inactive, name, description.

### Library list

- [ ] Search by name/description finds the right templates.
- [ ] **Activate** inactive template → available again when assigning to patients.
- [ ] **System + Active → Deactivate** → hidden for this therapist only; existing filled answers remain.
- [ ] **Custom + Active + no filled answers → Delete** → permanently removed.
- [ ] **Custom + Active + has filled answers → Deactivate** (not delete) → hidden from assign; answers kept.
- [ ] Edit allowed for own custom only; system templates are clinic-managed (cannot treat as personal delete/edit).

### Designer (open **View** on a custom template) — save badge + sections

Top badge is **save state**, not library Active/Inactive: **Unsaved changes** → **Saving…** → **Saved** (then clears).

- [ ] Edit any question/text → top badge becomes **Unsaved changes** without a full page reload.
- [ ] **Save changes** / **Save template** → badge shows **Saving…**, then **Saved**, then the badge disappears.
- [ ] Failed save → **Could not save** (structure is not silently treated as saved).
- [ ] **Add section** / **Add question** feels instant on the page (no wait for a reload); badge goes dirty.
- [ ] **Remove section** is equally immediate; other sections stay; badge stays **Unsaved changes** until save.
- [ ] Reorder (drag) updates the layout right away; only **Save** persists it.
- [ ] After save + full refresh, added/removed/reordered sections match what you saved.
- [ ] Do **not** expect the designer top badge to say Draft / Active / Inactive — those live on the library cards.

---

## 6. My Income — `/physio-dashboard/income-statement`

**What you should see in the transactions list:** date, description (+ category), credit (income), debit (expense).

### Period & ownership

- [ ] Only this therapist’s transactions appear.
- [ ] Weekly / Monthly / Yearly period changes which rows and totals you see.
- [ ] Custom date range only applies after **Apply**.
- [ ] Empty period shows a clear “no transactions in this period” outcome.
- [ ] Currency choice (USD / LBP) matches how amounts are shown (and sticks for this therapist).

### Create / categorize

- [ ] Quick Entry income → row appears in the current period and revenue/net totals move accordingly.
- [ ] Quick Entry expense → same for expenses / net.
- [ ] Amount must be greater than zero; income vs expense category type must match the entry type.
- [ ] Custom categories can be created/renamed; system categories stay locked.
- [ ] Category with existing transactions cannot be deleted.
- [ ] Session payment recorded from a case/session creates a Session Fees income row that lines up with the clinical **Paid** badge for that patient + day.

---

## 7. Analytics — mid-treatment list — `/physio-dashboard/analysis`

**List title to trust in the UI:** “Mid-treatment, nothing booked” (needs attention).

**Definition to verify (do not confuse with dashboard “lapsed / 30 days”):**

> Patient has ≥1 **open** case (active or on hold) for this therapist **and** no **Scheduled** appointment with this therapist on **today or a future date**.

- [ ] Patient with open case and **no** future/today scheduled appointment appears on the list.
- [ ] Patient with open case **and** a scheduled appointment today or later does **not** appear.
- [ ] Patient with only closed cases does **not** appear (even if they have no appointments).
- [ ] Columns make sense: patient, last activity (or no visits yet), days since activity, open cases count, Book.
- [ ] Booking a next appointment for a listed patient removes them from the list after refresh.
- [ ] Empty state: every open-case patient has a next appointment.
- [ ] Period pills change charts/stats; they do **not** redefine the unbooked rule above.
- [ ] Do **not** treat this list as “no visit in 30 days” — that is a different dashboard/follow-up idea.

---

## 8. Notifications — `/physio-dashboard/notifications`

- [ ] Inbox shows only this therapist’s notifications.
- [ ] Tabs All / Unread / System / Activity show the right subsets; counts match what you see.
- [ ] Date chips (Today / This Week / This Month / All Time / Custom) scope the list as labeled.
- [ ] Search (≥2 characters) on title/message finds the right items.
- [ ] Opening an unread notification marks it read.
- [ ] **Mark all as read** clears **all** unread for this therapist (not only the current filter view).
- [ ] Delete removes only selected own notifications.
- [ ] Empty inbox vs filtered empty are distinct.

---

## 9. Subscription history — `/physio-dashboard/subscription`

- [ ] History rows show this therapist’s plan purchases / validity entries (plan, duration, price, discount, status, created).
- [ ] Filters (record type, newest/oldest, date created) change which rows appear correctly.
- [ ] After cancel / subscribe flows (if you run them), history reflects the new business state without inventing rows for another account.

---

## 10. Dashboard mini-lists — `/physio-dashboard` (optional quick pass)

- [ ] Today’s appointments match Appointments for today.
- [ ] Recent patients are from this therapist’s caseload.
- [ ] Follow-up / lapsed-style panels use **~30 days since activity on open cases** — different meaning from Analytics “nothing booked”.

---

## 11. Admin — Users online — `/admin-dashboard`

**Card:** Key metrics → **Users online** (meta: **Live** or **Connecting…**; *N* therapists · *M* patients).

- [ ] With realtime working, the card shows **Live** and a sensible count (not stuck on **Connecting…**).
- [ ] Open a second browser/session as physio or patient → total (and therapist/patient breakdown) updates **without** refreshing the admin page.
- [ ] Close that session / leave → count drops without a manual refresh.
- [ ] **View** opens **Online therapists** and lists the therapists who are actually online.
- [ ] Empty state when nobody is connected: **No one connected**.

---

## 12. Admin — AI Usage after case brief — `/admin-dashboard/ai-usage`

**Trigger (Physio):** open case with case-brief access → **Case brief** → **Start** / **Regenerate** → wait until brief is Ready.

**What Admin should see:** two new rows for that run (Request column — UI does not say “Jev” / “OpenAI” by name):

| Request | Typical model | Tokens |
|---------|---------------|--------|
| **Clinical tools** | Jev (`jev-…`) | Much **smaller** total |
| **Clinic card** | OpenAI (`gpt-…`) | Much **larger** total |

Compare by **Input / Output / Total** tokens (there is no cost column on this page).

- [ ] After one successful brief, AI Usage shows **two** new Success rows for that therapist/time: **Clinical tools** + **Clinic card**.
- [ ] Clinical tools (Jev) total tokens are clearly **much smaller** than Clinic card (OpenAI) on the happy path.
- [ ] Request filter chips (**Clinical tools** / **Clinic card**) isolate each kind correctly.
- [ ] Failed / aborted brief early may show fewer than two rows or Failed — do not treat that as the happy-path pair.
- [ ] Non-admin cannot open AI Usage.

---

## Cycle notes

| Field | Value |
|-------|--------|
| Environment | |
| Build / date | |
| Tester | |
| Result (Pass / Fail / Blocked) | |
| Bugs filed | |

**Suggested order for one sitting:** Patients → Cases (on a patient) → Export (yellow toast → auto-download → notification) → Appointments → Exercises → Templates (list + designer save/sections) → Income → Analytics unbooked list → Notifications → Case brief → Admin Users online → Admin AI Usage → (optional) Subscription + Dashboard.
