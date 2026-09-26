# Clinic Locations Live Refresh Audit

Date: 2026-09-25

Scope: Physio panel, `/physio-dashboard/settings`, Appointment tab, "Clinic locations" section.

## Files and Methods Involved

- `app/Filament/Physio/Pages/Settings.php`
  - `mount()` lines 37-42 sets the active tab from `?section=`.
  - `getViewData()` lines 72-77 passes `appointmentRemindersEnabled` to the settings page.
- `resources/views/filament/physio/pages/settings.blade.php`
  - Lines 54-60 render the appointment workspace.
  - Line 59 mounts `App\Filament\Physio\Livewire\PhysioSettingsLocationsTab` with key `physio-settings-locations`.
- `app/Filament/Physio/Livewire/PhysioSettingsLocationsTab.php`
  - `mount()` lines 17-21 authorizes physio users and calls `mountPhysioSettingsLocations()`.
  - `updated()` lines 23-26 delegates location form live validation.
  - `render()` lines 28-34 renders `filament.physio.livewire.physio-settings-locations-tab` with `getLocationsViewData()`.
- `app/Filament/Physio/Concerns/ManagesPhysioSettingsLocations.php`
  - `mountPhysioSettingsLocations()` lines 41-44 leaves the list to `getLocationsViewData()`.
  - `refreshLocationsListFromBroadcast()` lines 46-50 listens for `physio-settings-locations-updated`.
  - `saveLocationFromClient()` lines 90-105 receives Alpine modal data and calls `saveLocation()`.
  - `saveLocation()` lines 107-173 validates, authorizes, calls `TherapistLocationService::upsert()`, then calls `afterLocationsMutation()`.
  - `deleteLocation()` lines 175-211 calls `TherapistLocationService::delete()`, then calls `afterLocationsMutation()`.
  - `setDefaultLocation()` lines 213-246 calls `TherapistLocationService::setDefault()`, then calls `afterLocationsMutation()`.
  - `afterLocationsMutation()` lines 282-299 calls `refreshTherapistProfileRelations()` and dispatches `physio-settings-locations-updated`.
  - `getLocationsViewData()` lines 321-332 passes `$locations` and `locationRowsById` to the view.
  - `currentLocations()` lines 379-394 calls `$user->load('therapistProfile.locations')`, then `TherapistLocationService::locationsForTherapistUser($user)`.
- `resources/views/filament/physio/livewire/physio-settings-locations-tab.blade.php`
  - Lines 7-11 emit the JSON payload Alpine uses for edit defaults.
  - Lines 94-108 call Livewire method `saveLocationFromClient`.
  - Lines 122-135 call Livewire method `deleteLocation`.
  - Line 148 includes the Clinic Locations markup partial.
- `resources/views/filament/physio/pages/settings/partials/locations-panel.blade.php`
  - Lines 1-15 are the existing card/container shell.
  - Lines 16-30 render the "No clinic locations yet" empty state.
  - Lines 31-110 render the populated location list.
- `app/Filament/Physio/Concerns/InteractsWithPhysioSettingsSupport.php`
  - `refreshTherapistProfileRelations()` lines 13-16 currently calls `Auth::user()?->load('therapistProfile.locations')`.
- `app/Domains/Therapists/Services/TherapistLocationService.php`
  - `locationsForTherapistUser()` lines 35-40 uses `loadMissing('therapistProfile.locations')`.
  - `upsert()` lines 52-83 routes create/update.
  - `create()` lines 85-103 writes through the repository.
  - `update()` lines 105-117 writes through the repository.
  - `delete()` lines 119-136 deletes through the repository after guard checks.
  - `setDefault()` lines 138-143 writes through the repository.
- `app/Domains/Therapists/Repositories/TherapistLocationRepository.php`
  - `allForProfile()` lines 15-22 is an uncached query.
  - `create()` lines 29-35 uses direct Eloquent create.
  - `update()` lines 37-42 uses direct Eloquent update and `fresh()`.
  - `delete()` lines 44-47 uses direct Eloquent delete.
  - `setDefault()` lines 49-65 uses a DB transaction and returns after commit.

