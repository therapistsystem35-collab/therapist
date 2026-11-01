# A11 — Templates

Page at `/admin-dashboard/templates`. While `REACT_PREVIEW` is on, that URL redirects to `/next/admin-dashboard/templates`.

- `GET /api/admin/templates` — default templates only. Ids are `EncryptedId`.
- `GET /api/admin/templates/options` — template types and active therapists.
- `POST /api/admin/templates` and `PUT /api/admin/templates/{template}` — metadata (owner, name, description, type, case/session). The survey designer stays on the physio template editor.
