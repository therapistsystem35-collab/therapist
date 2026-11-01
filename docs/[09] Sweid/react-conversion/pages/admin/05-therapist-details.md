# A5 — Therapist details

`/admin-dashboard/therapist-details?therapist_id=` uses `EncryptedId`. The Filament page still accepts its own `encrypt()` token and, when the preview is on, redirects to the React URL.

- `GET/PUT /api/admin/therapists/{id}` — header, profile, edit (`UpdateTherapistAction`, optional password reset).
- `POST .../activation`, `POST .../export`, `GET .../export`.
- Subscription tab: `GET/POST .../subscriptions`, `POST .../subscription-days`, `POST .../referral-gift`.
- Quota tab: `GET/POST .../quota`, `DELETE .../quota/{limit}`.
- Activity tab: `GET .../activity` (WhatsApp counts for day, week, month, year, or a custom range).
