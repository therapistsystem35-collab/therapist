# A6 — Patients

Directory at `/admin-dashboard/patients`. While `REACT_PREVIEW` is on, that URL redirects to `/next/admin-dashboard/patients`.

- `GET /api/admin/patients` — filters `search`, `therapist_search`, `case_status`, `account_status`, plus stats. One row per person. The row id is the first patient record's `EncryptedId`.
- `GET /api/admin/patients/therapists` and `POST /api/admin/patients/search` — the add-patient therapist suggestions and person search. Search results drop the numeric user id.
- `POST /api/admin/patients` — `AdminCreatePatientAction`. The therapist id is an `EncryptedId`.
- `POST /api/admin/patients/{id}/unlink` and `DELETE /api/admin/patients/{id}` — typed `DELETE` confirms. Hard delete also requires the guardian acknowledgement when the person guards other patients.
- Excel export stays the existing `POST /admin-dashboard/exports/patients` form.
