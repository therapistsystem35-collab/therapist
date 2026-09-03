# Clinic Location Google Maps Link — Phase 1 Recon

**Date:** 2026-09-03  
**Status:** Recon only — no code changes, no commits  
**Stop gate:** Review required before Phase 2 implementation

---

## Executive summary

Clinic appointment reminders send Twilio variable `{{4}}` as a single location string built in `AppointmentReminderService::formatClinicLocationVariable()`. Today that string is the location **address**, falling back to **name**, then `'Clinic location'`. Phone is a separate slot `{{5}}`.

The feature adds nullable `therapist_locations.maps_url`, editable in the existing **Clinic location** modal, displayed on the **Appointment locations** list card, and **appended into the same `{{4}}` string** (address line, then URL on a new line) when present. No new Twilio template or variable key.

**Key recon finding for Reminder Preview:** Address and phone use Livewire `$wire.entangle('formPreviewLocation.*').live` on the preview card's Alpine root, but the mockup's **Location:** line binds only to `formPreviewLocation.address` — not the full formatted `{{4}}` payload. Phase 2 must entangle `maps_url` and add an Alpine formatter that mirrors `formatClinicLocationVariable()` so the preview matches what Twilio receives.

**Audit:** Location CRUD Actions/Services do **not** write audit logs today — Phase 2 must not add audit scope.

---

## 1. Database — `therapist_locations`

### 1.1 Migrations (confirmed)

| File | Purpose |
|---|---|
| `database/migrations/2026_08_30_000003_create_therapist_locations_table.php` | Creates table |
| `database/migrations/2026_08_30_000006_add_deleted_at_to_therapist_locations_table.php` | Soft deletes |

No other columns have been added since creation.

### 1.2 Current columns

From `2026_08_30_000003_create_therapist_locations_table.php`:

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `therapist_profile_id` | FK → `therapist_profiles` | cascade on delete |
| `name` | `string` (VARCHAR 255) | required |
| `address` | `text` | nullable — unbounded in PostgreSQL |
| `phone` | `string` (VARCHAR 255) | nullable |
| `is_default` | `boolean` | default `false` |
| `created_at` / `updated_at` | timestamps | |
| `deleted_at` | timestamp | from soft-delete migration |

Index: `therapist_locations_profile_default_idx` on `(therapist_profile_id, is_default)`.

### 1.3 Proposed column

```php
$table->string('maps_url', 2048)->nullable();
```

- **Validation max 2048** aligns with explicit VARCHAR width (Laravel default `string()` is 255 — too small for Google Maps URLs).
- **Empty/whitespace → null** via existing `TherapistLocationService::trimToNull()` pattern (extend `locationPayload()`).

---

## 2. Reminder send path — variable `{{4}}`

### 2.1 Assembly call site

```330:335:app/Domains/Appointments/Services/AppointmentReminderService.php
        $location = $this->resolveClinicLocation($appointment);

        $variables['4'] = $this->formatClinicLocationVariable($location);
        $variables['5'] = $this->formatClinicContactPhoneVariable($location, $appointment);

        return $variables;
```

Private appointments return only keys `'1'`–`'3'`; clinic adds `'4'` and `'5'`. **No change to keys or count.**

### 2.2 `resolveClinicLocation()` — exact body

```338:351:app/Domains/Appointments/Services/AppointmentReminderService.php
    private function resolveClinicLocation(AppointmentSchedule $appointment): ?TherapistLocation
    {
        if ($appointment->therapistLocation !== null) {
            return $appointment->therapistLocation;
        }

        $therapist = $appointment->therapist;

        if ($therapist === null) {
            return null;
        }

        return $this->therapistLocationService->defaultLocationForTherapistUser($therapist);
    }
```

- Uses appointment-linked `therapistLocation` when `therapist_location_id` is set.
- Otherwise falls back to therapist's **default** location via `ITherapistLocationService::defaultLocationForTherapistUser()`.
- Eager-loaded in `AppointmentReminderRepository::findForExecution()` as `therapistLocation` (full model — `maps_url` will be available automatically after migration).

### 2.3 `formatClinicLocationVariable()` — exact body (today)

```353:368:app/Domains/Appointments/Services/AppointmentReminderService.php
    private function formatClinicLocationVariable(?TherapistLocation $location): string
    {
        if ($location === null) {
            return 'Clinic location';
        }

        $address = trim((string) ($location->address ?? ''));

        if ($address !== '') {
            return $address;
        }

        $name = trim((string) $location->name);

        return $name !== '' ? $name : 'Clinic location';
    }
```

