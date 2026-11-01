# F18 Case detail

URL `/physio-dashboard/patients/case?patient_id=&case_id=`. Both ids are `EncryptedId`s. Another therapist is 403.

`GET /api/physio/patients/{patient}/cases/{case}` returns the header, facts, notes, referral, activities, discharge summary, pain points, session cards, assessments, assignable templates, and the case-brief usage meter. Field saves keep the Livewire names (`caseEdit_*`, `caseFieldEdit_*`, `caseReferralEdit_*`, `caseActivitiesEdit_*`, `closeCaseForm_end_date`). Pain points save with `PUT .../pain-map`. Delete requires the word DELETE. A closed case returns 422.

The case brief sheet is `GET` and `POST .../brief`. It uses `QueueCaseAgentBriefAction` and `CaseAgentBriefSheetQuery`.

CSS: the PatientCaseDetail page styles plus the PatientCaseDetail registry bundle.
