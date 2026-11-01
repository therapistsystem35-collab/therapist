# F8 Patient profile

URL `/physio-dashboard/patients/profile?patient_id=`. The id is an `EncryptedId`. Ownership is the same guard as the other patient pages: another therapist gets 403.

`GET /api/physio/patients/{id}/profile` returns the header, the information card, folder links, and the cases list (active, on hold, then closed). Case create and edit keep `caseForm.*` and call `CreateCaseAction` / `InjuryService::updateCase`. A closed case cannot be edited.

Reminders use `SetPatientAppointmentRemindersAction`. Remove-from-list requires the word DELETE and `UnlinkPatientFromTherapistAction`; a blocked unlink returns the reason list. Activation uses `PatientPortalService::sendActivationLink`. Schedule posts to the existing appointments endpoint. Export posts to `/physio-dashboard/exports/patient-record`. Global files use `PatientGlobalDocumentTree` plus the existing upload and delete actions.

`/patients/cases` now stays inside React and opens this page at `#section-cases`.

CSS: `patients.css`, `patientCase.css`, `patientDetails.css`, `modal-overlay.css`, plus the PatientProfile registry bundle.
