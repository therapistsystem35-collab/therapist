# A8 — Exercises

Directory at `/admin-dashboard/exercises`. While `REACT_PREVIEW` is on, that URL redirects to `/next/admin-dashboard/exercises`.

- `GET /api/admin/exercises` — search, body area, difficulty, status, and library type. Cards use `EncryptedId`. Stats come with the list.
- `GET /api/admin/exercises/options` — therapist owners and the choice lists for the form.
- `POST /api/admin/exercises` and `PUT /api/admin/exercises/{id}` — `CreateExerciseAction` and `UpdateExerciseAction` with the admin exercise rules. "Me" and "Therapist" still set the default-library flag.
