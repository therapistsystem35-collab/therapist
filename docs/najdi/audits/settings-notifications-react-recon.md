# Settings and Notifications: React recon (Phase 1)

Read-only. Date: 2026-11-20. Branch: `work/from-play`. Nothing was rendered, so every value comes from source. Pixel values come from reading CSS and are best effort.

**Roots**
- MAIN = a `git archive main` copy in the session scratchpad (`main` @ `be1e0274c`, 2026-11-10).
- PLAY = a `git archive play` copy. **`play` and `booking-appointment` are the same commit** (`1d60ebbc2`), so the two Booking/Reminders sources are identical and have no differences to report.
- REPO = `/home/user/myproject`.

## Headline findings

1. **The production Settings shell is not what the brief describes at every width.**
   - The nav is a left card rail (icon tile, title, hint, start-side accent bar) only from **1280 px**.
   - Below 1280 px it is a horizontal underline tab strip that shows the label only.
   - The card "title on the start side, fields on the end side" split starts only at **1440 px**. Below that, cards stack: title on top, fields below.
   - The brief asks for both at 1024 px. See Q1.
2. **On `main`, every save goes through a "Save changes?" confirm modal first.** That covers Profile, Currency, Time zone, Reminders and Password. React saves directly. See Q2.
3. **Production has no Photo block** (MAIN `profile-panel.blade.php` has none). The photo comes from PLAY, at the top of the Profile card, above "Personal details". It saves on upload and has a crop step. React has the block without the crop. See Q6.
4. **`main` has no Booking tab, but it does have Reminders.**
   - Nav order on PLAY: Profile, Practice, **Booking, Reminders**, Exercises, Categories, Security. That matches the brief.
   - The server already returns this order (`PhysioSettingsResource.php:109-129`). Only the React test fixture differs.
5. **The React Notifications page already exists** (`pages/shared/NotificationsPage.tsx`) and has almost every `main` feature. The work there is visual: the row grid, unread styling and the header.
   - The badge already refreshes right after mark-as-read and mark-all, because every inbox write invalidates `notificationsRoot`, which covers the unread-count key.
6. **Three design-source features need backend data that does not exist.**
   - The Reminders WhatsApp **preview card**: no preview endpoint.
   - The Time zone confirm's **"N upcoming appointments / N will be marked completed"** hints: no count endpoint.
   - Booking's **separate visits / bookings / requests numbers**: only a translated sentence, `page_status.month_line`.

   They are listed in section 7 and left out until you decide.
7. **Arabic risk.** The Settings tab labels and hints come from the server as hard-coded English (`PhysioSettingsResource.php:112-126`). The backend is frozen, so React must map tab key → translated label itself. All of `main`'s Settings and Notifications strings are hard-coded English (no `__()`), so the English source of truth is the Blade text. The Arabic text has to be written into `lang/ar/physio.php` (or its lang-parts).

---

## 1. Settings on `main`

**Files**
- Page class: MAIN `app/Filament/Physio/Pages/Settings.php`.
- Shell view: `resources/views/filament/physio/pages/settings.blade.php`.
- Livewire islands: `resources/views/filament/physio/livewire/physio-settings-{profile,locations,reminders,security,exercise-library,categories}-tab.blade.php`.
- Panels: `pages/settings/partials/{profile,locations,reminders,security}-panel.blade.php`.
- Categories: `pages/finance/partials/categories-section.blade.php`, `category-form-modal`, `category-delete-modal`.
- Location modal: `pages/partials/location-form-modal.blade.php` and `location-form-fields-alpine.blade.php`.
- CSS: `public/css/filament/Physio/Pages/settings.css`, `public/css/filament/form-modal.css`, `income-statement.css` (categories), `physio-pcd-components.css` (buttons).
- JS: `public/js/shared/{geolocate,flag-searchable-select,name-capitalize}.js`. There is no `resources/js/filament` on main.

### 1.1 Shell

**Header** (`settings.blade.php:84-91`)
- H1 "Settings": 28 px / 700, tracking −0.03em, line-height 1.25 (`physio-panel.css:175-196`).
- Subtitle "Manage your profile, appointments, exercise library, categories and security.": 0.93 rem, muted, max 70ch.
- Header gap 0.15 rem; page gap 0.65 rem; background `#f8fafc` (`settings.css:259-273`).

**Nav items** (`settings.blade.php:11-18`; markup `:94-116`, `role="tablist"`, `aria-label="Settings sections"`)

| Key | Title | Hint | Heroicon |
|---|---|---|---|
| profile | Profile | Name and contact | user-circle |
| practice | Practice | Locations and billing | building-office-2 |
| reminders | Reminders | WhatsApp messages | chat-bubble-left-right (only with automation) |
| exercises | Exercises | Default library | play-circle |
| categories | Categories | Income and expenses | tag |
| security | Security | Password and devices | shield-check |

**Nav at 1280 px and up** (`settings.css:2674-2768`)
- Grid `15.5rem minmax(0,1fr)`, gap 1.5 rem.
- Nav card: sticky top 1 rem; padding 0.5 rem; gap 0.25 rem; 1 px `#e5e7eb`; radius 1 rem; shadow `0 1px 2px rgba(15,23,42,.04)`.
- Item: gap 0.75 rem, padding 0.6 rem 0.65 rem, radius 0.75 rem. Hover `#f4f8fb`, active `#eef5fa`.
- Icon tile: 2.25 rem, radius 0.625 rem, `#f1f5f9`, icon `#64748b` at 1.2 rem. Active tile `#1a6b9e` with a white icon.
- Label 0.9 rem / 600 (active `#155a7f`). Hint 0.75 rem, muted.
- Accent bar: 3 px `#1a6b9e` at the start edge, moved by JS to the active item (`settings.blade.php:37-59`).

**Nav below 1280 px** (`settings.css:275-308, 2422-2453, 2660-2666`)
- Horizontal scroll strip with a 1 px bottom border.
- Underline tabs: 0.5 rem 0.8 rem padding, 0.82 rem / 600, muted. Active has a 2 px `#1a6b9e` underline and `#155a7f` text.
- Icon and hint are hidden.

**Behaviour**
- `?section=` is read once in `mount()` and mapped by `settingsTabFromSection()` (`Settings.php:59-70`):
  - `account`/`profile` → profile
  - `appointment`/`practice`/`locations` → practice
  - `reminders` → reminders, or practice without automation
  - anything unknown → profile
- Switching is client side: `history.replaceState`.
- Keyboard: arrows, Home and End move between tabs and wrap.
- Panels fade in over 200 ms, which is disabled under reduced motion (`settings.css:2460-2482`).

