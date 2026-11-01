# F19 Session detail

URL `/physio-dashboard/patients/session?patient_id=&case_id=&session_id=`. React redirects into the case page with the same `session_id`, which is what the Filament page does.

The session panel on the case page loads `GET /api/physio/patients/{patient}/cases/{case}/sessions/{session}`: treatment, the exercise log, assigned templates, and the session-fee total. Create uses `sessionForm_*`. Treatment uses `sessionTreatmentDraft`. Exercises use `exerciseForm_*` (the exercise id may be the encrypted id from the exercise library). Payment uses `paymentForm.amount` and `paymentForm.transactionDate`. Delete requires the word DELETE.

A closed case returns 422. Another therapist is 403.
