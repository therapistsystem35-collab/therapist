# F11 — Patient cases

`PatientCases` does not render a list. It redirects to the patient profile cases section. The React page does the same: `/next/physio-dashboard/patients/cases?patient_id=` loads `/physio-dashboard/patients/profile?patient_id={id}#section-cases`.

The profile page (F8) is in React, so this navigation stays inside the SPA. The existing Livewire test covers the Filament redirect.