**Cards** (`settings.css:2801-2858`)
- Padding 1.25 rem 1.5 rem, 1 px `#e5e7eb`, radius 1 rem, white, the same shadow as the nav card.
- Title 1.0625 rem / 650, tracking −0.01em. Lede 0.75 rem.
- Sub-section labels ("Personal details") are 0.8125 rem / 600, divided by a 1 px top border with 0.7 rem padding.
- **Split layout from 1440 px only:** `13rem minmax(0,1fr)`, column gap 2.5 rem, header in column 1. It is used by Profile, Currency, Time zone, Storage, Devices, Change password and Exercise library.

**Save placement** (MAIN)

| Card | Button and position | Notes |
|---|---|---|
| Profile | "Save changes", bottom **end** | full width ≤640 px |
| Currency | "Save rate", inline after the input | wraps at 560 px |
| Time zone | "Save time zone", inline after the combobox | |
| Reminders | "Save", bottom **start** | |
| Change password | "Change password", bottom end | |
| Clinic locations | "Add location" in the card header, end side | |
| Categories | "Add category" in the card header, end side | |
| Exercise library | none; the switch saves at once | |

From 1440 px the split cards put the actions at the start (`settings.css:2887-2890`). The brief's "start side, under the fields" therefore matches `main` only at 1440 px and up. See Q1.

**Breakpoints used:** 480, 560, 640, 860, 1100, 1280, 1440 and 1500 px, plus container queries. There is no 768 or 1024 px rule.

### 1.2 Profile (`profile-panel.blade.php:2-130`)

**Card**
- Title "Profile", lede "Name and contact details used on patient records and reminders."

**Personal details** (2 columns, 1 column at ≤640 px)
- First name *: maxlength 100, capitalised on blur.
- Middle name: maxlength 100.
- Last name *: maxlength 100.
- Gender *: select with "Select gender", Male, Female.

**Contact information** (2 columns from a 40 rem container)
- Email *: maxlength 255.
- Phone *: `x-phone-country-input`, a flag select plus local input with the E.164 value hidden; placeholder "81 234 567".

**Save and confirm**
- "Save changes" opens the confirm modal: "Save changes?" / "Apply changes to **Profile**?" / hint "These values will be persisted. You can change them again at any time." / Cancel and "Confirm save" (busy "Saving…").

**Validation messages**
- "This email is already registered."
- "This phone number is already registered."
- "Phone must be a valid Lebanese number (8 digits, e.g. 03123456 or +96171110001), or a valid international format."
- Field errors also raise the toast "Please fix the invalid fields" with up to 4 messages (`InteractsWithPhysioSettingsSupport.php:18-30`).

**Toasts**
- Success: "Profile saved successfully".
- Failure: "Profile save failed" / "Something went wrong while saving your profile. Please try again."

There is no photo block on `main`.

### 1.3 Practice

Order on the page: Clinic locations, Currency, Time zone, Storage. Storage shows only when stats exist.

#### Clinic locations (`locations-panel.blade.php`)

**Card header**
- Title "Clinic locations".
- Info tip, only when reminders are on: "The default location's address, phone and map link are included in patient reminders."
- "Add location" (primary) on the end side. The header stacks at ≤860 px.

**Empty state:** "No clinic locations yet", map-pin icon, "Add location".

**Each location** is an inner card: padding 1 rem, 1 px `#e5edf3`, radius 18 px, white.
- Name: h3, 0.98 rem / 700.
- "Default" badge on the default location: pill, `#eaf3de` / `#3b6d11`, uppercase 0.75 rem / 700.
- Meta list:
  - Address, or "Not set" in muted italic.
  - Phone (formatted), or "Not set".
  - Map: "View on map", only when a patient-facing URL exists.
  - Columns: 1, then 2 from a 26 rem container, then 3 from 40 rem.
- Actions, in order:
  1. "Set default" (secondary blue, non-default locations only).
  2. "Edit" (secondary).
  3. "Delete" (danger outline).

  From a 34 rem container they sit beside the name on the end side. Narrower, they form a 2-column grid, and 1 column below 24 rem.
- The default location is listed first.

**Form modal** (shared by Add and Edit)
- Title "Clinic location".
- Subtitle "These details power the clinic reminder's location and phone variables." with reminders on, otherwise "These details are used for clinic appointments.".
- Width `min(34rem, 100vw − 2rem)`.

| Field | Rules | Placeholder |
|---|---|---|
| Location name * | 2–120 | "e.g. Downtown clinic" |
| Clinic phone | tel, max 40 | "e.g. +961 70 111 111" |
| Address | textarea, max 500, 3 rows | "e.g. 123 Hamra Street, Beirut" |

**Map pin block** ("Map pin", badge "Optional")
- Route 1, "Use my current location":
  - Uses browser geolocation.
  - Confirm card "Check it lands on your clinic" shows the coordinates and accuracy, with "Use pin", "Preview in Google Maps", "Try again" and "Discard".
  - Once set: "Pin set" card with "Change" and "Remove pin".
  - Four failure messages (denied, timeout, insecure, default).
- "or" divider.
- Route 2, "Google Maps link":
  - URL input, max 2048, placeholder "https://maps.app.goo.gl/...".
  - Pin read after a 600 ms debounce. Status "Reading the pin from this link…"; failure "No pin found in this link. Patients still get the link."

**Default checkbox card**
- "Make this the default clinic location".
- Help text: "Used first for new clinic appointments and previews." (or without "and previews" when reminders are off).

**Footer:** Cancel, then "Save location" (edit) or "Add location" (create), busy "Saving…".

**Delete confirm** (alert variant)
- Title "Delete location?", subtitle "This only works when the location is safe to remove."
- Body: "Delete **{name}**? Existing guard rails will block deletion if it is the last, default, or has future appointments."
- Buttons: Cancel, then "Delete location" (busy "Deleting…").

**Delete rules** (`TherapistLocationService.php:125-142`). The server checks in this order:
1. Last remaining location.
2. Future appointments.
3. Default location.

Toast "Location cannot be deleted" with one of these bodies:
- "Keep at least one clinic location on file for appointment reminders."
- "Make another location the default before deleting this one."
- "This location has future appointments. Move or cancel those appointments first."

**Other toasts**
- "Location added" / "Location updated".
- "Location deleted".
- "Default location updated" / "New clinic appointments and previews now use this location first."
- A failure toast for each action.

#### Currency (`profile-panel.blade.php:132-173`)
- Title "Currency", lede "Used to convert USD amounts to Lebanese pounds."
- Label "LBP rate *" with the info tip "How many Lebanese pounds equal 1 USD (1 USD = ? L.L)."
- Input with the prefix "1 USD =" and the suffix "L.L"; numeric, live thousands separators, placeholder "e.g. 89,500".
- "Save rate" opens the confirm "Apply changes to **Currency**?".
- Error: "The LBP rate must be a valid whole number of at least 1."
- Success toast: "LBP rate saved successfully".

