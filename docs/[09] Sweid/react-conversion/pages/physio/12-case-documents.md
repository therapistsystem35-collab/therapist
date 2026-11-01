# F12 — Case documents

Live Filament page stays `patients/case-documents`. React preview: `/next/physio-dashboard/patients/case-documents?patient_id=&case_id=`. `?action=upload` opens the upload form when the case is open, then drops `action` from the address bar.

`GET /api/physio/patients/{patient}/cases/{case}/documents` returns the case title, `closed`, and the document rows (encrypted id, preview name, category, type, size, date). `{patient}` and `{case}` are EncryptedIds. Another therapist is 403.

`POST` the same path uploads through `UploadInjuryDocumentFileAction`. Field names stay `caseUploadFile` and `caseUploadCategory` (PDF, JPG, PNG, WEBP, 20 MB). A closed case returns 422 on `case`.

`DELETE .../documents/{document}` deletes through `DeleteInjuryDocumentAction`. `GET .../documents/{document}/url` returns `{url}` for the temporary download.

CSS is the PatientCaseDocuments registry bundle (patient chrome + case layout). No extra page stylesheet.

The global documents modal stays on the Filament patient profile. It is not part of this page's markup, so it moves with the profile (F8).