## Root Cause

The Livewire list is stale because the authenticated `User` model can hold an already-loaded nested relation, `therapistProfile.locations`, across the Livewire request. After a location mutation, the code attempts to refresh by calling:

- `InteractsWithPhysioSettingsSupport::refreshTherapistProfileRelations()` line 15: `Auth::user()?->load('therapistProfile.locations')`
- `ManagesPhysioSettingsLocations::currentLocations()` line 388: `$user->load('therapistProfile.locations')`

However, the service then reads locations via:

- `TherapistLocationService::locationsForTherapistUser()` lines 35-39, which calls `loadMissing('therapistProfile.locations')` and returns `$therapistUser->therapistProfile?->locations`.

If `therapistProfile` is already loaded and its `locations` relation remains populated with the old collection, `loadMissing()` does not replace that existing collection. The render cycle therefore receives the old relation data and keeps rendering the empty state until a full page refresh builds a fresh model graph.

Plainly: the DB write succeeds, but the Livewire render reads a cached Eloquent relation collection instead of a fresh locations collection.

## Checks Requested

### a. Collection loaded once or public property never rehydrated

There is no public `$locations` property loaded in `mount()`. `mountPhysioSettingsLocations()` lines 41-44 explicitly leaves the list to `getLocationsViewData()`.

The stale data is not from a public Livewire collection property. It is from the authenticated user's loaded Eloquent relationship graph.

### b. Computed property cached per request

No Livewire `#[Computed]` property is used for the Clinic Locations list. `getLocationsViewData()` is a normal protected method called from `render()`.

### c. Modal/form component saves but never dispatches an event

The modal is Alpine-driven inside the same Livewire component:

- `physio-settings-locations-tab.blade.php` lines 94-108 calls `saveLocationFromClient()`.
- `saveLocation()` calls `afterLocationsMutation()` line 155.
- `deleteLocation()` calls `afterLocationsMutation()` line 190.
- `afterLocationsMutation()` dispatches `physio-settings-locations-updated` line 298.

The event convention exists and is already used by the sibling reminders tab:

- `ManagesPhysioSettingsReminders::onPhysioSettingsLocationsUpdated()` lines 129-142 listens for `physio-settings-locations-updated`.

So the problem is not a missing dispatch. The dispatch happens after mutation, but the local list still reads stale relation data.

### d. Repository or service cached query result

No repository cache was found in this path. `TherapistLocationRepository::allForProfile()` lines 15-22 performs a fresh query, and create/update/delete are direct Eloquent writes.

The service method `locationsForTherapistUser()` lines 35-40 does not query through the repository. It reads the `therapistProfile.locations` relation after `loadMissing()`, which is the stale source.

## Actions to Services to Repositories Chain

The mutation path follows the existing DDD chain:

- Add/Edit:
  - `saveLocationFromClient()` -> `saveLocation()` -> `TherapistLocationService::upsert()` -> `create()` or `update()` -> `TherapistLocationRepository::create()` or `update()`.
- Delete:
  - `deleteLocation()` -> `TherapistLocationService::delete()` -> `TherapistLocationRepository::delete()`.
- Set default:
  - `setDefaultLocation()` -> `TherapistLocationService::setDefault()` -> `TherapistLocationRepository::setDefault()`.

The DB write commits before render:

- `create()` and `update()` are direct Eloquent operations and return fresh models.
- `delete()` is a direct Eloquent delete.
- `setDefault()` wraps updates in `DB::transaction()` lines 51-64, and returns only after the transaction closure completes.

The persistence layer is not the issue.

## Current Markup and Style Constraints

Markup:

- `resources/views/filament/physio/pages/settings/partials/locations-panel.blade.php` line 1:
  - outer card classes: `tm-settings-card appt-settings-card tm-settings-card--compact`
- Lines 2-13:
  - header `tm-settings-card__head appt-settings-head` with the top "Add location" button.
