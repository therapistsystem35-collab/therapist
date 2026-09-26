# Clinic Location Map Pin Recon

Date: 2026-09-26
Branch: `dev`
Scope: Phase 1, read-only. No application code, schema, view, or test was modified.

## 0. Preconditions

| # | Check | Result |
|---|-------|--------|
| 1 | `git rev-parse --abbrev-ref HEAD` | `dev` (pass) |
| 2 | `git status --short` | Empty. Working tree clean. No uncommitted work of any kind. |
| 3 | `docker exec myproject-app-1 php -v` | PHP 8.4.26 (pass) |
| 4 | `docker exec myproject-app-1 php artisan --version` | Laravel Framework 12.63.0 (pass) |
| 5 | Database driver | PostgreSQL (`docker-compose.yml` service `postgres`) |
| 6 | `guzzlehttp/guzzle` in `composer.lock` | 7.14.0, present as a transitive dependency |

Head of `dev`: `a44f8c27 Per-therapist default library visibility`.

## 1. The therapist location stack as it exists today

There is no Action and no interface in this slice. The chain is Livewire trait to Service to Repository to Model. That is a real deviation from the brief's stated DDD rule, covered in section 7.

| Layer | File | Notes |
|-------|------|-------|
| Model | `app/Domains/Therapists/Models/TherapistLocation.php` | Soft deletes. `$fillable` is `therapist_profile_id`, `name`, `address`, `phone`, `maps_url`, `is_default`. Casts only `is_default`. Carries two presentation helpers, `formattedReminderLocationLine()` at :44 and `reminderContactPhoneLine()` at :60. |
| Migration (create) | `database/migrations/2026_08_30_000003_create_therapist_locations_table.php` | `name` string, `address` text nullable, `phone` string nullable, `is_default` boolean default false. Index `therapist_locations_profile_default_idx` on `(therapist_profile_id, is_default)`. |
| Migration (maps) | `database/migrations/2026_09_03_130000_add_maps_url_to_therapist_locations_table.php` | `maps_url` string(2048) nullable, after `phone`. |
| Migration (soft delete) | `database/migrations/2026_08_30_000006_add_deleted_at_to_therapist_locations_table.php` | |
| DTO (write payload) | `app/Domains/Therapists/DTO/TherapistLocationData.php` | `name`, `address`, `phone`, `isDefault`, `mapsUrl`. Readonly. |
| DTO (upsert input) | `app/Domains/Therapists/DTO/UpsertTherapistLocationData.php` | Adds `therapistProfileId` and `locationId`. |
| DTO (upsert output) | `app/Domains/Therapists/DTO/UpsertTherapistLocationResult.php` | `location`, `wasCreated`. |
| Service | `app/Domains/Therapists/Services/TherapistLocationService.php` | `allForProfile`, `find`, `locationsForTherapistUser`, `defaultLocationForTherapistUser`, `upsert`, `create`, `update`, `delete`, `setDefault`. Column payload is built in one private place, `locationPayload()` at :146. `trimToNull()` at :157 normalises empty strings to null. |
| Repository | `app/Domains/Therapists/Repositories/TherapistLocationRepository.php` | Plain Eloquent. `setDefault()` at :50 runs inside a `DB::transaction` with `lockForUpdate`. |
| Policy | `app/Domains/Therapists/Policies/TherapistLocationPolicy.php` | Registered in `app/Providers/AppServiceProvider.php:202`. Ownership by `therapist_profile_id`. |
| Validation rules | `app/Domains/Therapists/Requests/TherapistLocationRules.php` | Constants plus `locationRules()` and `previewLocationRules()`. |
| Exceptions | `CannotDeleteLastLocationException`, `CannotDeleteDefaultLocationException`, `LocationHasFutureAppointmentsException` | All in `app/Domains/Therapists/Exceptions/`. |

No interface exists for either the service or the repository, and neither is bound in any ServiceProvider. Both are resolved by concrete class through `app(TherapistLocationService::class)` and constructor injection.

## 2. Every place the Google Maps link is written or read

Complete list. `grep -rn "maps_url"` across `app`, `resources`, `database`, `tests`.

### Writes

