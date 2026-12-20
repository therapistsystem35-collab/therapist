# G1 Lists A report (Admins, Therapists, Patients, Leads, item-28 fields)

## Files changed
- `resources/js/spa/pages/admin/Admins.tsx` - labelled Edit + menu, avatar and two-line contact on phones, admin table, field hints.
- `resources/js/spa/pages/admin/Therapists.tsx` - stat cards, status badges, row-menu Activate/Suspend with confirm, copy email, admin pager and filter bar.
- `resources/js/spa/pages/admin/Patients.tsx` - Case and Account columns, stat cards, admin table, filter bar and row actions.
- `resources/js/spa/pages/admin/Leads.tsx` - clickable stat-card pipeline, stage badges, overdue chip, empty cells, admin table.
- `resources/js/spa/pages/admin/LeadDrawer.tsx` - stage badge, Delete as `danger-outline`.
- `lang/en/admin.php`, `lang/ar/admin.php` - own keys only (groups admins, therapists, patients, leads, therapist_create_modal). `php -l` clean.
- Tests: `Therapists.test.tsx`, `Leads.test.tsx`, `TherapistCreateModal.test.tsx`.
- `TherapistCreateModal.tsx`, `TherapistAccountFields.tsx`, `TherapistPlanFields.tsx`, `LeadForm.tsx`, `LeadImport.tsx` needed no code change (their fixes are lang values).

## Parity tables

### Admins
| Item | Before | After |
|---|---|---|
| Columns name, email, phone, created | all | same, `DataTable appearance="admin"` |
| Edit | icon button "Edit: name" | visible secondary "Edit" button, aria-label "Edit: name" kept |
| Delete | disabled in menu, reason as title | same, in the admin menu |
| Actions column | scrolled away at 768 | `sticky: 'end'` |
| Phone row | "email · phone" string with a stray dot | avatar, email line, phone line, both `Ltr`, no dot |
| Pager, empty, error, create/edit dialogs | all | same |

### Therapists
| Item | Before | After |
|---|---|---|
| Stats (total, active, expiring) + captions | `StatCard accent` | `AdminStatCard` in `StatGrid columns="auto"`, same captions |
| Active column | switch On/Off | `StatusBadge` Active / Suspended; column header "Account" |
| Activate / Suspend | the switch, no confirm | row menu item, `ConfirmModal` with `impact` |
| Subscription | `Badge` with server variant | "None" is `NoneText`; "Free Trial", "Expired", "Active" use the status map; plan names keep the server tone |
| Phone row | "type · subscription label" | type, subscription pill, account badge on the trailing side |
| Copy email | tooltip/name via title | tooltip "Copy email" / "Copied" (2 s), accessible name "Copy <email>" |
| Pager | numbered pager | admin pager "Showing 1 to 20 of N" (only when more than one page, as before) |
| Filters, sort, search, delete, row click, add | all | same; `activeCount` set |

### Patients
| Item | Before | After |
|---|---|---|
| Status column (two pills) | one column | Case and Account columns, each a `StatusBadge` (Open/Closed, Active/Disabled) |
| Contact | email and phone lines | same two lines, both in `Ltr`; Guardian label kept |
| Phone row | contact meta only | adds both status badges |
| Stats | `StatCard` x4 | `AdminStatCard` x4, same captions |
| Filters, export, typed confirms, add dialog flow | all | unchanged; filter bar admin with `activeCount` |
| Therapist filter placeholder | "Therapist name, phone, or email..." | "Therapist" |

### Leads
| Item | Before | After |
|---|---|---|
| Pipeline (6 clickable counts) | `SummaryStrip` | 5 clickable `AdminStatCard` (new this week, contacted, interested, subscribed, overdue); each is a toggle button with `aria-pressed` |
| "Leads" total count | strip item and pager both | pager only (see duplicates) |
| Stage | select plus `Badge` | select plus `StatusBadge` from the map (the lead stage keys already exist) |
| Overdue badge in Follow-up | `Badge` | `StatusBadge` overdue |
| Empty Follow-up, Notes, Followers | "—" text or picker placeholder | muted "—" (Notes via `NoneText`; Follow-up keeps its inline picker, shows "—") |
| Overdue only | checkbox | `FilterPill` chip in `FilterBar`, counted in `activeCount` |
| Bulk "Delete" | solid danger | `danger-outline` (the confirm stays solid) |
| Drawer Delete | solid danger | `danger-outline` |
| Source on phones | in the name subtitle | unchanged; the table has no phone list (a list would hide the editors and checkboxes) |
| Sr-only summary | hard-coded English | uses the existing `summary_*` keys |

### Item-28 dialog fields
| Dialog | Change |
|---|---|
| Create admin, Edit admin | placeholders "First name", "Last name", "Middle name", "name@clinic.com"; phone hint is one sentence; create subtitle is one sentence |
| Add therapist | placeholders "First name", "Last name", "name@clinic.com"; subtitle is one sentence |
| Add patient | helper texts reduced to one sentence each (help, password, practice setting, guardian) |
| Add lead | phone hint is one sentence |
| Lighter placeholder token, button order | G0 (`admin.css`, `FormModal`) |

