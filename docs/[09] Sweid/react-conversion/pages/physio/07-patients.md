# F7 Patients

URL `/physio-dashboard/patients`. Query params stay `q`, `case`, `account`, and `practice`. Apply commits them. A search shorter than 2 characters does not filter.

`GET /api/physio/patients` uses `PhysioPatientListService` (cursor pages of 20, caseload counts, pin sort when filters are the defaults). Rows hide the numeric id. Pin and reorder call `PinPatientAction`, `UnpinPatientAction`, and `ReorderPinnedPatientsAction`.

The add-patient modal keeps the `addForm_*` field names. Search is `POST /api/physio/patients/search` (`PatientSearchService`). Create is `POST /api/physio/patients` (`CreatePatientAction`). Linking a search hit is `POST /api/physio/patients/link`. A successful create or link opens the patient profile.

Another therapist's patients are absent from the list. Opening one of their profile URLs is 403.

CSS: `patients.css` plus the PatientsList registry bundle.