| # | File | Line | Detail |
|---|------|------|--------|
| 1 | `app/Filament/Physio/Concerns/ManagesPhysioSettingsLocations.php` | 30 to 36 | `public array $formLocation` declares the `maps_url` key with `''` default. |
| 2 | same | 97 | `saveLocationFromClient()` copies `$clientLocation['maps_url']` into `$formLocation`. |
| 3 | same | 150 | `saveLocation()` maps `''` to `null` and passes `mapsUrl:` into `UpsertTherapistLocationData`. |
| 4 | same | 256 | `resetLocationForm()` clears it. |
| 5 | `app/Filament/Physio/Concerns/ManagesPhysioSettingsReminders.php` | 40 to 45, 216 | Second, independent write path. `savePreviewLocationDetails()` calls `TherapistLocationService::update()` directly with a `TherapistLocationData` built from `$formPreviewLocation`. |
| 6 | same | 549, 562 | `syncPreviewLocationFormFromSelected()` hydrates the preview form from the model. |
| 7 | `app/Domains/Therapists/Services/TherapistLocationService.php` | 154 | The single column write, inside `locationPayload()`. |

Note on write path 5: the reminders preview tab can save `maps_url` without going through the locations modal at all. Any new coordinate columns need a decision about whether that path touches them. Recommendation in section 6.

### Reads

| # | File | Line | Detail |
|---|------|------|--------|
| 1 | `app/Domains/Therapists/Models/TherapistLocation.php` | 47 | `formattedReminderLocationLine()`. This is the only read that reaches a patient. |
| 2 | `resources/views/filament/physio/pages/settings/partials/locations-panel.blade.php` | 66 to 71 | Renders a "Maps" row with a `target="_blank" rel="noopener noreferrer"` anchor when `filled($location->maps_url)`. |
| 3 | `app/Filament/Physio/Concerns/ManagesPhysioSettingsLocations.php` | 312 | `locationRowsByIdForView()` puts `maps_url` into the JSON payload Alpine reads. |
| 4 | `resources/views/filament/physio/livewire/physio-settings-locations-tab.blade.php` | 14, 43, 52 | Alpine `locationDraft` shape, `defaultLocationDraft()`, `mapRowToLocationDraft()`. |
| 5 | `resources/views/filament/physio/pages/partials/location-form-fields-alpine.blade.php` | 62 | The `<input type="url">` bound with `x-model="locationDraft.maps_url"`. |

`maps_url` is **not** read by `AppointmentBookingComposer`, `ResolvesAppointmentBookingLocations`, `AppointmentDetailPayload`, `GenerateTherapistExportAction`, the patient portal, or any notification other than the reminder. The blast radius is genuinely small.

### Validation

`app/Domains/Therapists/Requests/TherapistLocationRules.php`:

- `MAPS_URL_MAX_LENGTH = 2048`
- `locationRules()['formLocation.maps_url']` is `['nullable', 'url', 'max:2048']`
- `previewLocationRules()['formPreviewLocation.maps_url']` is the same

Validation attribute labels: `'Google Maps link'` (`ManagesPhysioSettingsLocations.php:359`) and `'preview Google Maps link'` (`ManagesPhysioSettingsReminders.php:517`).

Live per-field validation runs through `handleLocationPropertyUpdated()` at `ManagesPhysioSettingsLocations.php:57`, which only fires for property names prefixed `formLocation.`.

### The modal itself

This is the single most important finding for Phase 2. **The Clinic location modal is not a Filament form schema.** There is no `Forms\Components\TextInput`, no `form(Schema $schema)`, no `$this->form->getState()` anywhere in this flow.

What actually exists:

- `app/Filament/Physio/Livewire/PhysioSettingsLocationsTab.php`, a plain `Livewire\Component` using two traits.
- `resources/views/filament/physio/livewire/physio-settings-locations-tab.blade.php`, a large `x-data` island holding `locationDraft` as a **client-side JavaScript object**.
- `resources/views/filament/physio/pages/partials/location-form-modal.blade.php`, wrapping an `<x-form-modal>` in `<div wire:ignore>` with a `<form x-on:submit.prevent="submitLocationForm($el)">`.
- `resources/views/filament/physio/pages/partials/location-form-fields-alpine.blade.php`, raw `<input>` and `<textarea>` elements with `x-model`, plus native `required` / `minlength` / `maxlength`.
- Submission is one call: `component.call('saveLocationFromClient', this.editingLocationIdLocal, this.locationDraft)`, at the blade's `submitLocationForm()`.