## Relabels (old to new)
- Therapists toast: "Therapist deactivated" to "Therapist suspended" (key `admin.therapists.therapist_deactivated` kept, because `lib/api/admin/therapists.ts` is not mine).
- Therapists column header "Active" to "Account".
- Patients column "Status" replaced by "Case" and "Account".
- Patients Therapist filter placeholder, as above.
- Admins: "Jane" to "First name"; "Doe" to "Last name"; "Marie" to "Middle name"; "admin@clinic.com" to "name@clinic.com"; "E.164, e.g. +96170123456" to "Include the country code, for example +96170123456."; "Add a new administrator account. They can sign in immediately with this password." to "Add an administrator who can sign in right away with this password."
- Leads: "E.164, e.g. +96170123456" to "Include the country code, for example +96170123456."
- Add therapist: "Jane" / "Doe" / "doctor@clinic.com" to "First name" / "Last name" / "name@clinic.com"; "Required: first name, last name, phone, plan, and duration. Everything else is optional." to "First name, last name, phone, plan and duration are required; everything else is optional."
- Add patient: `add_patient_help`: "Search needs any 1 field. Create patient needs the fields marked with * (plus phone or a complete guardian set). Assign a therapist before creating." to "Search needs any one field; creating a patient needs the fields marked * and an assigned therapist, plus a phone or a complete guardian." `password_hint`: "Leave blank to send an activation link. If set, you must share the password with the patient directly — they will receive a login link instead. Use the key icon to generate one." to "Leave blank to send an activation link, or set a password (the key icon generates one) and share it with the patient yourself." `guardian_all_required`: dropped " — a partial set is not enough". `practice_setting_hint`: "Select at least one. Patients can be both clinic and private." to "Select at least one; a patient can be both clinic and private."
- New (Therapists): Suspend account, Activate account, "Suspend the account of :name?", "Activate the account of :name?", impact texts (copied from the Therapist Details confirm).

## Removed duplicates
- Leads: the pipeline's "Leads" total card. It matched the pager's "Showing 1 to N of N" (unfiltered). Caveat for review: with a filter on, the card showed the all-leads total and the pager shows the filtered total, so the all-leads figure is no longer visible while filtering. The "all" reset it also did is covered by Clear all and the Status select. Brief item 6 asked for one count; revert by re-adding one card with `stats.total` if the figure must stay visible.
- Unused keys removed: `admin.therapists.on`, `admin.therapists.off`, `admin.patients.status`.

## Test changes
- `Therapists.test.tsx`: "switches an account on or off" (press switch, toast "Therapist deactivated") replaced by "suspends an account only after confirming..." (menu, confirm, toast "Therapist suspended") plus a new activate test. Reason: the switch is now a menu item with a confirm.
- `TherapistCreateModal.test.tsx`: subtitle old "Required: first name, last name, phone, plan, and duration. Everything else is optional." to the new sentence; email placeholder "doctor@clinic.com" to "name@clinic.com".
- `Leads.test.tsx`: fixture gained `followers: null` (the pipeline commit made the Followers cell read it and the fixture lacked it, so every render crashed); "Clear" to "Clear all" (two assertions).

## Test and check results
- `npx tsc --noEmit`: 4 errors, the known four (`physio/exercises.ts` x2, `booking/mobile.test.ts`, `LocationFormModal.tsx`). None in my files.
- `oxlint` on my files: 1 warning, `Leads.tsx` `role="status"` on the bulk selected count; the code predates my edit, left alone.
- Admins 11/11, Therapists 13/13, Patients 19/19, TherapistCreateModal 5/5.
- Leads 6 of 12 pass. The 6 failures are stale assertions from the pipeline commit, not from this polish, and I did not rewrite them: request params now carry type, region, batch, contact, new_this_week, sort and so on (`toEqual(params)` mismatch); the create payload has more fields; the search textbox is "Name, phone, Instagram, email…" not "Name or phone…"; the edit test cannot type into "Notes". They need a separate fixture refresh.

## Needs backend
- Therapists status badge: the row has only `is_active`, so it shows Active or Suspended. "Pending activation" and "Awaiting first login" need a `account_status` on `TherapistRowResource`.
- Admins "Created" is a server-formatted string, so `formatDate` cannot be used. Smallest fix: send the ISO date.
- Leads dates (`follow_up_label`, `found_at_label`) in the drawer are server labels; kept.
- Patients case status arrives as a label; it maps to Open/Closed by text.

## Needs from another group
- G0: `FormModal` footer order and the lighter placeholder token for the five dialogs.
- G0: a click-through option on `StatCard` / `AdminStatCard`. The Leads pipeline wraps the card in a `<button aria-pressed>`, which puts a div inside a button.
- G0: `RowActions appearance="admin"` cannot show a labelled text "Edit" button with an icon-style name, so Admins composes a `Button` with the menu.
- Lead stage keys were already in `statusTone.ts`; nothing missing.

## Skipped
- Leads phone list (source on the phone meta): no phone list exists and one would hide the inline editors; the source is already in the Name subtitle.
- Therapists "Free Trial" single pill: done through the status map; plan names stay on the server tone.
- Patients typed confirms: untouched, as instructed.
- No vite build, no screenshots, as instructed.
