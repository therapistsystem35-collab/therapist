# F4 Exercises

URL `/physio-dashboard/exercises`. The Filament page redirects to `/next` when the preview is on.

`GET /api/physio/exercises` uses the same physio library query as the current page: search, source, body area, target muscle, difficulty, status, and sort. Cards hide the owner id. Create, edit, pin, and activate call the existing actions. A default exercise stays on the shared row; activate and deactivate change only this therapist's view. Selected cards use `POST /api/physio/exercises/active`.

CSS: `exercises.css` plus the Exercises registry bundle.