#### Time zone (`profile-panel.blade.php:175-208`)
- Title "Time zone", lede "Sets when reminders are sent."
- Label "Practice time zone *" with the info tip "Choose where your patients are, not where you currently are. Changing it never changes appointment times. Reminders for all scheduled appointments will be sent according to the new time zone."
- Searchable combobox: "Select time zone" / "Search country or city". Options look like "Beirut, Lebanon (GMT+3)".
- "Save time zone".
- Hint: "Appointments and reminders are scheduled in this zone. Changing it never moves existing appointments."
- The confirm adds counts for upcoming appointments and for appointments that would auto-complete. **No API exposes these counts** (section 7).
- Success toast: "Practice time zone saved" / "Appointment times are unchanged. Upcoming unsent reminders now follow this time zone."

#### Storage (`profile-panel.blade.php:210-267`)
- Title "Storage", lede "Patient files and documents uploaded to your account."
- An 8 px bar: normal `#155a7f`, warning `#d97706`, full `#dc2626`.
- Status badge: NORMAL, WARNING or FULL.
- Three tiles: USED, FILES, REMAINING.
- A warning or full alert with the text in the file.
- Read only. React already has this card.

### 1.4 Reminders (`reminders-panel.blade.php`; identical to PLAY except for the preview language toggle, section 2)

This is described in section 2.3. One layout detail: from 1500 px the card and the preview sit in two columns with the preview sticky. Between 1100 and 1499 px they stack.

### 1.5 Exercises (`physio-settings-exercise-library-tab.blade.php`)

**Card 1: "Exercise library"**
- Subtitle "Choose which exercises appear when you assign them to patients."
- Switch row "Use the default exercise library" / "Show the built-in exercises alongside your own." The switch is 44×24 px and saves at once.
- Toasts: "Default exercise library turned on." / "…off."
- Rate limit message: "Too many requests. Please wait a moment and try again."

**Card 2: "How it works"**
- Subtitle "What the switch changes, and what it never touches."
- Three facts, each with an uppercase primary label:
  - "Switched off": "Default exercises are hidden from your library and the assign picker, except ones you activate individually."
  - "Never affected": "Your own exercises and existing patient sessions."
  - "Remembered": "Exercises you deactivated one by one stay deactivated when you turn the library back on."
- "Open exercise library" button.

### 1.6 Categories (`categories-section.blade.php`)

**Card**
- Radius 12 px, padding 20 px 24 px.
- Title "Categories", subtitle "Manage income and expense categories used in transactions."
- A funnel filter button (label "Income" / "Expense") opens a popover with a "Type" select.
- "Add category" (compact sky secondary, plus icon).

**Table**
- Columns: Name, Type pill, Source pill (System / Custom), Transactions (end), Actions (end).
- Rows: custom first, then system rows in alphabetical order; 4 system rows shown, then "Show all (N more)" / "Show less".
- Names are truncated to 40 characters, with the full name in `title`.

**Row actions**
- Custom rows: icon-only Edit and Delete.
- Delete is disabled when the category has transactions, with the title "Cannot delete — this category has transactions."
- System rows show "Locked".

**Empty state:** "No categories found" / "No categories for this type yet."

**Form modal**
- Title "Category", subtitle "Add or update a custom category for your transactions.".
- Mode label "Add category" / "Edit category".
- Type: a select on add; a read-only pill on edit.
- Name *: max 100, placeholder "e.g. Workshop revenue".
- Footer: Cancel and "Add category" / "Save changes".
- Errors: "Category name is required." and "Please select a category type."

**Delete confirm**
- "Delete Category" / "Are you sure you want to delete **{name}**? This action cannot be undone." / "Delete".

**Toasts**
- "Category added", "Category updated", "Category deleted" (2 s).
- "Cannot be deleted — this category has transactions." (4 s).

### 1.7 Security (`security-panel.blade.php`)

**Change password card**
- Subtitle "Update your password to keep your account secure."
- Current password *, New password * (hint "At least 8 characters"), Confirm password *.
- Each field has show and hide buttons.
- Live status "Passwords match" / "Passwords do not match".
- "Change password" opens the confirm "Change password?" / "Your new password will replace the current one for this therapist account." / "You will need to use the new password the next time you sign in." / "Confirm change" (busy "Changing…").
- Toasts: "Password changed successfully" / "Use your new password the next time you sign in."; a failure toast; "Too many password change attempts".
- On `main` there is no password generator. React has one (Q8).

**Devices card** (`profile-panel.blade.php:269-309`)
- Lede: "N active device(s) — sign out devices you no longer use."
- Empty: "No active devices."
- Rows: "{browser} on {OS}", the badge "This device", and "Log out" (danger outline) for revocable rows.
- Confirm: "Log out this device?" / "Log out **{label}**?" / hint "This immediately ends that device's session…" / "Log out device".
- Toasts: "Device logged out" / "That device has been signed out and its slot is now free."
- `main` has no "log out all other devices", and neither does the API.

## 2. Booking and Reminders on PLAY (= `booking-appointment`)

PLAY is Filament only; it has no `resources/js/spa`.
- Booking: `app/Filament/Physio/Livewire/PhysioSettingsBookingTab.php`, view `livewire/physio-settings-booking-tab.blade.php`, CSS `booking-settings.css`, copy in `lang/en/booking.php:415-629`.
- Reminders: `PhysioSettingsRemindersTab.php`, `ManagesPhysioSettingsReminders.php`, `reminders-panel.blade.php`.

### 2.1 Nav (PLAY `settings.blade.php:15-32`)

Booking is inserted at index 2. Reminders is removed without automation.

| # | Key | Title | Hint | Heroicon |
|---|---|---|---|---|
| 3 | booking | Booking | Online appointments | calendar-days |
| 4 | reminders | Reminders | WhatsApp messages | chat-bubble-left-right |

Gating:
- Booking needs `config('booking.enabled')`.
- Reminders need the automation plan feature. Without it, `?section=reminders` falls back to Practice.

### 2.2 Booking: cards in order

The whole tab is one form, saved by the save bar.

**1. Status card**, h2 "Online booking".
- Large switch **"Accept online bookings"**, with an info tip. The tip text is at `booking.php:432`.
- It is disabled when booking cannot be turned on, with a reason line:
  - "Add a location under the Practice tab first."
  - "Turn on "Offered online" for a location below first."
  - "Set hours for :names below first."