So the entire draft lives in Alpine and crosses to Livewire once, as an array argument. `$formLocation` on the server is a landing pad for validation, not a live `wire:model` binding. The modal body is inside `wire:ignore`, so Livewire does not re-render it.

CSS for the modal is in `public/css/filament/Physio/Pages/settings.css` (`.appt-location-modal` at :1521, `.appt-location-textarea` at :1536, `.appt-location-default-toggle` at :1540), linked from `resources/views/filament/physio/pages/settings.blade.php:6` with a `filemtime` cache-buster. It is a dedicated page stylesheet with page-prefixed class names and 18 raw `@media` / `@container` blocks. It is not a scoped `<style>` block. See section 7.

## 3. Reminder variable resolution

File: `app/Domains/Appointments/Services/AppointmentReminderService.php` (905 lines).

### The variable map is 5 and 6, not 4 and 5

`buildReminderVariables()` at :791:

| Var | Clinic | Private / home |
|-----|--------|----------------|
| `1` | Recipient name | same |
| `2` | `formatReminderAppointmentDate()`, `M j, Y` | same |
| `3` | `g:i A` | same |
| `4` | Therapist display name via `TherapistProfilePresenter::reminderDisplayName()` | same |
| `5` | **Clinic location line** | Contact phone |
| `6` | Contact phone | not set |

The brief says "location variables 4 and 5". In the code, **4 is the therapist's name and is not a location variable at all**. The clinic location is `5`, and the clinic contact phone is `6`. This matches `docs/najdi/audits/phone-display-spacing-recon.md:90-91`, which independently documents `{{6}}` as the clinic phone and `{{5}}` as the private phone. Phase 2 must target `5`.

### The resolution path

```
send() :276
  -> buildReminderVariables($appointment, $recipientName) :791
       -> resolveClinicLocation($appointment) :861
            appointment->therapistLocation, else
            therapistLocationService->defaultLocationForTherapistUser($therapist)
       -> formatClinicLocationVariable(?TherapistLocation) :876
            null -> 'Clinic location'
            else -> $location->formattedReminderLocationLine()
       -> formatClinicContactPhoneVariable() :885
  -> sanitizeReminderVariables($variables, clinic: true) :837
```

`sanitizeReminderVariables()` sits at the very **end** of the path, at line 837, and is the last thing `buildReminderVariables()` does on every branch (`:808` non-clinic, `:817` clinic). It strips `\r`, `\n`, `\t` to spaces, collapses runs of 5 or more spaces to 4, trims, and substitutes a per-key fallback when the result is empty. The clinic fallback for `5` is `'Clinic location'`.

Consequence for Phase 2: a generated coordinate URL passes through the sanitiser untouched. `https://www.google.com/maps/search/?api=1&query=33.8938,35.4781` contains no whitespace, no tabs, no newlines. No sanitiser change is needed.

Downstream of that, `auditReminderContentVariables()` at :755 redacts `5` and `6` through `auditReminderContactOrLocationVariable()` at :773, which phone-masks anything matching `/^\+?[\d\s\-]{7,20}$/` and otherwise runs `LogRedactor::maskSensitiveSubstrings()`. A bare coordinate pair written as `33.8938,35.4781` would **not** match the phone pattern (it contains a comma and dots), so it falls to `maskSensitiveSubstrings`. Worth a glance in Phase 2 but not a blocker, since the variable will hold a full URL, not a bare pair.

The actual composed line today, `TherapistLocation::formattedReminderLocationLine()`:

```
address and maps_url  -> "{address} — {maps_url}"
maps_url only         -> "{maps_url}"
address only          -> "{address}"
neither               -> "Clinic location"
```

Note the em dash in the joined form. It is a character in the existing output, not a list marker, so it is outside the Phase 2 copy rule about dashes in lists. Flagging it so the rule is not applied to it by accident.

### Sub-phase 2.5 wiring

**I could not find any in-flight sub-phase 2.5 work, and I want to be precise about what that means rather than guess.**

What I checked:

