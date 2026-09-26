# Practice time zone searchable select recon

Date: 2026-09-12  
Scope: Replace the Practice time zone Settings field with a single searchable combobox matching the phone country picker pattern. UI and picker data only; storage and save flow unchanged.

---

## 1. Current timezone field (why it reads as two fields)

**Files**

| Layer | Location |
|-------|----------|
| Blade | `resources/views/filament/physio/pages/settings.blade.php` (Appointment tab, Practice time zone pane) |
| Inline Alpine | `window.theralinkTimezoneCombobox` in the same blade `@once` script block |
| Styles | `public/css/filament/Physio/Pages/settings.css` (`.tm-timezone-combobox*` rules) |
| Picker data | `App\Domains\Appointments\Support\TherapistTimezone::pickerOptions()` |
| Binding | Livewire `$wire.set('formTimezone', row.id)` on select; validation in `Settings::timezoneRules()` via `Rule::in(TherapistTimezone::identifiers())` |

**Why it looks like two stacked fields**

The current control is a custom combobox, not the shared flag picker:

1. A full width `tm-input` styled **button trigger** shows the selected label and a chevron.
2. When opened, a **separate** `tm-input` search box renders inside `.tm-timezone-combobox__search` above the scrollable list.

Visually this duplicates the form control chrome: two bordered inputs stacked in one field group. The phone country picker avoids that by using one `flag-select__trigger` button when closed, and only exposing the search input **inside** the floating panel (`flag-select__panel`), which reads as a single control.

**Data limitation**

`TherapistTimezone` still carries a hardcoded `ZONES` constant (~26 entries). `pickerOptions()`, `identifiers()`, and `isSupported()` all derive from that short list. The UI can only offer those zones regardless of combobox styling.

---

## 2. Phone flag picker pattern (reuse assessment)

**Files**

| Piece | Location |
|-------|----------|
| JS | `public/js/shared/flag-searchable-select.js` |
| Select UI | `resources/views/components/flag-searchable-select.blade.php` |
| Phone wrapper | `resources/views/components/phone-country-input.blade.php` |
| Nationality wrapper (same select, no dial) | `resources/views/components/nationality-select.blade.php` |
| Shared CSS | `public/css/filament/shared/nationality-select.css` (loaded globally on Physio via `resources/views/filament/physio/styles.blade.php`) |
| Script boot | `resources/views/filament/shared/flag-searchable-select-scripts.blade.php` via `PhysioPanelProvider` |

**Interaction today**

- Closed: one trigger button (`flag-select__trigger`) showing flag + label or dial code.
- Open: panel drops below trigger; search input is the first row inside the panel; options scroll beneath it.
- Filter: `filteredOptions` matches `name`, `label`, or `dial` substring (case insensitive).
- Select: `choose()` sets selection, closes panel, clears query, dispatches `flag-searchable-selected`.
- Escape closes via `@keydown.escape.window="open = false"`.
- Click outside closes via `@click.outside="open = false"`.
- **No arrow key navigation** in the current phone picker JS.

**Can we reuse the same JS file?**

The list/filter/open/close/choose loop in `flagSearchableSelect` is generic enough to share. The rest of `flag-searchable-select.js` is phone specific (E.164 composition, Lebanon trunk zero, static phone boot, nationality wire sync).

**Recommendation**

Extract a small shared `searchableSelect` core inside the same file (value key configurable, generic filter over `label` / `name` / `meta` / `searchText`). Keep `flagSearchableSelect` as a thin wrapper that:

- uses `iso` as the value key
- dispatches `flag-searchable-selected` for backward compatibility

Add `timezoneSearchableSelect` as another wrapper that:

- uses `id` (IANA string) as the value key
- dispatches `timezone-searchable-selected`

Do not fold timezone logic into `flagSearchableSelect` itself; the phone and nationality wrappers stay untouched.

---

## 3. Full country/timezone data source

**PHP timezone catalog**

Use `timezone_identifiers_list()` (same underlying data as `DateTimeZone::listIdentifiers()`). Exclude non country style zones where appropriate:

- `UTC`
- `Etc/*` fixed offset aliases
- `Antarctica/*` (optional; prior implementation excluded these)

**Country names**

`config/phone_countries.php` holds ~242 ISO country names and dial codes only. **No timezone data.**

For each IANA zone, map country via `DateTimeZone::getLocation()['country_code']` and resolve the display name through `config('phone_countries.{ISO}.name')`. This reuses the same country naming as the phone picker without inventing a second country list.

**City / search text**

Derive city from the IANA tail (`Asia/Beirut` → `Beirut`, `America/New_York` → `New York`) with a small alias map for awkward tails (`Asia/Kuwait` → `Kuwait City`, etc.).

Search haystack should include:

- country name
- city name
- full display label
- raw IANA string with underscores as spaces

So typing `Beirut`, `Lebanon`, or `Asia/Beirut` all match `Asia/Beirut`.

**Existing mapping elsewhere**

No dedicated country to IANA mapping table exists. Phone countries are ISO + dial only. The timezone picker must build labels at runtime from IANA + `phone_countries` names.

**Picker data vs backend logic**

Expanding `TherapistTimezone::identifiers()`, `pickerOptions()`, and `isSupported()` to the full PHP catalog is **picker data and validation allow list** only. It does not change:

- `Settings::saveTimezone()` flow
- `UpdateTherapistTimezoneAction`
- What is stored (`therapist_profiles.timezone` IANA string)
- Appointment timezone capture

Validation must accept any real IANA id the picker can emit, otherwise full list selection would fail server side.

---

## 4. UTC offset display

**Current helper**

`TherapistTimezone::gmtOffset($iana, $at)` already computes offset from `DateTimeZone::getOffset()` at a given instant. Format: `GMT+3`, `GMT-4`, `GMT+5:30`.

**DST**

Offsets must be computed at `Carbon::now()` (or explicit `$at`) when building picker labels, not hardcoded per zone. Example: `America/New_York` is `GMT-5` in January and `GMT-4` in July.

Display label format (confirmed): **`City, Country (GMT±offset)`** e.g. `Beirut, Lebanon (GMT+3)`.

The stored value remains the IANA id only.

---

## 5. Phase 2 implementation plan (approved in task)

1. Extend `TherapistTimezone` picker methods to full IANA catalog with live offsets and search friendly metadata (`comboboxOptions()` for JS).
2. Add shared `searchableSelect` + `timezoneSearchableSelect` in `flag-searchable-select.js`.
3. Add `x-timezone-searchable-select` and `x-practice-timezone-input` blade components mirroring nationality/phone wrappers.
4. Style via existing `flag-select` / `nationality-select` CSS (add `.timezone-select` full width trigger rules parallel to `.nationality-select`).
5. Replace custom `theralinkTimezoneCombobox` block in settings blade with the new component.
6. Remove obsolete `.tm-timezone-combobox*` CSS and inline Alpine from settings.
7. Update tests that assert curated list size or reject formerly unlisted zones (e.g. `Pacific/Auckland`).

**Out of scope**

Appointment clock display labels (EEST vs city names), reminder resolver changes, schema changes.
