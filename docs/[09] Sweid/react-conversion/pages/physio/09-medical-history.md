# F9 — Medical history

Live Filament page stays `patients/medical-history`. React preview: `/next/physio-dashboard/patients/medical-history?patient_id=`.

`GET /api/physio/patients/{patient}/medical-history` returns chronic conditions, allergies, rehabilitation, surgical history, medications, and this therapist's patient documents. Record ids are EncryptedIds.

Create, update, and delete use the same field names as the Livewire forms (`form_chronic_disease`, `editForm_chronic_disease`, `form_allergies`, `form_condition`, `form_surgery_name`, `medForm_name`, `uploadFile`, `uploadCategory`, `editFileName`, `editCategory`). A missing required name returns 422 on that field. Another therapist receives 403.

Documents upload through `UploadPatientDocumentFileAction` (20 MB, the same categories). Download returns a temporary URL.

CSS: `patientMedicalHistory.css` plus the PatientMedicalHistory registry bundle.

Known gaps: per-section pagination stays on the Filament page. The preview lists the records the services return for the patient.