**Phase 2 change (single method, service layer):**

1. Build primary line: address if non-empty, else name, else empty.
2. If `maps_url` trimmed non-empty, append `"\n".$mapsUrl` to primary line when primary exists; if primary empty but URL exists, use URL alone.
3. If result still empty → `'Clinic location'`.

Example outputs:

| address | maps_url | `{{4}}` |
|---|---|---|
| `123 Hamra St` | `https://maps.google.com/...` | `"123 Hamra St\nhttps://maps.google.com/..."` |
| `123 Hamra St` | null | `"123 Hamra St"` (unchanged) |
| null | `https://maps.google.com/...` | `"https://maps.google.com/..."` |
| null | null | name or `'Clinic location'` (unchanged fallback chain) |

**Recommendation:** Extract formatting to a package-private or `TherapistLocation` model helper (e.g. `formattedReminderLocationLine(): string`) callable from both service and tests — keeps DDD boundary clear and lets preview mirror without duplicating rules in Livewire.

### 2.4 Existing tests (regression baseline)

`tests/Feature/Domains/Appointments/AppointmentReminderTest.php`:

| Test | Current `variables['4']` assertion |
|---|---|
| Default location fallback | `'123 Hamra Street, Beirut'` |
| Linked location | `'456 Verdun Ave'` |
| No location / no address | `'Clinic location'` |

Phase 2 adds: maps_url set → `{{4}}` contains address + URL; maps_url null → existing assertions unchanged.

---

## 3. Location CRUD — DTO, Actions, Service

### 3.1 DTO

`app/Domains/Therapists/DTO/TherapistLocationData.php`:

```php
readonly class TherapistLocationData
{
    public function __construct(
        public string $name,
        public ?string $address,
        public ?string $phone,
        public bool $isDefault,
    ) {}
}
```

Phase 2 adds `public ?string $mapsUrl`.

### 3.2 Actions (thin — delegate to service)

| Action | File |
|---|---|
| Create | `app/Domains/Therapists/Actions/CreateTherapistLocationAction.php` |
| Update | `app/Domains/Therapists/Actions/UpdateTherapistLocationAction.php` |
| Delete | `app/Domains/Therapists/Actions/DeleteTherapistLocationAction.php` |
| Set default | `app/Domains/Therapists/Actions/SetDefaultTherapistLocationAction.php` |

Create/Update re-wrap DTO with trimmed `name` only; persistence normalization lives in `TherapistLocationService::locationPayload()`.

### 3.3 Service payload (persistence normalization)

```109:116:app/Domains/Therapists/Services/TherapistLocationService.php
    private function locationPayload(TherapistLocationData $data): array
    {
        return [
            'name' => trim($data->name),
            'address' => $this->trimToNull($data->address),
            'phone' => $this->trimToNull($data->phone),
        ];
    }
```

Phase 2 adds `'maps_url' => $this->trimToNull($data->mapsUrl)`.

### 3.4 Repository

`app/Domains/Therapists/Repositories/TherapistLocationRepository.php` — generic `create()` / `update()` with spread `$data`; no field-specific logic. No interface method changes required unless project convention demands it (current pattern accepts array payload from service).

### 3.5 Model

`app/Domains/Therapists/Models/TherapistLocation.php` — `$fillable`: `therapist_profile_id`, `name`, `address`, `phone`, `is_default`. Uses `SoftDeletes`.

### 3.6 Audit

**No** `IAuditLogService` usage in Create/Update/Delete/SetDefault location Actions or `TherapistLocationService`. Match existing behavior — do not add location audit events in Phase 2.

---

## 4. Settings UI — save path

### 4.1 Page class

`app/Filament/Physio/Pages/Settings.php`

| Concern | Detail |
|---|---|
| Livewire form (server validation) | `$formLocation` — `name`, `address`, `phone`, `is_default` |
| Alpine modal draft | `locationDraft` in page root `x-data` (client-side until submit) |
| Preview sync | `$formPreviewLocation` — `address`, `phone` only |
| Validation | `locationRules()` — name max 120; address max 500; phone max 40 |

### 4.2 Save chain (Clinic Location modal)