- `git status --short` is empty. Nothing uncommitted.
- `git diff --stat dev..<branch>` for `najdi`, `wip/rescue-20260925`, `fix/private-appointment-reminder-main`, `play`, `track/contact-page`. `play` is identical to `dev` in these paths. The other four diverge by 9,000 to 11,000 insertions across 180 to 233 files, overwhelmingly in `Patients/Pages` and `Templates`. They are stale long-lived branches, not a reminder-wiring feature branch.
- `grep -ril "sub-phase\|2\.5"` across `docs`. No document describes a reminder sub-phase 2.5.
- `docs/najdi/audits/` has 15 audits. None is a 2.5 plan.

So, precisely:

**Already wired.** Everything in the clinic reminder location path is complete and live on `dev`. `resolveClinicLocation`, `formatClinicLocationVariable`, `formattedReminderLocationLine`, `sanitizeReminderVariables`, the `5` and `6` assignment, the audit redaction, the template resolver, and the settings preview that mirrors all of it. `maps_url` reaches patients today.

**Not wired.** Nothing pending that I can observe.

**Collisions.** None detectable against work in the repository. There is one collision risk I can name against work I cannot see: if sub-phase 2.5 changes `formattedReminderLocationLine()` or the `5` assignment in `buildReminderVariables()`, it lands on the same two methods Phase 2 item 6 must change. Both are small and in one file each, so a rebase is cheap, but it is a genuine overlap. If 2.5 exists outside this repository, its diff against `TherapistLocation.php:44` and `AppointmentReminderService.php:791-817` should be checked before Phase 2 starts.

## 4. Existing patterns for a field backed by client-side JavaScript

There is a strong, consistent house pattern, and it is **not** the Filament-schema-plus-`$wire.set()` pattern the brief describes.

### Pattern A: Alpine draft object, one Livewire call on submit

This is what the location modal already does, and what `resources/views/filament/admin/pages/partials/admin-edit-form-fields-alpine.blade.php` does for the admin therapist edit form. Draft state lives entirely in `x-data`. Native HTML validation via `formEl.reportValidity()` gates submission. One `component.call('saveXFromClient', id, draft)` crosses the boundary. A `locationFormSubmitting` flag disables the fieldset and drives `<x-loading.busy-button>`.

### Pattern B: `window.theralink*` global helpers

Used for input transforms that need real logic. Live examples in the very file Phase 2 touches, `location-form-fields-alpine.blade.php:31`:

```js
locationDraft.phone = window.theralinkNormalizeTelCompact($event.target.value);
$event.target.value = window.theralinkFormatTelInputDisplay(locationDraft.phone);
```

Both are guarded with `typeof window.x === 'function'` at the `x-bind` on line 28, so a missing script degrades rather than throws. The helpers are defined in `public/js/shared/flag-searchable-select.js`. `public/js/shared/` also holds `name-capitalize.js`. Plain classic scripts in `public/js/`, no Vite build step for these.

### What does not exist

- No `navigator.geolocation` anywhere in the codebase. `grep -rn "geolocation" resources` returns nothing. The only `navigator.*` use is `navigator.clipboard` in `resources/views/filament/admin/TherapistPage/therapists.blade.php:32`, and it is feature-guarded with `navigator.clipboard && typeof navigator.clipboard.writeText === 'function'`. That guard style is the precedent to copy for the secure-context and permission cases.
- No `$wire.set()` anywhere.
- No hidden `TextInput` fields anywhere.
- No `Http::` facade call anywhere in `app/`. Guzzle 7.14.0 is present transitively, so `Illuminate\Support\Facades\Http` works, but Phase 2 item 5 would be the first outbound HTTP call the application makes. That deserves explicit config rather than a hardcoded timeout.

**Recommendation: follow Pattern A and Pattern B.** Add `latitude` and `longitude` to the Alpine `locationDraft` object and let them ride along in the existing single `saveLocationFromClient` call. Put the geolocation call in a `public/js/shared/geolocate.js` global helper, feature-guarded like `navigator.clipboard`. This is strictly less code than the brief's approach and matches two existing conventions instead of introducing a third.

## 5. Existing Pest coverage

