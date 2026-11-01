# A9 — Exercise details

Detail at `/admin-dashboard/exercise-details?exercise_id=`. While `REACT_PREVIEW` is on, that URL redirects to `/next/admin-dashboard/exercise-details?exercise=` with an `EncryptedId`.

- `GET /api/admin/exercises/{id}` — classification, text, attachments, and the edit bag.
- `GET /api/admin/exercises/{id}/usage` — session usage. Row ids stay off the payload.
- `POST /api/admin/exercises/{id}/documents` and `DELETE .../documents/{document}` — the same upload and delete actions. Files stay at 20 MB.
- `DELETE /api/admin/exercises/{id}` — `DeleteExerciseAction`. A session-linked exercise stays blocked.
