# F10 — Subjective info

Live Filament page stays `patients/subjective-info`. React preview: `/next/physio-dashboard/patients/subjective-info?patient_id=`.

`GET /api/physio/patients/{patient}/subjective` returns the summary (name, age, gender, nationality, case counts, next appointment) and `profileForm` for both tabs. `{patient}` is an EncryptedId. Another therapist is 403.

`PUT .../subjective/overview` saves emergency contact and insurance through `SavePatientPortalIdentityWithHandoffAction`, plus identity fields that are still empty. A guardian phone handoff returns `{requires_handoff_confirmation: true, handoff}` and does not write until `confirm_handoff: true`.

`PUT .../subjective/clinical` saves social background and the clinical note through `UpdatePatientProfileDetailsAction`. Validation keys stay `profileForm.*`.

CSS: `patientDetails.css`, `patients.css`, `modal-overlay.css`, `patientSubjectiveInfo.css`, `appointments.css`, plus the PatientSubjectiveInfo registry bundle.

Known gaps: the portal activation resend, the guardian list, and the appointment booking modal are still the Filament page. Profile and appointment links leave the preview for those Filament URLs.