| File | Relevant cases |
|------|----------------|
| `tests/Unit/Domains/Therapists/Services/TherapistLocationServiceTest.php` | :54 asserts `maps_url` is `'https://maps.google.com/?q=Beirut'` after create. :76 asserts it is `null` after an update that clears it. Directly exercises `locationPayload()` and `trimToNull()`. |
| `tests/Unit/Domains/Therapists/Services/TherapistLocationUpsertTest.php` | :34 asserts `$result->location->maps_url` after `upsert()`. |
| `tests/Unit/Domains/Therapists/Requests/TherapistSettingsRulesTest.php` | :16 and :29 assert the rule keys exist. :23 asserts `formLocation.maps_url` contains `nullable`, `url`, `max:2048`. **Any change to `locationRules()` breaks this test unless the assertions are extended.** |
| `tests/Feature/Filament/Physio/SettingsPageTest.php` | :241 `adds and updates clinic locations via saveLocationFromClient and saveLocation`, passing `maps_url` at :250 and :270. :283 asserts the list re-renders after add and delete, at :294 and :305. These call `saveLocationFromClient` with an explicit array, so **adding required keys to the draft shape must keep the `??` defaults in `saveLocationFromClient` working for arrays that omit them.** They currently do (`ManagesPhysioSettingsLocations.php:94-99` uses `?? ''` throughout). |
| `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` | :324 asserts variable `5` is `'Clinic location'`. :432 `uses linked therapist location address and phone for clinic reminder variables`. :459 creates a location with `'maps_url' => null` at :463. :501 covers `therapist_location_id => null` and asserts `$variables['5']` is `'Clinic location'` at :513. This is the file where the precedence and fallback tests belong. |
| `tests/Unit/Domains/Appointments/Services/AppointmentReminderTemplateResolverTest.php` | Template SID resolution only. Not affected. |

No existing test covers a coordinate, a parsed link, or a generated URL. No browser test touches the location modal.

Suite layout, `phpunit.xml`: three suites, `Unit` (`tests/Unit`), `Feature` (`tests/Feature`), `Browser` (`tests/Browser`).

## 6. Proposed Phase 2 scope

Ordered by dependency. Paths are exact. Items 1 to 6 are the core; 7 to 12 are the surfaces; 13 is verification.

1. **Migration.** New file `database/migrations/2026_09_26_000003_add_coordinates_to_therapist_locations_table.php`.

   ```php
   $table->decimal('latitude', 10, 7)->nullable()->after('maps_url');
   $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
   ```

   Rationale for `decimal(10, 7)`: 7 decimal places is roughly 11 mm at the equator, far beyond what any consumer GPS delivers and beyond what the 30 to 100 m indoor error in the brief makes meaningful. Precision 10 leaves 3 integer digits, which covers longitude to ±180 and latitude to ±90 with a digit to spare. `decimal` not `float`, because on PostgreSQL `decimal` maps to `numeric` and round-trips exactly; a float would make equality assertions in Pest fragile. Both nullable, because the brief requires that either route alone, or neither, is a complete answer. No default. No index: there is no proximity query in this application and none proposed, so an index would be dead weight.

   Cast both to `decimal:7` in `TherapistLocation::casts()`. Note that this casts to a **string** in Eloquent, which is correct for exact round-tripping but means comparisons in tests should use string or `(float)` deliberately.

2. **Model.** `app/Domains/Therapists/Models/TherapistLocation.php`. Add `latitude` and `longitude` to `$fillable` and to `casts()`. **Do not** put the resolution logic here. `formattedReminderLocationLine()` at :44 should delegate its URL half to the resolver in item 6, so there stays exactly one decision point.

3. **Maps URL parser.** New file `app/Domains/Therapists/Support/GoogleMapsUrlParser.php`, alongside the seven existing `Support/` helpers. A final class returning a small readonly result DTO, `app/Domains/Therapists/DTO/ParsedMapsUrlData.php`, with `?string $latitude`, `?string $longitude`, `bool $wasParsed`.

   Handles, in order: `@lat,lng` in the path segment, `?q=lat,lng`, `?query=lat,lng` (the `api=1` form the brief specifies for output, which round-trips), and `!3dlat!4dlng` in the `data=` segment. Returns an all-null result on failure. Never throws to the caller.

   Bounds-check on extraction: latitude in `[-90, 90]`, longitude in `[-180, 180]`. A pair outside that is a parse failure, not a stored value.

