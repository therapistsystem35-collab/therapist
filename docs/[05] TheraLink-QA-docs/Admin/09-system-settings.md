# Admin Panel — Page 9: System Settings

`system_name`, `time_zone`, `session_timeout`, `maintenance_mode`, `primary_color`, `email_signature`, `max_upload_size`, `allowed_file_types`, `payment_reminder`, `expiry_reminders`, `brand_logo_url` (schema-only, not wired into UI).

## 🔒 Security

- `maintenance_mode` toggle — confirm it actually restricts write access system-wide when enabled, not just a cosmetic banner; verify Admin itself retains access to turn it back off (a maintenance-mode lockout that also blocks Admin would be a serious self-inflicted outage).
- `session_timeout` — confirm this value is actually enforced server-side on session validation, not just used to display a countdown client-side that could be bypassed by simply not respecting the client timer.
- `max_upload_size`/`allowed_file_types` — confirm these settings are genuinely wired into the Storage upload validation pipeline (`DocumentUploadValidator`) rather than being a display-only value that doesn't actually constrain anything, which would be a false sense of control for the admin.
- `AdminSetting` singleton (`id = 1`) — confirm no code path anywhere could ever create a second settings row (e.g. via `firstOrCreate` misuse), which would create ambiguity about which settings are actually "live."
- Confirm `email_signature` field can't be used as an HTML/script injection vector if it's ever rendered unescaped into outgoing email templates.

## 🎨 UI

- `brand_logo_url` is in the model's fillable list but not wired into the Settings UI — confirm there's genuinely no way to set it from the interface currently (schema-only), documented as a known gap rather than a broken/missing field bug.
- `payment_reminder` toggle — confirm it visibly has no effect anywhere in the app currently (documented as orphaned config), so it isn't mistaken for a working feature during a demo; consider whether it should be hidden entirely until wired up.
- Confirm all settings fields have sensible defaults pre-filled on first admin visit (no field showing blank/null when a reasonable default like the system timezone should already be set).
- `allowed_file_types` input — confirm the UI clarifies the expected format (comma-separated extensions? MIME types?) rather than leaving the admin to guess the right syntax.
- Confirm changing `primary_color` here (if it affects branding) doesn't unintentionally clash with or override the deliberately-distinct per-portal `--primary` colors (Admin `#3e6ab3`, Physio `#1a6b9e`, Patient `#0369a1`).

## ⚡ Performance

- Confirm the singleton `AdminSetting` row is cached appropriately, since it's likely read on nearly every request across the whole app (timezone formatting, maintenance-mode check, etc.) — an uncached read here would be a hidden per-request cost multiplied across the entire system.
- Confirm updating a setting invalidates any relevant cache immediately, so a `maintenance_mode` toggle-on takes effect right away rather than lagging behind a stale cached settings read.

## 🔀 Logic Flow

- Maintenance mode behavior per role — enable it, then attempt access as Admin, Physio, and Patient; confirm and document exactly who is locked out vs who retains access, since this needs an explicit, tested answer rather than an assumption.
- `expiry_reminders` toggle interacting with the scheduled `theralink:check-subscription-expiry` command — confirm disabling this setting actually suppresses the 7-day/1-day in-app notifications system-wide, and that re-enabling it doesn't cause a backlog of missed reminders to all fire at once.
- `session_timeout` change while users are actively logged in across all three panels — confirm existing sessions either respect the new timeout going forward or are explicitly handled (forced re-login), rather than half the currently-logged-in users being on the old timeout and half on the new with no clear rule.
- `max_upload_size` lowered below a value some already-uploaded documents exceed — confirm this only affects *new* uploads going forward and doesn't retroactively break access to already-stored larger files.
- Confirm `payment_reminder`'s orphaned status doesn't silently become "live" via some other feature (like the eventual Billing module) without anyone realizing this old toggle is now doing something for the first time — worth a specific regression check whenever Billing gets built.