```
Alpine submitLocationForm()
  → $wire.saveLocationFromClient(editingLocationIdLocal, locationDraft)
    → maps clientLocation into $formLocation
    → saveLocation(CreateTherapistLocationAction, UpdateTherapistLocationAction)
      → validate locationRules()
      → new TherapistLocationData(...)
      → createAction / updateAction → TherapistLocationService
```

Relevant excerpts:

```424:438:app/Filament/Physio/Pages/Settings.php
    public function saveLocationFromClient(?int $locationId, array $clientLocation): void
    {
        ...
        $this->formLocation = [
            'name' => trim((string) ($clientLocation['name'] ?? '')),
            'address' => (string) ($clientLocation['address'] ?? ''),
            'phone' => (string) ($clientLocation['phone'] ?? ''),
            'is_default' => (bool) ($clientLocation['is_default'] ?? false),
        ];
        ...
        $this->saveLocation(...);
    }
```

```462:467:app/Filament/Physio/Pages/Settings.php
        $data = new TherapistLocationData(
            name: (string) $this->formLocation['name'],
            address: $this->formLocation['address'] !== '' ? (string) $this->formLocation['address'] : null,
            phone: $this->formLocation['phone'] !== '' ? (string) $this->formLocation['phone'] : null,
            isDefault: (bool) $this->formLocation['is_default'],
        );
```

**Note:** `savePreviewLocationDetails()` also calls `UpdateTherapistLocationAction` with address/phone only (no maps_url). Maps link is saved via modal CRUD only — correct per scope.

### 4.3 Modal Blade

| File | Role |
|---|---|
| `resources/views/filament/physio/pages/partials/location-form-modal.blade.php` | Modal shell, submit via Alpine |
| `resources/views/filament/physio/pages/partials/location-form-fields-alpine.blade.php` | Field markup (`x-model="locationDraft.*"`) |

Current field order: **Name** → **Phone** → **Address** (textarea) → default toggle.

**Phase 2 UI:** Add **"Google Maps link"** input under **Address** in `location-form-fields-alpine.blade.php` (`type="url"`, `x-model="locationDraft.maps_url"`, maxlength 2048).

Also update Alpine helpers in `settings.blade.php`:

- `locationDraft` default: add `maps_url: ''`
- `defaultLocationDraft()` / `mapRowToLocationDraft()`: include `maps_url`
- `locationRowsById` payload in `getViewData()`: include `maps_url` for edit modal prefill

### 4.4 Appointment Locations list card

`resources/views/filament/physio/pages/settings.blade.php` lines 625–634:

```html
<dl class="appt-location-meta">
    <div>
        <dt>Address</dt>
        <dd>{{ $location->address ?: 'No address set' }}</dd>
    </div>
    <div>
        <dt>Phone</dt>
        <dd>{{ $location->phone ?: 'No phone set' }}</dd>
    </div>
</dl>
```

**Phase 2:** Add third row when `$location->maps_url` is set — label e.g. **Maps**, value as `<a href="..." target="_blank" rel="noopener noreferrer">` (consistent clickable pattern with existing meta display).

### 4.5 Validation rules (Settings.php)

Extend `locationRules()`:

```php
'formLocation.maps_url' => ['nullable', 'url', 'max:2048'],
```

Validation attribute label: `'formLocation.maps_url' => 'Google Maps link'`.

---

## 5. Reminder Preview — live mockup wiring

### 5.1 Alpine root (preview card)

```673:683:resources/views/filament/physio/pages/settings.blade.php
                    x-data="{
                        template: 'clinic',
                        location: $wire.entangle('formPreviewLocation.address').live,
                        phone: $wire.entangle('formPreviewLocation.phone').live,
                        therapistName: $wire.entangle('formReminderDisplayName').live,
                        value(value) {
                            const normalized = String(value || '').trim();
                            return normalized === '' ? 'x' : normalized;
                        },
                    }"
```

| Property | Livewire backing | Mockup usage |
|---|---|---|
| `location` | `formPreviewLocation.address` | **Location:** line (`x-text="value(location)"`) |
| `phone` | `formPreviewLocation.phone` | Call lines (`x-text="value(phone)"`) |
| `therapistName` | `formReminderDisplayName` | "with …" lines |

**Pattern:** Parent Alpine scope on `.appt-preview-card`; child `appointment-reminder-preview.blade.php` uses `x-text` against parent scope (no component props for these values).

### 5.2 Preview sync on location switch