4. **Short-link resolution.** New file `app/Domains/Therapists/Support/MapsShortLinkResolver.php`. Uses `Illuminate\Support\Facades\Http` with `->withoutRedirecting()` and reads the `Location` response header, so nothing is downloaded. Timeout and connect timeout from new config keys rather than literals, since this is the application's first outbound call:

   ```php
   // config/services.php
   'maps' => [
       'short_link_timeout' => (int) env('MAPS_SHORT_LINK_TIMEOUT', 3),
       'short_link_redirects' => (int) env('MAPS_SHORT_LINK_REDIRECTS', 3),
   ],
   ```

   Host allowlist before any request: only `maps.app.goo.gl` and `goo.gl`. Follow at most `short_link_redirects` hops, re-checking that each hop stays on a `google.*` host. Catch `Throwable`, log at debug, return null. This is a **question I am raising rather than deciding**, because it changes the approach: resolving a user-supplied URL server side is an SSRF surface. The allowlist above closes it, but it also means a therapist pasting a `bit.ly` wrapping a Maps link gets no coordinates. I recommend the allowlist and think the tradeoff is clearly right; flagging it so the call is yours.

5. **DTOs.** `TherapistLocationData.php` and `UpsertTherapistLocationData.php` both gain `?string $latitude = null, ?string $longitude = null`. Added as trailing optional parameters so the existing 5 and 7 argument call sites keep compiling, including the reminders preview path at `ManagesPhysioSettingsReminders.php:216`.

6. **The single resolution point.** New file `app/Domains/Therapists/Support/ClinicLocationLinkResolver.php`. One public method:

   ```php
   public function patientFacingUrl(?TherapistLocation $location): ?string
   ```

   Precedence, stated as a comment in the code exactly as the brief requires, not left implicit in the order of two `if` statements:

   ```
   // Precedence is deliberate and is not an ordering accident.
   // A pasted link wins over captured coordinates because a therapist who
   // pastes one has almost always pasted their Google Business listing, which
   // carries the clinic name, hours and photos. A coordinate pair carries a
   // dot on a map and nothing else. Coordinates are the fallback, used only
   // when no link is stored.
   ```

   Then: stored `maps_url`, else generated `https://www.google.com/maps/search/?api=1&query={lat},{lng}`, else `null`. The generated URL is never written to a column.

   `formattedReminderLocationLine()` calls this for its URL half, so `AppointmentReminderService` variable `5` inherits the precedence with no change to `buildReminderVariables()` at :791. The address-only and neither-set fallbacks already exist in that method and stay as they are.

7. **Service.** `TherapistLocationService::locationPayload()` at :146. This is the one place that must enforce the brief's rule that a parsed coordinate never overwrites a captured one. Concretely: if the incoming DTO carries `latitude` and `longitude`, they are written as given. Only when both are null does the service consult the parser against the incoming `mapsUrl` and write what it extracts. That ordering makes the rule structural rather than a comment.

8. **Interfaces and bindings.** Per the brief's mandatory-interface rule, and per the one existing precedent at `AppServiceProvider.php:60`: `app/Domains/Therapists/Interface/Services/ITherapistLocationService.php` and `app/Domains/Therapists/Interface/Support/IGoogleMapsUrlParser.php`, bound in `AppServiceProvider::register()`. See section 7 for why this is larger than it looks and what I recommend instead.

9. **Validation.** `TherapistLocationRules.php`. Add to both `locationRules()` and `previewLocationRules()`:

   ```php
   'formLocation.latitude'  => ['nullable', 'numeric', 'between:-90,90'],
   'formLocation.longitude' => ['nullable', 'numeric', 'between:-180,180'],
   ```

   Plus a `required_with` pair so one coordinate cannot be stored without the other. Extend `tests/Unit/Domains/Therapists/Requests/TherapistSettingsRulesTest.php` at the same time or it fails.

