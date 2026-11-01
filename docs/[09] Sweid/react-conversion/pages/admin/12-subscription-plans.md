# A12 — Subscription plans + view mode

Pages at `/admin-dashboard/subscription-plans` and `/admin-dashboard/subscription-plans/view-mode`. While `REACT_PREVIEW` is on, those URLs redirect to `/next`.

- `GET /api/admin/subscription-plans` — filtered plan cards, `meta.has_any`, and add-ons. Ids are `EncryptedId`.
- `POST /api/admin/subscription-plans` and `PUT /api/admin/subscription-plans/{plan}` — create and update. A plan needs a billing period or a duration in days.
- `PUT /api/admin/subscription-plans/addons/{addon}` — add-on price and active flag.
- `GET /api/admin/subscription-plans/preview` — active plans for view mode. Plan details stays on the Filament page and accepts an encrypted `plan_id`.
