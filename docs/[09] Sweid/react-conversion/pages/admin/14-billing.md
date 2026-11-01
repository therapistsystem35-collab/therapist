# A14 — Billing

Page at `/admin-dashboard/billing`. While `REACT_PREVIEW` is on, that URL redirects to `/next/admin-dashboard/billing`.

- `GET /api/admin/billing` — summary counts and the payments table. Payment ids and therapist profile ids are `EncryptedId`.
- `PUT /api/admin/billing/payments/{payment}` — change the recorded amount. A negative amount is rejected.