10. **Livewire trait.** `ManagesPhysioSettingsLocations.php`. Add the two keys to `$formLocation` (:30), `saveLocationFromClient()` (:97), the `UpsertTherapistLocationData` construction (:150), `resetLocationForm()` (:256), `locationRowsByIdForView()` (:312), and `locationValidationAttributes()` (:359). Keep the `?? ''` defaults so the existing feature tests that pass a short array still pass.

    Decision needed on `ManagesPhysioSettingsReminders.php:216`, the second write path. It builds a `TherapistLocationData` from scratch and would null out coordinates on every preview save. **Recommendation: pass the existing model's coordinates straight through there.** The preview tab edits address, phone and link only; it has no business clearing a captured pin.

11. **View layer.** Three files.

    - `physio-settings-locations-tab.blade.php`: add `latitude` and `longitude` to `locationDraft` (:14), `defaultLocationDraft()` (:43), `mapRowToLocationDraft()` (:52). Add `capturingLocation`, `captureState` and `captureError` to `x-data`, and a `captureCurrentLocation()` method.
    - `location-form-fields-alpine.blade.php`: the new "Map pin" section with both controls side by side and the confirm step.
    - New `public/js/shared/geolocate.js` exposing `window.theralinkCaptureCoordinates()`, returning a promise that always resolves, never rejects. Called with the `typeof window.x === 'function'` guard already used on :28 of the fields partial.

    Failure handling per brief item 7 falls out of this naturally: the helper resolves with a null result on `PERMISSION_DENIED`, on `window.isSecureContext === false`, on a missing `navigator.geolocation`, and on its own `timeout` option expiring. The Alpine flag is cleared in a `finally`, so the spinner cannot hang. Nothing touches `locationFormSubmitting`, so the form is never blocked and the link input stays live throughout.

12. **CSS.** Append to `public/css/filament/Physio/Pages/settings.css`, using the existing `.appt-location-` prefix. The two controls side by side want a `@container` query against the modal, matching the 18 raw queries already in the file. The `filemtime` cache-buster at `settings.blade.php:6` handles invalidation.

13. **Tests.** Eight cases across four files.

    - `tests/Unit/Domains/Therapists/Support/GoogleMapsUrlParserTest.php`: `@lat,lng`; `?q=lat,lng`; a malformed link returning an unparsed result with no exception; an out-of-bounds pair rejected.
    - `tests/Unit/Domains/Therapists/Support/MapsShortLinkResolverTest.php`: `Http::fake()` for a `maps.app.goo.gl` redirect resolving and then parsing; a timeout failing quietly; a non-allowlisted host refused without a request, asserted with `Http::assertNothingSent()`.
    - `tests/Unit/Domains/Therapists/Support/ClinicLocationLinkResolverTest.php`: link wins when both are set; coordinates used when only they are set; null when neither is.
    - `tests/Unit/Domains/Therapists/Services/TherapistLocationServiceTest.php`: extend. Captured coordinates survive a save that also carries a parseable link.
    - `tests/Feature/Filament/Physio/SettingsPageTest.php`: extend. `saveLocationFromClient` with coordinates in the draft persists them.
    - `tests/Feature/Domains/Appointments/AppointmentReminderTest.php`: extend. Variable `5` uses the stored link when both exist; uses the generated `?api=1&query=` URL when only coordinates exist; falls back to plain address text when neither exists.
    - `tests/Unit/Domains/Therapists/Requests/TherapistSettingsRulesTest.php`: extend for the new rule keys.

    Per the standing preference, these run scoped to the changed area during development and the full suite runs once at the end, twice, via `--exclude-testsuite=Browser`.

## 7. Things I found that contradict the brief

Seven. The first three change the approach.

**7.1. The modal is not a Filament form schema, so Phase 2 item 3 cannot be built as written.** The brief specifies "a small Alpine component wired into the Filament schema that ... writes both values through `$wire.set()` into hidden `TextInput` fields. The hidden inputs must stay present in the schema so Livewire binds them." None of that exists to wire into. There is no schema, no `TextInput`, and no `$wire.set()` call anywhere in the codebase. The modal body is deliberately inside `wire:ignore`, which means Livewire will not even re-render hidden inputs placed there. Following the brief literally would mean rebuilding the modal as a Filament schema, a much larger and riskier change than the feature warrants, and it would leave this one modal inconsistent with its sibling in the admin panel. **Recommendation: add `latitude` and `longitude` to the existing Alpine `locationDraft` and let them ride the existing single `saveLocationFromClient` call.** Same outcome, no new pattern, no rebuild. I have scoped item 11 this way and want it confirmed before implementation.

