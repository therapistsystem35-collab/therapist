# Shared UI patterns

Panels share one shell and a small set of overlay and loading components. Feature docs call out where a screen departs from these patterns.

## Shell

Each signed-in panel opens a LaralCN sidebar (collapsible to icons, cookie-persisted), an inset header with breadcrumbs, and the page body.

| Piece | Path |
|---|---|
| Admin shell | `resources/views/filament/admin/laralcn/shell-open.blade.php` |
| Physio shell | `resources/views/filament/physio/laralcn/shell-open.blade.php` |
| Patient shell | `resources/views/filament/patient/laralcn/shell-open.blade.php` |
| Nav groups | `resources/views/filament/shared/laralcn/sidebar-nav-groups.blade.php` |
| Account footer | `resources/views/filament/shared/laralcn/sidebar-account-footer.blade.php` |

Physio appointments hide the shell header and keep the sidebar. The template designer hides sidebar and mobile nav with CSS while the sidebar stays in the DOM (`@persist`). First paint uses `#tl-css-gate` (`resources/views/components/loading/css-gate.blade.php` plus `filament/shared/css-gate-critical`).

Physio also mounts, on every page body end: referral gift, expiry notice, and the daily briefing (`resources/views/filament/physio/*-mount.blade.php`).

## Create and edit forms (Pattern A)

New overlays use `<x-form-modal>` (`resources/views/components/form-modal.blade.php`) and `<x-confirm-modal>` (`resources/views/components/confirm-modal.blade.php`). Alpine opens and closes them. They stay mounted (no `@if` around the shell). Focus is trapped.

Typical submit path: validate on the Page or Livewire island → readonly DTO → Action → Filament notification → close event. A validation failure must not dispatch close.

Primary buttons inside these modals use Alpine `*Submitting` plus `<x-loading.busy-button>` (`resources/views/components/loading/busy-button.blade.php`). Idle labels are sentence case (`Save changes`). Field errors use `<x-form-field-error>`.

Card and list edits often keep an Alpine draft (`x-model`, `wire:ignore`) and submit through `$wire.*FromClient`, so opening the editor does not round-trip Livewire.

Specialized bodies inside the same chrome are expected: SurveyJS on admin templates, the pain-map canvas, and appointment `dc-*` markup.

### Departures found in this scan

- Patient profile identity and password are full-page `wire:submit` forms, and the primary also sets `wire:loading.attr`. That matches a page form, not a modal primary.
- Patient home Approve / Decline has no confirm modal.
- The public contact form sets `novalidate` and relies on its own client script plus `ContactSubmissionRequest`.
- The waiting-list form is custom `tl-waiting-list` markup, not `<x-form-modal>`.
- Blog posts and blog categories are Filament Resources (form schema, list filters, reorder). They are the remaining Resource-shaped admin surfaces. New product modals are custom pages.
- Admin settings “Notifications” renders disabled controls labeled coming soon. `saveNotifications()` exists and is not wired to the form.
- Storage **Adjust quota** is rendered `disabled`. The save method still exists.
- Therapist quota tab `ADJUST_STORAGE_QUOTA_ENABLED` is false, so adjust-storage returns immediately.
- Physio deactivate / reactivate patient Blade partials exist and are not included by a patient view.

## Confirmations

Destructive confirms are `<x-confirm-modal>` or a typed `DELETE` field:

| Needs typed `DELETE` | Confirm button only |
|---|---|
| Admin unlink patient, admin hard-delete patient | Admin delete therapist, delete lead, delete exercise, delete plan, delete expense, delete system error |
| Physio remove patient from list, delete case, delete session | Appointment delete, document delete, template deactivate/delete, most medical-history row deletes |

Blog publish, unpublish, and featured-image remove use `wire:confirm` strings on the Resource form.

## Tables, search, and filters

| Pattern | Where it shows up | Behavior |
|---|---|---|
| A — drafts then **Apply** / **Clear** | Admin therapists, patients, leads, AI brief limits, company expenses; physio patients list | Livewire props → repository DTO. Empty or `*` search is unrestricted on the therapist directory. |
| Live (no Apply) | Admin billing payments, subscription plan status, system-error search, contact search, physio appointment status/location | Updating the control resets or reloads the list. |
| B1 — Alpine fetch | Admin and physio exercise libraries | `wire:ignore` island calls `/admin-api/exercises` or `/physio-api/exercises`. |
| C — period pills, custom range needs Apply | Admin and physio analytics, AI usage, income statement | `ValidatesCustomDateRangeApply`: both dates required, from ≤ to, otherwise a danger toast and the dates clear. |
| D — calendar | Physio appointments | Livewire filters plus a refresh dispatch. Drag and resize call reschedule methods. |
| E — notification inbox | All three notification pages | Tabs, date chips, search (ignored under 2 characters), paged list (`PER_PAGE` 50). |

Physio patient list search only applies at 2+ characters. Pagination there is cursor-based (20). Income transactions are also cursor pages of 20. Admin analytics loads chart sections one at a time (`loadSection`).

## Loading

| Situation | Component |
|---|---|
| Save / delete / confirm | `busy-button` |
| Filter / search / paginate | `resources/views/components/loading/table-overlay.blade.php` |
| Async section | `section-overlay.blade.php` |
| Upload | `upload-progress.blade.php` |
| Export / PDF | busy-button, often “Generating…” or “Queuing…” |
| First paint | `#tl-css-gate` |

## Empty states

`<x-ui.empty-state>` (`resources/views/components/ui/empty-state.blade.php`). True-empty copy can include a create action. Filtered no-results omit that action. Examples: physio patients, admin leads (“Add your first lead”), patient home (“No reports yet” / “No records yet”), patient case (“No cases yet”).

## Toasts

`App\Filament\Concerns\NotifiesWithFilament` sends Filament notifications: `notifySuccess`, `notifyError`, `notifyWarning`, `notifyValidationFailure` (title “Please fix the highlighted fields”). Some pages call `Filament\Notifications\Notification::make()` directly (patient home and profile). There is no separate toast Blade under `resources/views/components`.

Inbox notifications are a different feature: the shared page `app/Filament/Shared/Pages/BaseNotificationsPage.php`.

## Selectors

- Phone: `<x-phone-country-input>` and `PhoneNumberRules` (Lebanese lengths after `+961`, otherwise E.164). Admin lead and admin-user phone fields use `AdminUserFieldGuard::E164_PATTERN` (`/^\+[1-9]\d{6,14}$/`) instead.
- Nationality: `<x-nationality-select>` with `NationalityHelper::validationRule()`.
- Names: `PersonNameRules` (letters, marks, digits, spaces, apostrophe, hyphen, dot; max 100).

## Icons, charts, calendar

Heroicons only. Charts are Chart.js 4.4.1 via `<x-chart-js-script />` with `wire:ignore` on the canvas; the domain supplies series. Appointments use FullCalendar 6. No inline `style=""` in panel UI except the documented shell CSS variables (`--sidebar-width` and similar).

## Responsive

Sidebars collapse to a rail and open as a mobile drawer (`--sidebar-width-mobile: 18rem`). Patient shell adds a mobile brand link. Physio patient records include `resources/views/filament/physio/patients/partials/mobile-record-nav.blade.php`. Admin storage and several list pages render a separate mobile action row; quota adjust is disabled on both.

Exact breakpoint behavior of every card grid was not re-measured in a browser for this document.
