# F3 Settings

URL `/physio-dashboard/settings`. The Filament page redirects to `/next` when the preview is on and keeps the `section` query. A locked therapist can still open this page.

`GET /api/physio/settings` returns the tabs that are on for this account, the profile, photo, currency, time zone, storage, locations, devices, and the exercise-library switch. Reminders are included only when the plan has automation. Booking is included only when booking is enabled.

Saves use the existing actions: profile, photo, LBP rate (the currency code stays as stored), time zone, password, device revoke, locations, default library, categories, reminder settings, and the booking form, hours, time off, link reset, and QR download. Location, device, category, and block ids are encrypted.

CSS: `settings.css`, `income-statement.css`, and `booking-settings.css` when the booking tab is on, plus the Settings registry bundle.
