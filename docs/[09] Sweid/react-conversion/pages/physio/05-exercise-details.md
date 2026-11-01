# F5 Exercise details

URL `/physio-dashboard/exercises/details?exercise=`. The id in the preview is an EncryptedId. The Filament page redirects there when the preview is on.

`GET /api/physio/exercises/{exercise}` returns the overview, instruction steps, attachments, and the edit form. Another therapist's exercise is 404. Update, delete, and attachment upload use the existing actions. Session usage is `GET .../usage` and includes only injuries whose therapist is the signed-in therapist. Patient and case filter ids are encrypted.

CSS: `exercises.css`, `exercise-details.css`, plus the ExerciseDetails registry bundle.
