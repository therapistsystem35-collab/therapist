# Phase 7 checklist

The browser pass is done (tested 2026-11-01). Patient, Physio, and Admin are on their live URLs. Auth, appointment links, exercise share, and the error screens are too. `/next/*` redirects to the same path without the prefix. The booking document stays the current page; its React screen reads the same URL as JSON. Report, export, and download routes stay. Phase 7 is two steps, in this order. Pest, `tsc`, and the Vite build are already the Phase 2 bar and are not repeated here.

1. After every panel is cut over, delete Filament and Livewire.
2. CSS cleanup is last. The look stays as it is until then.

---

## 1. After every panel is cut over, delete Filament and Livewire

Do this only after Patient, Physio, and Admin are on their live URLs. Keep the Pest API tests.

- [x] Delete `app/Filament`, `app/Livewire`, the panel Blade views, `config/filament.php`, and `config/livewire.php`
- [x] Remove `filament/filament` and Livewire from `composer.json`, and remove the `filament:upgrade` script
- [x] Delete the Filament-only guard tests and Browser tests. Keep the Pest API tests
- [x] Update `Dockerfile.prod` (drop the Filament vendor checks), the nginx SPA fallback, and the build budget (`4-docker-build-deploy.md`)

## 2. One component set for the whole app

The page move kept the old look on purpose. That rule ends here. Size, focus, layout, and responsiveness now live in the components, and a page only passes the props a component allows. The phases, the allowed props, and the order (Patient, Physio, Admin, then auth and booking, then delete Filament) are `6-design-system-plan.md`.

One page at a time. Check that page in the themes it has, desktop and mobile, against the component showcase.

- [x] Patient pages share the shell theme and the shared components. Home, profile, therapist, case, booking, and notifications no longer load their own CSS link. Those rules are in the patient panel stylesheet. Checked 2026-11-01: card and chart radius still 12px, inbox rows still grid, no `Patient/Pages/*.css` link
- [x] Physio pages, same. Page and bundle rules are in the physio panel stylesheet, and pages no longer add a `Physio/Pages/*.css` link
- [x] Admin pages, same. Page and bundle rules are in the admin panel stylesheet, and pages no longer add an `Admin/Pages/*.css` link
- [x] Unused `fi-*` rules removed. The panel base stylesheet keeps the `fi-*` rules the React markup can match (including a `:is()` branch the page actually hits) and drops the rest. Checked 2026-11-01: built base CSS keeps the main-column min-height and the 7xl width, and has no `.fi-sidebar`
- [x] A tour of Patient → Physio → Admin → a public page shows no CSS left behind from the previous page. Each panel document links only that panel's stylesheets plus the shared entry. A client-side move into another panel, or out to auth or a public URL, reloads the document. Checked 2026-11-01: patient, physio, and admin HTML each name only their own sheets; `/en/home` after login keeps the public stylesheets and none of the panel or login sheets