- **Status line with a coloured dot** labelled "Your booking page". It is not a badge, and there is no "paused" state.

  | State | Tone | Text | Link |
  |---|---|---|---|
  | live | ok | "Live, patients can book." | "Open your page" |
  | switched_off | warn | "Off, turn on Accept online bookings." | "Go to the switch" |
  | subscription_ended | bad | "Your subscription has ended." | "Renew your subscription" |
  | no_location | warn | "No location is offered online." | "Choose a location" |
  | no_hours | warn | "No hours set for any offered location." | "Set your hours" |
  | unsaved (client side) | warn | "Changes not saved yet." | "Save changes" |
  | site off | warn | "Online booking is switched off for the whole site." | none |

- Setup checklist, shown while booking is not yet enabled: "Choose where you see patients", "Set your hours", "Turn on online booking", each with a done or not-done mark.
- Link box: link icon and `host/book/<code>`.
- Buttons:
  1. **Copy link** (primary). Shows "Copied" in green for 2 s.
  2. **Share on WhatsApp** (quiet), a `wa.me/?text=` link.
  3. A **⋯ menu** whose only item is **"Reset link…"** (danger).
- Reset confirm: "Reset your booking link?" / "You get a new link with a new random code." / "Your old link will stop working. Anyone with it will see that the link is no longer active." / "Keep my link" and **"Reset link"** (danger, busy "Resetting…").
  - Toast: "Link reset" / "Your old links no longer work. Share the new link with your patients."
- Footer row:
  - "QR code" with **PNG** and **SVG** text buttons.
  - On the end side, the month line: "This month: N visits to your link, N bookings and requests from it."

**2. Where and when**
- Info tip, plus a time zone chip showing the raw IANA id.
- Per location:
  - Name and address.
  - **Quick fill** menu: "Copy to all days", "Weekdays 9 to 5".
  - Switch **"Offered online"**, with an info tip.
- Week grid, Monday first:
  - Each day has a small switch; a closed day shows "Closed".
  - Opening a day sets 09:00–17:00.
  - Ranges use time inputs in 15-minute steps (`dir=ltr`), an X to remove, and inline errors.
  - A dashed **"Add hours"** adds the next free 2 h range, capped at 23:45. At most 6 ranges.
- Empty state: "No locations yet" / "Add a location under the Practice tab, then come back to offer it online." / "Go to Practice".

**3. Session length**
- "New patients" (default 60) and "Returning patients" (default 45).
- Pill row 15 / 30 / 45 / 60 / 75 / 90 min, plus **Custom**, which opens a − / number / + stepper: 15–180 in steps of 5, hint "15 to 180, in steps of 5".

**4. Time off**
- "Add time off" (quiet, small).
- Rows: calendar icon, when, location ("All locations" or a name), the note, and a trash icon.
- Empty: "No upcoming time off."
- Modal: "Add time off" / "Patients cannot book online during this time."
  - Type: "One full day", "Several days, such as a vacation", "Some hours, on one day or across days".
  - Where.
  - The date and time fields depend on the type.
  - "Note (only you see it)": max 100, placeholder "Optional, for example Summer holiday".
- A conflict preview lists appointments and requests, with "Go back", "Reject all", and "Keep them and add the block" or "Add the block anyway".
- Remove confirm: "Remove this time off?" / "Patients will be able to book this time again." / "Keep it" and "Remove time off".

**5. More options** (a collapsed disclosure: "Booking window, cancellations and emails")

| Group | Label | Control | Default | Choices | Suffix / tip |
|---|---|---|---|---|---|
| Booking window | Booking closes | select | 3 | 0,1,2,3,6,12,24,48,72 h | "before the session" + tip |
| | Patients can book up to | select | 30 | 7,14,30,60,90 days | "ahead" + tip |
| | Patients can cancel up to | select | 12 | 0,2,6,12,24,48,72 h | "before" + tip |
| Sessions | Break between sessions | select | 0 "None" | 0,5,10,15,30,45,60 min | tip |
| | Upcoming bookings per patient | number | 2 | 1–10 | tip |
| | Patients at the same time | select per offered location | 1 | 1–10 | tip |
| Emails | Email me about online bookings | switch | on | — | tip |

**6. Save bar** (sticky, only when the form is dirty)
- Text: "You have unsaved changes."
- Buttons: **Discard** and **Save changes** (busy "Saving…").
- Partial failure: "Not saved: :parts. Fix the messages above and save again."
- Toasts: "Booking settings saved" / "Some changes were not saved".
- Leaving with unsaved changes shows the shared Keep editing / Discard / Save dialog.

**The brief and PLAY conflict.** Brief D asks for a badge, a single "Copy / Open / PNG / Reset link" button group, "Booking rules" in two columns, and a save button per card. PLAY has a status dot, Copy + WhatsApp + ⋯ Reset, PNG + SVG, pills, a "More options" disclosure, and one sticky save bar for the whole tab. Rule 5 says to use PLAY's design, while D.3, D.4 and D.6 describe something else. See Q3.

### 2.3 Reminders (PLAY = MAIN except the language toggle)

**Card "WhatsApp reminders"**
1. **When to send**: a 2-option radio pill, "24 hours before" (default) or "Fixed daily time". Selected: `#e8f2f8`, inset ring, `#155a7f` text.
   - Picking the other option opens a confirm: "Change reminder timing?" / "This applies to all patients with upcoming appointments." / an explanation of both options / hint "This only updates the form. Click Save to apply it to unsent reminders." / "Change timing".
2. **Daily send time** (fixed mode only): time input, required. Hint "In your practice time zone: {zone label}".
   - Errors: "A reminder time is required when using a fixed daily time." and "Use a valid 24-hour time (HH:MM)."
3. **Name on the message**: info tip "Saved to your profile; shown as therapist name in appointment reminders." Max 255. The placeholder is the resolved therapist name.
4. **Save** (start side) opens the confirm "Apply changes to **WhatsApp reminders**?".
   - Toasts: "Reminder settings saved" / "Your name and send time now apply to upcoming unsent WhatsApp reminders."; "Reminder settings save failed".

**Preview card** (beside the main card)
- "Preview", a "Preview location" select, and a Clinic / Private toggle.
- PLAY only: an English / العربية toggle.
- Note: "Patients receive both languages in one message."
- A WhatsApp mock-up of the message.
- Empty state: "Add a clinic location to preview".
- This preview is therapist-only; it must not be labelled as the patient's view.