**7.2. The location variables are 5 and 6, not 4 and 5.** Variable `4` is the therapist's display name. Detailed in section 3, and corroborated by an existing audit. Phase 2 targets `5`. Low risk now that it is named, but a literal reading of the brief would have edited the wrong variable.

**7.3. "Sub-phase 2.5 wiring is in flight" does not match the repository.** The tree is clean, `play` is identical to `dev` in the relevant paths, the other four branches are stale, and no document describes a 2.5. Everything in the reminder location path is already wired and live. I have written section 3 to say exactly what is and is not there rather than guess at work I cannot see. If 2.5 lives somewhere I cannot reach, the overlap to check is `TherapistLocation.php:44` and `AppointmentReminderService.php:791-817`.

**7.4. "Interfaces are mandatory and ServiceProvider bindings are required" does not describe this slice.** `TherapistLocationService` and `TherapistLocationRepository` have no interfaces and no bindings. Across all of `app/Domains`, only four domains have an `Interface/` directory, and `Appointments` has exactly one file in it. The convention where it exists is `Domains/X/Interface/Services/IFoo`. Honouring the rule strictly means introducing `ITherapistLocationService` and updating the constructor injection in `AppointmentReminderService` plus roughly a dozen `app(TherapistLocationService::class)` call sites, which is a refactor of existing working code rather than part of this feature. **Recommendation: add interfaces for the two genuinely new classes, the parser and the resolver, where it costs nothing, and leave the existing service and repository alone unless you want the refactor in scope.** Item 8 is written to that shape. This is the one place I would rather have your call than pick a default.

**7.5. There is no Action in this slice, so "DTO, Action, Service, Repository and interface updated" has no Action to update.** Every other therapist mutation has one (`UpdateTherapistTimezoneAction` and 13 siblings), but locations go from the Livewire trait straight to the service. Adding `UpsertTherapistLocationAction` purely to satisfy the sentence would add a pass-through layer over `TherapistLocationService::upsert()`, which already is the orchestration step. **Recommendation: no new Action.** Flagging it rather than silently dropping it.

**7.6. Panel CSS is a dedicated page stylesheet, not a scoped `<style>` block.** The brief says "Filament panel CSS uses scoped `<style>` blocks with raw `@media`/`@container` queries and page-prefixed class names". The second half holds exactly: raw queries, `appt-location-` prefixes, no Tailwind responsive utilities. The first half does not. Settings CSS is `public/css/filament/Physio/Pages/settings.css`, 1,500-plus lines, `<link>`ed from `settings.blade.php:6`. Scoped `<style>` blocks do exist in this panel, but only in the four print views and `theme-bootstrap.blade.php`. Item 12 follows the stylesheet, which is what the page actually uses.

**7.7. Two write paths reach `maps_url`, not one.** The brief describes the Clinic location modal as though it were the only way in. `ManagesPhysioSettingsReminders::savePreviewLocationDetails()` at :189 is a second, independent path that calls `TherapistLocationService::update()` directly. Left alone, it will null out captured coordinates on every preview save, which would break brief item 3's guarantee that a therapist's captured pin is never clobbered. Covered in item 10.

One more thing, not a contradiction but worth stating. Brief item 4 says coordinates are never silently accepted and must go through a confirm step. The existing modal has no multi-step affordance and the submit button is driven by `editingLocationIdLocal`. The confirm step therefore has to be an in-place region inside the same form, revealed after capture, rather than a second modal. That is what item 11 assumes.

## 8. Open questions

Only two, both flagged above because the answer changes the work rather than a detail of it.

1. **Item 7.1, the modal shape.** Confirm the Alpine-draft approach, or confirm you want the modal rebuilt as a Filament schema.
2. **Item 7.4, interfaces.** Confirm interfaces for the two new classes only, or confirm you want `ITherapistLocationService` and the call-site refactor in Phase 2 scope.

Everything else I have resolved against existing conventions as instructed, and recorded the reasoning inline.

STOP. Phase 2 not started, awaiting approval.
