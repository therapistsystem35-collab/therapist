# Recon: Contact Us Phone Country Picker

Date: 2026-08-12

## Component location & type

- The `+961` flag dropdown is not a Filament-native form field class and not a third-party Filament phone plugin. It is a shared Blade + Alpine component used inside hand-built Filament page views.
- Main component: `resources/views/components/phone-country-input.blade.php`
  - Blade component name: `<x-phone-country-input>`
  - Uses `App\Domains\Patients\Support\PhoneCountryHelper::split()` and `::options()`.
  - Renders a visible local-number `<input type="tel">` plus a hidden E.164 `<input>` with `wire:model.live`.
- Shared dropdown component: `resources/views/components/flag-searchable-select.blade.php`
  - Blade component name: `<x-flag-searchable-select>`
  - Alpine data: `flagSearchableSelect(...)`
- Shared JavaScript: `public/js/shared/flag-searchable-select.js`
  - Registers Alpine data components: `flagSearchableSelect`, `phoneCountryInput`, and `nationalitySelect`.
  - Exposes `window.theralinkReadPhoneE164`.
- Shared CSS: `public/css/filament/shared/nationality-select.css`
  - Contains both `.flag-select*` and `.phone-country-input*` styles.
- Country data: `config/phone_countries.php`
- Country helper: `app/Domains/Patients/Support/PhoneCountryHelper.php`

Verdict on type: portable-ish Blade/Alpine, currently wrapped with Livewire assumptions and loaded through Filament panel assets. It is not a Filament field object and has no direct dependency on Filament form `$get` / `$set`.

## Add New Therapist wiring

- Add Therapist modal view: `resources/views/filament/admin/TherapistPage/AddTherapist.blade.php`
  - Field usage: `<x-phone-country-input id="at-phone" model="createData.phone" :value="$createData['phone'] ?? ''" class="tm-input ...">`
  - The form is not a Filament `Form` schema; it is custom Blade inside a Filament `Page`.
- Owning page class: `app/Filament/Admin/Pages/Therapist/Therapists.php`
  - Public state: `$createData['phone']`.
  - Submit path: `submitNewTherapist(array $data)`.
  - The page normalizes `createData.phone` with `PhoneE164Normalizer::format(...)` before validation.
  - Validation uses `App\Domains\Therapists\Support\TherapistValidationRules::createRules()`.
- Validation:
  - `createData.phone` is required, string, `PhoneNumberRules::validationRule()`, and unique via `UserCredentialGuard::uniquePhoneRule(...)`.
  - `PhoneNumberRules` enforces the shared E.164-like phone rule and a Lebanon-specific message/rule.
- DTO / service path:
  - `CreateTherapistDTO::fromArray()` carries `phone`.
  - `TherapistService::createTherapist()` normalizes again through `normalizePhoneOrFail()`.
  - `TherapistService::createTherapist()` writes the normalized phone to `users.phone`.
- Data model:
  - Stored as a single E.164-style string in `users.phone` (`database/migrations/0001_01_01_000000_create_users_table.php`), nullable unique, length 20.
  - Therapist profile data lives in `therapist_profiles` (`database/migrations/2026_04_29_000001_create_therapist_profiles_table.php`), but phone is not stored there.
  - No separate `country_code` / `dial_code` / `phone_local` therapist columns were found.
  - No intentional-typo columns from the provided list are involved.

DDD note: the UI combines dial code + local number in Alpine, while server normalization/validation is in shared support/domain-facing classes (`PhoneE164Normalizer`, `PhoneNumberRules`) and the therapist service. That is acceptable for presentation assembly plus server authority; the final persistence normalization is not only inline in the Livewire/Filament page.

## Dependency list

- PHP/config:
  - `config/phone_countries.php`
  - `App\Domains\Patients\Support\PhoneCountryHelper`
  - `App\Domains\Patients\Support\PhoneE164Normalizer`
  - `App\Domains\Patients\Support\PhoneNumberRules`
