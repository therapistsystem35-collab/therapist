# Admin panel — goals → modules → features → flows

Path: `/admin-dashboard` · Auth: admin only

---

## Goals

- See platform health at a glance
- Manage therapists and patients
- Own the exercise / template library
- Control plans, discounts, billing, analytics
- Tune storage, settings, logs, notifications

---

## Modules

| Goal | Module |
|------|--------|
| Platform health | Dashboard |
| Manage people | Therapists |
| Manage people | Patients |
| Library | Exercises |
| Library | Templates |
| Business | Subscription Plans |
| Business | Billing |
| Business | Analytics |
| System | Storage |
| System | Settings |
| System | Logs |
| System | Notifications |

---

## Features

### Dashboard
- Therapist / patient / storage stats
- Needs-attention + recent activity
- Quick links

### Therapists
- List + filter + search
- Create / edit / delete
- Activate / deactivate
- Detail: plan sub, manual days, referral gift, quota limit, storage quota
- Resend activation link

### Patients
- List + filter + search + export
- Add patient (search existing / create new / guardian)
- Detail: identity edit, enable/disable, remove guardian link
- Soft-delete relationship

### Exercises
- List + filter
- Create / edit
- Detail + delete

### Templates
- List
- Create / edit (assign therapist)

### Subscription Plans
- List + filter
- Create / edit
- View-mode preview
- Plan details: edit plan, delete plan
- Discounts: create / toggle active

### Billing
- Payment stats cards
- Payments table (filter / search)

### Analytics
- Period / date-range filters
- Charts + cached metrics
- Export

### Storage
- Therapist usage list + search
- Adjust quota

### Settings
- General settings
- Change password
- Notification prefs

### Logs
- Open LogBull UI (external)

### Notifications
- Tabs / date filter / load more
- Mark read / bulk read / bulk delete
- Open detail

---

## User flows

### Entry
Login → admin? → Dashboard · else → deny / redirect

### Dashboard
Open Dashboard → read stats → (optional) click quick link → module

### Therapists
**List:** Open Therapists → filter/search → results · empty → empty state

**Create:** Add → fill form → valid? → create + notify · invalid → errors

**Edit:** Row/detail → edit → valid? → save · invalid → errors

**Delete:** Select → confirm → `CheckTherapistDeletableAction` (any `patients` row incl. soft-deleted, any `injuries`, any `appointment_schedules`, any `transactions` under therapist) → blocked? → danger toast with reason · pass (zero-footprint mistake account)? → `forceDelete` user + DB cascades · cancel → stay

**Toggle active:** Toggle → set active/inactive → refresh

**Detail — plan sub:** Open detail → add plan → pick plan + valid? → attach · invalid → errors

**Detail — manual days:** Add manual days → days > 0? → extend · else → error

**Detail — referral gift:** Send gift → confirm → grant 1 month (30 days) + notify therapist + schedule login popup · notes optional (`Referral gift: …` in history)

**Detail — quota limit:** Add quota limit → valid numbers? → save · else → error

**Detail — storage:** Adjust storage → valid MB? → save · else → error

**Resend activation:** Resend → has email + inactive? → send link · else → fail notify

### Patients
**List:** Open Patients → filter/search → results · empty → empty state

**Export:** Export → download CSV

**Add — search path:** Add → fill ≥2 search fields → search → found? → select existing → pick therapist → create link · not found → create new form

**Add — new:** Fill patient (+ optional guardian) → contact present? → therapist selected? → under patient limit? → create · else → error (contact / limit / validation)

**Add — phone duplicate:** Submit → phone exists? → block + error · else → continue

**Detail — identity:** Open detail → edit identity → valid? → save · invalid → errors

**Detail — account:** Enable/Disable → confirm if disable → update status

**Detail — guardian:** Remove guardian → confirm? → unlink · cancel → stay

**Delete link:** Delete → confirm? → remove therapist–patient link · cancel → stay

### Exercises
**List:** Open Exercises → filter → results · empty → empty state

**Create:** Add → fill + media rules ok? → create · else → errors

**Edit:** Edit → valid? → save · else → errors

**Detail + delete:** Open detail → delete → confirm? → delete · cancel → stay

### Templates
**List:** Open Templates → view list · empty → empty state

**Create:** Add → name + therapist? → create · else → errors

**Edit:** Edit → valid? → save · else → errors

### Subscription Plans
**List:** Open Plans → filter → cards · empty → empty state

**Create:** Add → valid pricing/period? → create · else → errors

**Edit:** Edit → valid? → save · else → errors

**Preview:** View mode → read-only preview

**Plan details:** Open plan → edit / delete → delete confirm? → remove · cancel → stay

**Discount create:** Add discount → valid type/value/dates? → create · else → errors

**Discount toggle:** Toggle → set active/inactive

### Billing
Open Billing → read stats → filter payments table → view rows · empty → empty state

### Analytics
Open Analytics → pick period **or** set both dates + Apply → load charts · missing date → Apply disabled · export → download

### Storage
Open Storage → search → pick therapist → adjust quota → valid? → save · else → error

### Settings
Open Settings → edit general → save · **or** change password → match + valid? → save · **or** notification prefs → save

### Logs
Click Logs → LogBull configured? → open external UI · else → nav hidden / no access

### Notifications
Open inbox → tab/date filter → list · open one → mark read · select many → bulk read/delete → confirm delete? → done · load more if more exist