**Differences between MAIN and PLAY**
- The PLAY preview has the language toggle (`reminders-panel.blade.php:91, 156-176`). MAIN does not.
- By commit date `main` is newer (2026-11-10 against PLAY's 2026-11-01), but the toggle exists only on PLAY. It is a PLAY-only addition, not something `main` removed.
- Everything else is identical.

### 2.4 Profile photo on PLAY (`livewire/physio-profile-photo.blade.php`)

**Placement:** first in the Profile card, above "Personal details" (`profile-panel.blade.php:7-9`).

**Contents**
- Label "Photo" with the info tip "Shown on your booking page and as your avatar. After you pick a photo you can move and zoom it to fit the circle."
- An 80 px avatar. Clicking it opens a large view, or the file picker when there is no photo.
- "Upload photo" / "Change photo" (secondary).
- "Remove" (with a trash icon).
- Help line: "JPEG, PNG or WebP, up to 10 MB. Saved automatically."

**Crop modal**
- "Adjust your photo" / "Drag to move it. Zoom so your face fits the circle."
- Zoom 1–4, with Reset, Cancel and "Save photo".
- Output: a 1024×1024 JPEG.

**Remove confirm:** "Remove your photo?" / "Your initials show instead, here and on your booking page." / "Keep photo" and "Remove photo".

**Toasts:** "Photo saved" / "Photo removed".

## 3. Notifications on `main`

**Files**
- Class: MAIN `app/Filament/Physio/Pages/Notifications.php`, which extends `Shared/Pages/BaseNotificationsPage.php` (`PER_PAGE = 50`).
- View: `resources/views/filament/shared/pages/notifications.blade.php`, with partials `notifications-controls`, `notification-item` and `notification-detail-modal`.
- CSS: `public/css/filament/shared/notifications.css`, where the physio blocks are `:1431-1498`.
- JS: Livewire plus `filament-realtime.js`. There is no page JS.

**Header:** physio renders **no header in the page body**. The admin header block is admin-only (`notifications.blade.php:99-122`), and the Filament header is hidden (`physio-panel.css:92-122`). Only the shell breadcrumb shows "Notifications". See Q9.

**Controls card**
- Search: "Search notifications…", debounced 300 ms; under 2 characters shows "Type at least 2 characters to search".
- A filter button, with a dot when filters are active, opens a dropdown:
  - **Type:** All, Unread, System, Activity, with counts; the Unread count is red.
  - **Period:** Today, This Week, This Month, All Time, Custom (From and To, "Clear range").
  - "No notifications in this period." when a period has no results.
- Actions:
  - "Mark read", disabled without a selection.
  - "{n} selected" / "All {N} selected".
  - "Delete" and "Cancel".
  - "Mark all as read", only when there are unread notifications.

**Lists**
- "Security alerts" is pinned first: unread security rows from the current page.
- Then date groups TODAY, THIS WEEK and EARLIER.
- A select-all row in the first group: "Select all {N} notifications".

**Row** (`notification-item.blade.php`; CSS `:1033-1175`)
- Grid: `checkbox | from (7–11rem) | subject — preview | date | chevron`. Min height 48 px, 1 px `#f3f4f6` divider.
- Hover `#f8fafc`.
- Time: today `g:i A`, this year `M j`, otherwise `M j, Y`.
- Export-ready and export-failed rows have a 3 px start border.
- ≤640 px hides the sender.
- ≤1100 px uses 44 px touch targets and 68 px rows.

**Unread vs read**
- Unread (physio): white background, an **inset 3 px `#1a6b9e` start bar**, and bold sender, subject and date.
- Read: normal weight.
- Selected: primary-soft background.

**Actions**
- There is **no per-item mark-read or delete** on `main`.
- Opening a row marks it read.
- "Mark read" and "Delete" work on the selection.
- "Mark all as read" asks first: "Mark all as read?" / "All {N} unread notifications will be marked as read." / "…This cannot be undone." / "Mark all as read" (busy "Marking…").
- Delete confirm: "Delete notifications?" / "This action cannot be undone." / "Are you sure you want to permanently delete {n} notification(s)?" / "Delete" (busy "Deleting…").
- No success toasts.

**Click**
- Opens a detail modal: title, date `M d, Y · g:i A`, "Message", the body or "No additional message provided.", "Close", and "Download" when `metadata.action_url` exists.
- Export-ready rows download directly instead.
- There is **no navigation to another page** for any type, so G.2 "same destination" means: modal, or download for exports.

**Pagination:** 50 per page, "← Prev" / "Next →", "Showing {from}–{to} of {total} notifications · Page {p} of {pages}".

**Empty state:** "No notifications yet" / "Notifications will appear here when there is activity on your account." (bell icon). The same empty state also shows for an empty filter result.

**Loading:** no skeleton. Livewire re-renders in place.

**Sidebar badge**
- Rendered by `app/Livewire/NotificationBadge.php`: a red count, hidden at 0, no 99+ cap.
- Polls every 120 s while visible.
- Also refreshes on the `refresh-sidebar` event after every write, and on the realtime `notification-inbox-unread` event.
- The count is cached for 15 s.
- The mobile bottom nav has no badge.

## 4. React today

### 4.1 Settings

**Route and page**
- Route: `router.tsx:145`. Page: `pages/physio/Settings.tsx`.
- Layout: `QueryBoundary variant="form"`, then a grid `md:grid-cols-[16rem_minmax(0,1fr)]` with `SectionNav` and the active tab.
- Children are in `pages/physio/settings/`: ProfileTab, PracticeTab, LocationsPanel, BookingTab, RemindersTab, ExercisesTab, CategoriesTab, SecurityTab, fields, types and testing.
- Hooks: `lib/api/physio/settings.ts`. Strings: `resources/lang-parts/{en,ar}/physio/settings.php`, which `lang/{en,ar}/physio.php` require.

**Tabs**
- The list comes from the server (`PhysioSettingsResource.php:109-129`); React renders `tab.label` untranslated and ignores `tab.hint`.
- `?section=` is read via `resolveTab` (`types.ts:13-31`, the same legacy map as `main`) and written with `replace`.

**Nav** (`components/common/SectionNav.tsx`)
- `<nav aria-label>`, then a `ul` of buttons with `aria-current="page"`.
- Plain icon and label. No tile, no hint, no accent bar.
- Sticky from md. Horizontal row on mobile.
- Icons today: Profile CircleUser, Practice SlidersHorizontal, Booking CalendarDays, Reminders Bell, Exercises Layers, Categories Tag, Security Lock.

**Header:** none; `usePageMeta` sets only the document title.

**Profile**
- Photo FormSection with Avatar, `FileField` "Upload photo" / "Change photo", "Remove" + ConfirmModal, and the help line.
- "Personal details" and "Contact information" FormSections.
- "Save changes" inline at the end, with no confirm.

**Practice**
- Currency and Time zone in a `SettingsSectionPair`. The hint "1 USD = {rate} L.L" is a hint, not a prefix and suffix. The time zone is a plain Select.
- Storage card.
- LocationsPanel:
  - One `Card` per location, with the Default badge and `RowActions`: Edit, then a menu holding Set default and Delete.
  - `DescriptionList` for the details.
  - FormModal with name, address, phone (PhoneCountryInput), maps URL (pin read on blur) and a default checkbox.
  - **No "Use my current location"** and no pin confirm card.

**Booking**
- A single "Online appointments" section.
- Page-status `Alert` and the month line.
- "Booking page" FormSection: switch "Accept bookings", link text, Copy / Open / PNG / Reset link as mixed variants.
- "Booking rules": 7 number fields with "(minutes)" or "(hours)" in the label, plus a notify checkbox.
- Per-location hours editor.
- "Time off" list and modal (preview and reject-all match PLAY).
- `StickySaveBar` with no Discard. This is the bar the brief says covers fields.

**Reminders**
- SegmentedControl, time field, name field, "Save" at the end.
- No confirms and no preview.

**Exercises**
- A switch that saves at once, a "How it works" list, and a link to the library.

**Categories**
- Select filter, "Add category", and a DataTable with Name / Type / Source / Transactions / Actions.
- Show N more / Show fewer.
- FormModal and ConfirmModal.

**Security**
- PasswordForm with a generator and match status.
- DevicesPanel as a BoxList with Log out + ConfirmModal.

**States**
- Page: `PageSkeleton form` and `ErrorState` with retry.
- Booking: returns `null` while loading.
- Dirty: only Booking checks it. FormModal has its own discard prompt. There is **no route or section-switch guard** (no `useBlocker` or `beforeunload`).

**Bugs found**
- `BookingTab.tsx:76-79` resets the form on every `booking.data` change. Adding or removing time off, or resetting the link, therefore **wipes unsaved rule edits**.
- `LocationsPanel.tsx:95-96` hard-codes 'Not set' in English.
- `SettingsSaveConfirmModal.tsx:5` claims Physio Settings uses it, but only admin does.

### 4.2 Notifications

Shared page `pages/shared/NotificationsPage.tsx`, routed at `router.tsx:143` for physio.

**Has**
- `PageHeader` with a subtitle from the hard-coded `SUBTITLES` (`:61-65`).
- FilterBar: debounced search with the 2-character hint, type and period chips with counts, custom dates, the empty-period Alert.
- Bulk actions: Mark read / Cancel / Delete, and "Mark all as read".
- `PageSkeleton list`.
- The pinned "Security alerts", the TODAY / THIS WEEK / EARLIER groups and select-all.
- Rows as `ListRow`: checkbox, **unread dot**, "{from}: {title}", time.
- ErrorState and EmptyState, the pagination footer.
- ConfirmModals for mark-all and delete.
- Detail FormModal with Close and Download.
- Export iframe download and realtime refresh.

**Badge**
- `NotificationBadge` in `SidebarNavGroups` and `MobileNav`, using `useUnreadCount`: 120 s poll, realtime `setQueryData`.
- Every inbox write invalidates `notificationsRoot`, which includes the unread-count key, so G.3 already holds.

**Differs from `main`**
- Row layout: one string "{from}: {title}" against separate from / subject — preview columns.
- Unread marker: a dot against the inset start bar and bold text.
- No chevron.
- The page header and subtitle, which `main` physio does not show.
- The `SUBTITLES` English literals.

## 5. Photo block on React Profile

- Component: `ProfileTab.tsx:32-48`, a FormSection "Photo" above the details form.
- Endpoints: `POST /api/physio/settings/photo` (multipart `photo`, `jpg/jpeg/png/webp`, max 10240 KB) and `DELETE /api/physio/settings/photo` (`routes/api.php:292-293`).
- Source: PLAY (see 2.4). The placement matches PLAY, at the top of the Profile card.
- Missing compared with PLAY:
  - The crop and zoom modal. Client side only: a canvas crop to a 1024² JPEG, then the existing upload.
  - Clicking the avatar to open a large view.
  - The info tip.
  - The PLAY confirm copy ("Remove your photo?" / "Keep photo").

## 6. Side by side

✔ = has it, ✖ = missing, ≈ = present but different.

### Shell

| Design source (MAIN) | React | Gap |
|---|---|---|
| H1 "Settings" plus subtitle | ✖ | add via `PageHeader` |
| Nav card with icon tile, title and hint (≥1280) | ≈ plain icon and label | tile, hint, card, active tint, accent bar |
| Horizontal underline strip (<1280) | ≈ horizontal row | style; labels only |
| `?section=` with the legacy map | ✔ | — |
| Arrow, Home and End keys | ✖ | add roving focus |
| Cards: radius 1 rem, title and lede | ≈ SettingsSection | card chrome |
| Split title and fields (≥1440) | ≈ SettingsSection is already a side-by-side layout | breakpoint |
| Confirm before save | ✖ | Q2 |
| Labels in Arabic | ✖ (server English) | client key → t() map |

### Profile

| Design source | React | Gap |
|---|---|---|
| Card "Profile" plus lede | ✖ | add |
| Personal details: 4 fields | ✔ | divider styling |
| Contact information: email and phone with country | ✔ | — |
| Photo (PLAY) with crop | ≈ no crop, raw FileField look | Q6 |
| "Save changes" | ≈ end side, no confirm | placement (Q1), confirm (Q2) |

### Practice

| Design source | React | Gap |
|---|---|---|
| Clinic locations card, "Add location" at the end | ✔ | style |
| Location card: badge, Set default / Edit / Delete as 3 visible buttons | ≈ Edit plus a ⋯ menu | 3 visible buttons, stacking |
| Address / Phone / View on map, "Not set" | ✔ ('Not set' is untranslated) | translate |
| Modal "Clinic location" with subtitle | ≈ "Add/Edit location" | copy |
| Map pin: current location route, confirm card | ✖ | client geolocation (supported) |
| Default checkbox card with help line | ≈ plain checkbox | style and copy |
| Delete confirm and rule toasts | ≈ | copy |
| Currency: prefix and suffix, info tip, "Save rate" | ≈ hint only | prefix and suffix, tip |
| Time zone: searchable combobox, tip, hint | ≈ plain Select | combobox; confirm counts not supported |
| Storage | ✔ | style |

### Booking (PLAY)

| Design source | React | Gap |
|---|---|---|
| Status card, "Accept online bookings" (large), tip, disabled reason | ≈ "Accept bookings", no reason | copy and reason (derivable from `page_status.state`) |
| Status line with dot and link | ≈ Alert | Q3 |
| Setup checklist | ✖ | derivable client side |
| Copy / WhatsApp / ⋯ Reset; PNG / SVG | ≈ Copy / Open / PNG / Reset | WhatsApp, SVG, menu |
| Month line | ✔ | — |
| Where and when, quick fill menu, Offered switch, day switches, "Closed" | ≈ checkbox and buttons | controls |
| Session length pills and Custom stepper | ✖ number inputs | client only |
| Time off list with icons, typed modal copy | ≈ | copy and icons |
| More options disclosure, selects with suffixes and tips | ✖ flat number grid | client only |
| Save bar with Discard; leave guard | ≈ no Discard, no guard | Q3, H.3 |

### Reminders

| Design source | React | Gap |
|---|---|---|
| Radio pill toggle plus "Change timing?" confirm | ≈ SegmentedControl, no confirm | confirm |
| Daily time, name with tip | ≈ no tip | tip |
| Save at the start plus confirm | ≈ end side, no confirm | Q2 |
| Preview card (location, Clinic / Private, EN / AR) | ✖ | **not supported** (section 7) |

### Exercises

| Design source | React | Gap |
|---|---|---|
| Two cards; switch row; 3 facts; button | ≈ list, not facts | copy and layout |

### Categories

| Design source | React | Gap |
|---|---|---|
| Funnel filter popover | ≈ Select | style |
| Pills for type and source | ≈ Badge | tones |
| Icon Edit / Delete; Delete disabled with transactions | ≈ RowActions menu | visible icons, disabled state |
| "Show all (N more)" / "Show less" | ≈ "Show N more" / "Show fewer" | copy |
| Modal: type select, then a read-only pill on edit | ≈ | check |

### Security

| Design source | React | Gap |
|---|---|---|
| Password card plus "Change password?" confirm | ≈ no confirm; has a generator | Q2, Q8 |
| Devices: rows, badge, "Log out" danger outline, confirm copy | ≈ | style and copy |

### Notifications

| Design source | React | Gap |
|---|---|---|
| No header on physio | ≈ PageHeader plus subtitle | Q9 |
| Controls card | ✔ | style |
| Row grid with from / subject — preview / date / chevron | ≈ "{from}: {title}" | layout |
| Unread start bar and bold | ≈ dot | style |
| Bulk read and delete, mark-all confirm | ✔ | — |
| Detail modal / export download | ✔ | — |
| 50 per page, Prev / Next | ✔ | — |
| Badge refresh after writes | ✔ | — |

## 7. API support

All routes are under `/api` and wrapped in `data` (`routes/api.php:270-446`). Booking routes 404 when booking is off.

| Feature | Endpoint (existing) | Status |
|---|---|---|
| Settings payload (profile, `photo_url`, `initials`, `phone_countries`, `locations`, `currency`, `lbp_rate`, `timezone`, `timezones` "City, Country (GMT+N)", `storage`, `devices`, `reminders_enabled`, `reminders`, `library_enabled`, `tabs`) | GET `/physio/settings` | supported |
| Profile save `first_name, middle_name, last_name, email, phone (E.164), gender` | PUT `/physio/settings/profile` | supported |
| Phone country | none; derived from E.164 with `phone_countries` | supported client side only |
| Photo upload / remove | POST, DELETE `/physio/settings/photo` | supported |
| Photo crop | none needed; crop on canvas, then upload | supported client side only |
| Locations add / edit `name, address, phone, maps_url, latitude, longitude, is_default` | POST `/settings/locations`, PUT `/settings/locations/{id}` | supported |
| Delete (422 for last, future appointments or default) / set default | DELETE `…/{id}`, POST `…/{id}/default` | supported |
| Pin from Maps link | POST `/settings/locations/pin` | supported |
| "Use my current location" | browser geolocation, then latitude/longitude in the save | supported client side only |
| LBP rate | PUT `/settings/currency` `{lbp_rate}` | supported |
| Time zone | PUT `/settings/timezone` `{timezone}`, returns `reminders_rearmed` | supported |
| Time zone confirm counts (upcoming, would complete) | none | **not supported without backend change** |
| Booking load / save `form{enabled, new_duration_min, returning_duration_min, buffer_min, min_notice_hours, horizon_days, cancel_cutoff_hours, max_upcoming_per_phone, notify_email}`, `locations[]{id,offered,capacity}`, `hours` | GET, PUT `/settings/booking` | supported |
| Status / link / month line | `page_status{state,tone,text,link_label,month_line}`, `link{url,display}` | supported |
| Disabled-switch reason, setup checklist | derive from `page_status.state`, `locations[].offered`, `hours` | supported client side only |
| Separate visits / bookings / requests numbers | only the `month_line` sentence | **not supported without backend change** (the sentence itself is supported) |
| Reset link | POST `/settings/booking/link/reset` | supported |
| QR PNG / SVG | GET `/settings/booking/qr?format=png\|svg` | supported |
| Share on WhatsApp | `wa.me/?text=` + `link.url` | supported client side only |
| Discard unsaved booking edits | reset to the server copy | supported client side only |
| Session pills, selects, More options | same fields | supported client side only |
| Time off add / preview / reject-all / remove | POST `/blocks`, `/blocks/preview`, `/blocks/reject-all`, DELETE `/blocks/{id}` | supported |
| Reminders save `formReminderMode, formReminderTime, formReminderDisplayName` | PUT `/settings/reminders` | supported |
| Reminders "Change timing?" confirm | client | supported client side only |
| **Reminders preview card** (rendered message per location, template and language) | none | **not supported without backend change** |
| Exercise library switch | PUT `/settings/library` `{enabled}` (429 after 20) | supported |
| Categories list / add / rename / delete | GET `/settings/categories?type=`, POST, PUT `/{id}`, DELETE `/{id}` (422 with transactions); rows include `transactionCount`, `isSystem` | supported |
| Password | PUT `/settings/password` | supported |
| Devices list / revoke one | in the payload; POST `/settings/devices/{id}/revoke` | supported |
| Log out all other devices | none (and not on `main`) | not supported; not needed |
| Notifications list `tab, range, from, to, search, page` (50 per page) | GET `/me/notifications` | supported |
| Open (marks read) | GET `/me/notifications/{id}` | supported |
| Mark read (one or a selection) | POST `/me/notifications/read` `{ids}` or `{allFiltered}` | supported |
| Mark all read | POST `/me/notifications/read-all` | supported |
| Delete (selection) | DELETE `/me/notifications` | supported |
| Unread count | GET `/physio/notifications/unread-count` | supported |

## 8. Tests that pin the current layout

**React (Vitest)**
- `Settings.test.tsx:33-41` pins the nav order `Profile, Security, Reminders, Practice, Online booking, …` from the `testing.ts:8-16` fixture. It needs updating to the server order and labels. `:14-31` (aria-current, `?section=`) and `:43-60` (skeleton, error) stay.
- `BookingTab.test.tsx`:
  - `:64-73` pins `#booking-savebar` and the "You have unsaved changes" link.
  - `:43-62` pins the switch, rule inputs and "Remove Monday hours".
  - `:84-116` pins the save bodies.

  Its labels need updating if the PLAY controls replace number inputs.
- `ProfileTab.test.tsx:55-62` pins the "Upload photo" file input and the section headings.
- `PracticeTab.test.tsx:15-24` pins the hint text "1 USD = 90,000 L.L".
- `LocationsPanel.test.tsx:86-111` pins `RowActions` "More actions for …". It changes if Set default and Delete become visible buttons.
- `RemindersTab.test.tsx` pins direct save with no confirm. It changes if Q2 adds the confirm.
- `SecurityTab.test.tsx` pins the generator and devices. It changes with Q2 and Q8.
- `CategoriesTab.test.tsx:27-38` pins "Show 2 more" / "Show fewer" and the row menu delete.
- `NotificationsPage.test.tsx` covers behaviour and should mostly stay. The `:51-60` title check stays.
- Kit tests: `StickySaveBar.test.tsx` and `SectionNav.test.tsx:7-16`. Kit defaults must stay unchanged, so these stay green.

**PHP guards** (pinned by the rules, not by the layout)
- Pages may use only layout classes (`DesignSystemContractGuardTest.php:338-412`), no `style` (`InlineStylesGuardTest.php:83-87`), and no raw `button` or `input`.
- Kit components take no `className` or `style` (`ComponentKitGuardTest.php:26-64, 254-284`).
- Logical properties only (`LogicalDirectionClassGuardTest.php:18`).
- No hard-coded JSX strings (`TranslationSourceGuardTest`, ceiling 0).
- `PageMarkupRatchetTest` is exact in both directions. It counts bare `<p>` (ceiling 102) in `BookingTab:222`, `CategoriesTab:80`, `LocationsPanel:137`, `ProfileTab:93`, `NotificationsPage:351, 368`, so lower the ceiling when any of them go.
- Pages may use `lib/overlay` only in `FormModal` and `NotificationsPage` (`UiLayerImportGuardTest.php:120-142`).
- `SpaShellTest.php:61-81` pins the nav, the badge and `urls.settings = ?section=account`. It stays.

## 9. Risks and open questions

**Q1. Breakpoints.** `main` shows the nav card rail from 1280 px and the split cards from 1440 px. Below those it shows an underline tab strip and stacked cards. The brief (A.2, A.5, I.1) asks for both from 1024 px. **I propose following `main`'s breakpoints**, because rule 5 makes `main` the design source. The other option is to apply both from 1024 px as the brief says. Which do you want?

**Q2. Save confirm modals.** `main` asks "Save changes?" before Profile, Currency, Time zone and Reminders are saved, and "Change password?" before a password change. React saves directly, and H.2 describes saving without a confirm. Copy `main` and add the confirms, or keep direct save plus a toast? **I propose copying `main`**. The kit `SettingsSaveConfirmModal` already exists.

**Q3. Booking layout.** PLAY has:
- a status line with a dot
- Copy, WhatsApp share and a ⋯ menu holding Reset
- PNG and SVG
- session-length pills
- a collapsed "More options" section
- **one save bar for the whole tab**, sticky, shown only when dirty, with Discard

The brief asks for a badge, Copy / Open / PNG / Reset as one group, "Booking rules" in two columns, and a save under each card. Booking saves through a single PUT that carries `form`, `locations` and `hours`. Per-card saves would each send the whole form, or would need the unsaved state of other cards to be kept separately. **I propose PLAY's layout** (rule 5), with the save bar kept from covering fields by adding bottom padding equal to its height, and with Discard added. Otherwise I'll follow the brief's D.2 to D.6 literally. Which do you want?

**Q4. Not supported without backend change.** These are left out until you decide:
- (a) the Reminders preview card
- (b) the Time zone confirm counts
- (c) separate visits, bookings and requests numbers; the `month_line` sentence stays

**Q5. Reminders preview language toggle.** It exists only on PLAY. It depends on (a), so it is out with it.

**Q6. Photo crop step.** PLAY crops on a canvas and then uploads to the existing endpoint, which is client side only. Include the crop modal, or keep upload-on-pick styled like PLAY's buttons?

**Q7. Location actions.** `main` shows Set default, Edit and Delete as three visible buttons. React puts two of them in a ⋯ menu. I'll switch to visible buttons, stacked under the name on small screens (I.3).

**Q8. React-only extras.** These are not on `main`: the password generator on Security, the "Open" button on Booking (PLAY uses "Open your page" in the status line), and Booking's number fields instead of PLAY's selects. Rule 6 says keep every feature. I'll keep the generator, and I'll keep "Open" as the status line's "Open your page" link. Confirm?

**Q9. Notifications header.** Physio `main` shows no header in the page body, only the breadcrumb. React shows an H1 and a subtitle. Rule 5 says match `main`, but G.1 says "header … exactly as main". Remove the React header on physio, or keep the H1 and drop only the English subtitle literal? **I propose keeping the H1** for the page landmark and dropping the subtitle.

**Q10. Unsaved-changes guard (H.3).** React Router `useBlocker` covers section switches and SPA navigation, and `beforeunload` covers reload and close. This is client side. I'll apply it to every form card, not only Booking.

**Risks**
- **Booking form reset bug.** `BookingTab.tsx:76-79` resets unsaved edits after any time-off or reset-link write. This must be fixed in the same pass: only re-seed when the form is not dirty.
- **Arabic tab labels.** The server sends English labels and hints. React will translate by tab key. If the server adds a tab later, its label will fall back to the English one.
- **Timezone combobox.** `main` uses a searchable combobox. I'll reuse the kit `Combobox` or `FlagSearchableSelect` if one fits. If none does, I'll stay with `Select` and report it.
- **Container queries.** `main` lays out location rows with container queries (24/26/34/40 rem). The kit grid may need a container-query variant, which is a kit change with its default unchanged.
- **The 200 ms tab fade and the moving accent bar** are motion. I'll respect `prefers-reduced-motion`.
- **Booking 404s when booking is off.** The section stays hidden, as it is today.
- **Booking validation keys are flat** (`new_duration_min`, not `form.new_duration_min`). Keep the current mapping.
- **LBP default.** The API reports "0" when the rate is unset, while `main` shows 90,000. I'll show the server value as is: no client faking (rule 3).
