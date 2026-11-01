# F16 — Analysis

Live Filament page stays `analysis`. React preview: `/next/physio-dashboard/analysis`.

`GET /api/physio/analysis` returns the first-paint bag and chart series from `PhysioAnalysisPayload`, which applies the same `PhysioAnalyticsMetricGate` flags as `Analysis`. Locked series stay empty with `charts.locked`. Query fields are `period`, `dateFrom`, and `dateTo`. An incomplete pair returns 422 on `dateFrom`.

Unbooked patient ids and exercise ids are EncryptedIds. Patient names link to the Filament profile. Exercise names link to the React exercise details page.

PDF and Excel exports post to the existing `/physio-dashboard/exports/analytics/pdf` and `/xlsx` routes when `exports_enabled` is true. Otherwise the header shows the plan lock.

CSS: `analytics.css`, `appointments.css`, `modal-overlay.css`, plus the Analysis registry bundle (`pcd`).

Known gaps: the Book button on an unbooked row, and its booking modal, stay on the Filament page.
