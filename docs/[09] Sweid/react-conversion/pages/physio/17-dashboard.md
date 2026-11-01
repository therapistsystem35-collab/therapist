# F17 — Dashboard

Live Filament page stays the physio panel root. React preview: `/next/physio-dashboard`.

`GET /api/physio/dashboard` returns the greeting, today's schedule (first five, plus the next visit still ahead), pending follow-ups (first five of the six the page loads), recent patients, and the three stat counts. Appointment, patient, and case ids are EncryptedIds.

Schedule and follow-up links: appointments stay in React. Add patient, the patient profile, and the case page still full-load Filament until those pages are migrated. Notifications stay in React.

CSS: the Dashboard registry bundle (`dashboard.css`) only.

Known gaps: none beyond links to pages that are still on Filament.