- Line 15:
  - body wrapper `tm-settings-card__body`.
- Lines 16-30:
  - empty state is rendered inside the same body wrapper.
- Lines 31-110:
  - populated state renders `<ul class="appt-location-list">` and repeated `<li class="appt-location-row">`.

Relevant CSS:

- `public/css/filament/Physio/Pages/settings.css` lines 313-318:
  - `.tm-settings-workspace` is a one-column grid with `gap: var(--physio-space-5, 1.25rem)`.
- Lines 857-896:
  - appointment workspace desktop grid and `physio-settings-locations-island` grid placement.
- Lines 1001-1009:
  - appointment card/grid sizing.
- Lines 1012-1018:
  - `.appt-settings-head` flex layout and gap.
- Lines 1020-1027:
  - `.appt-location-list` flex column, `gap: 0.85rem`, no margin/padding.
- Lines 1029-1039:
  - `.appt-location-row` grid, `gap: 0.85rem`, `padding: 1rem`, `border: 1px solid #e5edf3`, `border-radius: 18px`, white/gradient background.
- Lines 1045-1050:
  - container query changes location row to two columns.
- Lines 1086-1097:
  - `.appt-location-meta` grid and responsive two-column layout.
- Lines 1121-1135:
  - `.appt-location-row__actions` flex layout and responsive alignment.
- Lines 1640-1655 and 1677-1684:
  - mobile action grid and smaller row padding/radius.

No Phase 2 fix should touch this markup or CSS. The existing card shell is already identical for empty and populated states; the refresh bug is data hydration, not layout.

## Existing Refresh Convention

The codebase convention is Livewire event dispatch plus `#[On(...)]` listeners:

- Settings locations dispatch `physio-settings-locations-updated` in `afterLocationsMutation()` line 298.
- Settings reminders listen with `#[On('physio-settings-locations-updated')]` in `ManagesPhysioSettingsReminders` line 129.
- Other Physio/Admin examples follow the same pattern:
  - appointments dispatch/listen to `appointment-saved`.
  - income statement dispatch/listens to `transaction-saved` and `finance-categories-changed`.
  - subscription tables listen to `therapist-subscriptions-changed`.

The minimal fix should keep this convention. It should not add a redirect, page reload, or JavaScript workaround.

## Proposed Minimal Fix for Phase 2

Use the existing refresh hook, but make it actually clear/reload the nested relation before the next render.

Smallest likely code change:

- Update `InteractsWithPhysioSettingsSupport::refreshTherapistProfileRelations()` so it reloads the authenticated user and the nested `therapistProfile.locations` relation without preserving an old `therapistProfile->locations` collection.
- Keep query logic out of the component/trait. The trait should only refresh model relations; the list should continue to flow through `getLocationsViewData()` and `TherapistLocationService::locationsForTherapistUser()`.

Candidate shape:

```php
protected function refreshTherapistProfileRelations(): void
{
    $user = Auth::user();

    if ($user === null) {
        return;
    }

    $user->unsetRelation('therapistProfile');
    $user->load('therapistProfile.locations');
}
```

If Phase 2 testing shows `currentLocations()` still reuses stale state on render, apply the same relation clearing before its existing load, or adjust `TherapistLocationService::locationsForTherapistUser()` to reload rather than `loadMissing()` for this read path. The preferred first change is the shared settings refresh helper because it matches the codebase's existing refresh convention and affects both the locations and reminders settings islands.

## Test Coverage Needed in Phase 2

Existing coverage in `tests/Feature/Filament/Physio/SettingsPageTest.php` lines 236-276 verifies DB persistence for add/update but does not assert the rendered Livewire output changes.

Add or update Pest coverage around `PhysioSettingsLocationsTab` to assert:

- Before add, the component renders "No clinic locations yet".
- After `saveLocationFromClient()`, the rendered component contains the new location name and no longer contains "No clinic locations yet".
- After `deleteLocation()`, the rendered component no longer contains the deleted location name and reflects the remaining list state immediately.

This should be done without changing the card CSS or markup.