```949:967:app/Filament/Physio/Pages/Settings.php
    private function syncPreviewLocationFormFromSelected(): void
    {
        ...
        $this->formPreviewLocation = [
            'address' => (string) ($location->address ?? ''),
            'phone' => (string) ($location->phone ?? ''),
        ];
    }
```

Triggered by `wire:model.live="previewLocationId"` → `Settings::updated('previewLocationId')`.

### 5.3 Mockup component

`resources/views/components/appointment-reminder-preview.blade.php` — clinic bubble:

```29:29:resources/views/components/appointment-reminder-preview.blade.php
                            <p>Location: <span x-text="value(location)"></span></p>
```

(Same on RTL line 36.)

### 5.4 Phase 2 preview approach (recommended)

Because `{{4}}` is **address + optional newline + URL**, not address alone:

1. Add `maps_url` to `$formPreviewLocation` and `syncPreviewLocationFormFromSelected()`.
2. Entangle: `mapsUrl: $wire.entangle('formPreviewLocation.maps_url').live`.
3. Add Alpine `formattedLocation()` mirroring service helper (or call shared JS — prefer mirroring server helper in PHP + Alpine duplicate kept minimal via same rules documented in one model method tested in PHP).
4. Change mockup to `x-text="value(formattedLocation())"` where `formattedLocation()` joins address + maps_url with `\n` per service rules.

**Gap today:** After modal save, `saveLocation()` calls `refreshTherapistProfileRelations()` but **not** `syncPreviewLocationFormFromSelected()` — preview may stay stale until location dropdown changes. Phase 2 should call sync after location save (small UX fix, in scope for maps link visibility).

---

## 6. Phase 2 file scope (confirmed)

### 6.1 Must touch

| File | Change |
|---|---|
| `database/migrations/*_add_maps_url_to_therapist_locations_table.php` | **New** |
| `app/Domains/Therapists/Models/TherapistLocation.php` | `$fillable`; optional `formattedReminderLocationLine(): string` |
| `app/Domains/Therapists/DTO/TherapistLocationData.php` | Add `mapsUrl` |
| `app/Domains/Therapists/Services/TherapistLocationService.php` | `locationPayload()` + trimToNull |
| `app/Domains/Therapists/Actions/CreateTherapistLocationAction.php` | Pass through `mapsUrl` in DTO re-wrap |
| `app/Domains/Therapists/Actions/UpdateTherapistLocationAction.php` | Same |
| `app/Domains/Appointments/Services/AppointmentReminderService.php` | `formatClinicLocationVariable()` uses shared formatting |
| `app/Filament/Physio/Pages/Settings.php` | `$formLocation`, `$formPreviewLocation`, rules, save/sync/locationRowsById |
| `resources/views/filament/physio/pages/partials/location-form-fields-alpine.blade.php` | Maps URL field |
| `resources/views/filament/physio/pages/settings.blade.php` | Alpine draft + list card + preview entangle/formatter |
| `resources/views/components/appointment-reminder-preview.blade.php` | Use formatted location line |
| `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` | New + regression cases for `{{4}}` |

### 6.2 Optional / small UX

| File | Change |
|---|---|
| `tests/Feature/Filament/Physio/SettingsPageTest.php` | Modal save + list card link |
| `database/factories/TherapistProfileFactory.php` | `withDefaultLocation()` could include sample maps_url (not required) |

### 6.3 Must not touch

- Twilio Content Template SIDs or variable keys/order
- `formatClinicContactPhoneVariable()` / `{{5}}`
- Audit log wiring for locations

---

## 7. Verification plan (Phase 2)

### 7.1 Pest — `AppointmentReminderTest`

1. **Regression:** clinic reminder, maps_url null → `variables['4']` unchanged (e.g. `'123 Hamra Street, Beirut'`).
2. **New:** location with address + maps_url → `variables['4']` equals `"{$address}\n{$mapsUrl}"`.
3. **Edge (optional):** maps_url only, no address → `variables['4']` equals URL string.

### 7.2 Manual

1. Settings → Appointment → Add/Edit location with Google Maps link.
2. Location list card shows clickable Maps link.
3. Reminder Preview **Location:** line updates when switching preview location (and after modal save if sync fix applied).
4. Queued/real reminder payload: URL appears inside `{{4}}` only, not `{{5}}`.

### 7.3 Full suite

Two consecutive identical full Pest runs with exact counts before baseline acceptance.

---

**STOP — Phase 1 complete. Awaiting review before Phase 2 implementation.**