- JavaScript:
  - `public/js/shared/flag-searchable-select.js`
  - Requires Alpine to be present for `x-data`.
  - Uses Livewire only when syncing via `window.Livewire.find(...)`; without a Livewire root, that sync helper no-ops.
  - Listens for `livewire:morph.updated` to re-sync after Livewire DOM morphs.
- CSS:
  - `public/css/filament/shared/nationality-select.css`
  - Styles are globally named (`.flag-select`, `.phone-country-input`, etc.), not scoped to Filament or public contact.
- External assets:
  - Flag images load from `https://flagcdn.com/24x18/{iso}.png`.
  - CSP explicitly allows `https://flagcdn.com` in `config/csp.php`.
- Asset registration:
  - JS is registered in `resources/views/filament/shared/flag-searchable-select-scripts.blade.php`.
  - Admin panel loads that script via `app/Providers/Filament/AdminPanelProvider.php` `PanelsRenderHook::SCRIPTS_AFTER`.
  - Admin/Physio/Patient panel styles include `public/css/filament/shared/nationality-select.css` through their panel style Blade files.
  - The public Contact page currently does not load this shared picker JS/CSS.
- Package scan:
  - No `intl-tel-input`, `filament-phone-input`, `flag-icons`, or `world-countries` package dependency was found in `composer.json` or `package.json`.

## Contact Us current implementation

- Route/controller:
  - `routes/web.php`
    - `GET /contact` -> `ContactController@show`
    - `POST /contact` -> `ContactController@store`, with `ProtectContactForm` and `throttle:contact`
  - `app/Http/Controllers/PublicSite/ContactController.php`
- View:
  - `resources/views/public/contact.blade.php`
  - This is a public Blade page, not a Filament panel page.
  - No Livewire component was found for `/contact`; it is controller + Blade + normal POST.
- Current phone field:
  - Plain `<input id="contact-phone" type="tel" name="phone" maxlength="30" autocomplete="tel" inputmode="tel">`.
  - Hint says: "Optional. Include a country code if you expect a call back."
- Validation:
  - `app/Http/Requests/PublicSite/ContactSubmissionRequest.php`
  - `phone` is nullable, string, max 30, no control characters, and regex-limited to normal phone characters: `[0-9+().\-\s]{3,30}`.
  - The contact form does not normalize phone to compact E.164 before storage today.
- Storage:
  - `contact_submissions.phone` is a nullable string.
  - `ContactController@store` passes `phone: $validated['phone'] ?? null` into `ContactSubmissionData`.
  - `ContactSubmissionRepository` persists it as provided by validation/normalization.
- Contact form security:
  - Hidden `_contact_token` is rendered in the form.
  - Honeypot field `website` is rendered in the form.
  - `ProtectContactForm` verifies/consumes the token and rejects filled honeypot submissions with a neutral redirect.
  - POST route also uses `throttle:contact`.
  - No security changes were made.

## Compatibility verdict

Needs extraction / public-facing wrapper.

The existing picker cannot be dropped into `resources/views/public/contact.blade.php` as-is cleanly because `<x-phone-country-input>` always emits `wire:model.live`, assumes a Livewire model name, and the current `/contact` page is a normal controller-backed Blade form with no Livewire root. Its Alpine code can still populate a hidden normal `name="phone"` field if Alpine and the shared JS/CSS are loaded, but the component API and asset registration are panel-oriented today.

Styling conflict risk is moderate. The picker CSS uses global `.flag-select*` and `.phone-country-input*` selectors and panel-ish defaults: 8px radii, white backgrounds, 5.75rem trigger, 0.5rem dropdown radius. The Contact page uses scoped public styles under `body.tl-contact-page` / `.tl-contact-field`, 12px input radii, public color tokens, and its own focus/error states. Dropping the existing CSS onto the public page would likely render functionally but not visually native, and error/focus styling would need public scoping.

## Recommended approach

Create a small panel-agnostic wrapper/API for the existing Blade + Alpine picker so it can render either a Livewire-bound hidden input or a plain POST hidden input, then load a public-scoped copy/subset of the shared JS/CSS on `/contact`. Keep Contact Us security middleware and route handling unchanged.

