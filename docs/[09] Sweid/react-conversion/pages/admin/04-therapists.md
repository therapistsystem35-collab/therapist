# A4 — Therapists

Directory at `/admin-dashboard/therapists`. While `REACT_PREVIEW` is on, that URL redirects to `/next/admin-dashboard/therapists`.

- `GET /api/admin/therapists` — filters `search`, `status`, `plan_id`, `ending_within`, plus stats and plan options. Row ids are `EncryptedId`.
- `GET /api/admin/therapists/options` — create-form plans (durations, discount copy) and phone countries.
- `POST /api/admin/therapists` — `CreateTherapistAction` with the same create rules. The server picks the discount.
- `PATCH /api/admin/therapists/{id}/active` and `DELETE /api/admin/therapists/{id}` — the list toggle and delete confirm.
