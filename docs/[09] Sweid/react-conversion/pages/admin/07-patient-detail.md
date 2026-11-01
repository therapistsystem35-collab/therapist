# A7 — Patient detail

Detail at `/admin-dashboard/patient-detail?patient=`. The query value is already an `EncryptedId`. While `REACT_PREVIEW` is on, that URL redirects to `/next/admin-dashboard/patient-detail` with the same token.

- `GET /api/admin/patients/{id}` — identity, account, assigned therapist, guardians, and portal send state.
- `PUT /api/admin/patients/{id}` — `AdminPatientService::updateIdentity`, plus `AdminResetUserPasswordAction` when a password is sent.
- `PATCH /api/admin/patients/{id}/active` — enable or disable the account.
- `POST /api/admin/patients/{id}/activation` — `PatientPortalService::sendActivationLink`.
- `PUT` and `DELETE /api/admin/patients/{id}/guardians/{guardian}` — update or remove a guardian link. The guardian id is the link's `EncryptedId`.
