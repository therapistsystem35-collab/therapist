# F6 Templates

URL `/physio-dashboard/templates`. Create and View still open the Filament editor (`/physio-dashboard/templates/create`) until F20.

`GET /api/physio/templates` lists the templates this therapist can see. Each card hides the numeric id. Search stays in the browser (name and description). Activate, deactivate, hide, restore, and delete share `POST /api/physio/templates/{id}/action` and call the same `TemplateService` methods as the Livewire page. A template another therapist owns returns 404.

CSS: `templates.css` plus the TemplatesList registry bundle.
