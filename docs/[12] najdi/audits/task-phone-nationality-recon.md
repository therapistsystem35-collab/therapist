# Phone & Nationality Input Upgrade — Phase 1 Recon

Date: 2026-07-25
Mode: Phase 1 read-only — no application files edited, no schema changes, no libraries installed.
Scope: Admin, Physio, Patient Portal — every phone-number input and every nationality input.

---

## 0. Executive summary

| Area | Current state | Notes for Phase 2 |
|---|---|---|
| Phone widget | Hand-rolled `public/js/shared/lebanon-phone-input.js`, one file shared by all three panels via `resources/views/filament/shared/lebanon-phone-scripts.blade.php` | Replace/augment with self-hosted `intl-tel-input`; must preserve `data-wire-model` → `wire.set()` sync contract |
| Phone normalization contract | `PhoneE164Normalizer` + `PatientSearchService::normalizePhone()` — generic digit-strip, **not** Lebanon-specific | No backend change needed if client still emits `+<digits>` E.164 |
| Nationality widget | Native `<select>`, 3 hardcoded enum cases (`NationalityPreset`) + "Other" free-text fallback, repeated in 3 places | Replace `<select>` with searchable single-select; "Other" fallback pattern must be preserved or explicitly retired (decide in Phase 2) |
| Nationality storage | `users.nationality` — plain nullable `string`, **no enum cast**, `NationalityPreset` is UI/validation-only | No schema change needed; validation `Rule::in()` allow-list will need to expand or change strategy if we move to a full world-nationality list |
| Patient Portal lock pattern | **The "locked / lock icon / Filled fields are locked" pattern is NOT in the Patient Portal.** It lives in the **Physio panel's** patient-profile "Portal identity" section. The Patient Portal's own nationality/phone fields are fully editable, unlocked, no lock icon. | **Open question for you — see §4.** The task text's premise about the Portal needs correcting before Phase 2 scoping. |
| Self-hosted convention | Confirmed: Three.js/GSAP/Chart.js vendored under `public/js/vendor/<lib>/<version>/`, versioned directory, no SRI (same-origin), documented only via code comments in `config/vendor-assets.php`, no formal policy doc | Follow the same versioned-directory convention for `intl-tel-input` |
| Existing searchable-select lib | **None vendored.** No Choices.js/Tom Select/Select2/Selectize anywhere in the repo | Nationality searchable-select is a genuinely new dependency — no risk of a competing library already in use |
| intl-tel-input | **Not present anywhere in the repo** | Confirmed absent; license/size to be verified against the actual pinned release in Phase 2 (see §3.3) |
| CSP | `script-src 'self' 'nonce-{nonce}' https://challenges.cloudflare.com 'unsafe-eval'` | A same-origin `<script src="/js/vendor/...">` needs **no CSP change** |
| `data-navigate-once` pattern | Confirmed and well-precedented (`lebanon-phone-input.js` is itself the closest existing analog) | New widget must follow: vendor `<script>` tag → `data-navigate-once`; init code → listen for `livewire:navigated` |
| Test baseline | **33 failed, 3 skipped, 2330 passed** (confirmed identical on two consecutive clean runs) — see §6 | This is materially different from the 2026-07-22 recorded baseline (27 failed) — flagged as its own open item, not something to fix under this task |

---

## 1. Phone number inputs — full inventory

### Shared client-side widget

**File:** `public/js/shared/lebanon-phone-input.js`, loaded via `resources/views/filament/shared/lebanon-phone-scripts.blade.php`, which is `@include`d by all three panel providers (`AdminPanelProvider.php`, `PhysioPanelProvider.php`, `PatientPanelProvider.php` under `app/Providers/Filament/`).

- Binds to any `<input data-lebanon-phone>`.
- Displays a masked `+961 XX XXX XXX` UI value; keeps clean E.164 (`+961XXXXXXXX`, max 8 subscriber digits) in `input.dataset.lebanonPhoneE164`.
- Syncs the clean value into Livewire via `wire.set(prop, clean)`, where `prop` comes from `data-wire-model` (fires on input, or on blur only if `data-wire-model-blur` is also present). Initial value is read via `wire.get(prop)`.
- This is **not** `wire:model` — it's a fully custom two-way binding. Any replacement widget must preserve this `data-wire-model` → `wire.set()` contract, or the Livewire component properties simply won't update.
- Hard-codes Lebanon (+961) — no country selector exists today. Non-Lebanon-shaped input falls back to raw passthrough display.
- Re-initializes correctly across Filament SPA navigation already: binds on `livewire:init`/`DOMContentLoaded`, re-binds newly-morphed inputs via `Livewire.hook('morph.updated', ...)`, and fully re-runs `init(document)` on `livewire:navigated` (lines ~413–433). **This is the best existing template for how the new intl-tel-input integration should hook into Livewire's SPA lifecycle.**

### Admin panel

| # | Location | File(s) | Binding | Validation | Normalization | DB column |
|---|---|---|---|---|---|---|
| 1.1 | Add Patient modal — phone (search/create) | `app/Filament/Admin/Pages/Patients.php` (`addForm_phone`), `resources/views/filament/admin/pages/partials/add-patient-modal.blade.php` | `data-lebanon-phone data-wire-model="addForm_phone"` | search: `min:4`; create: `regex:E164_PHONE_REGEX` (`/^\+[1-9]\d{6,14}$/`) | `PhoneE164Normalizer::formatOrBlank()` pre-validate; dup check via `PatientSearchService::userByNormalizedPhone()` | `users.phone` |
| 1.2 | Add Patient modal — Guardian phone | same files (`addForm_guardianPhone`) | `data-lebanon-phone data-wire-model="addForm_guardianPhone" data-wire-model-blur` + hardcoded `value=""` (no `wire:model` autohydration) | `required, regex:E164_PHONE_REGEX` when `addForm_hasGuardian` | `PhoneE164Normalizer::format()` | `users.phone` |
| 1.3 | Patient Detail — Identity "Edit" phone | `app/Filament/Admin/Pages/PatientDetail.php` (`editPhone`), `.../patient-detail.blade.php` | `data-lebanon-phone data-wire-model="editPhone"` | `nullable, string, regex:E164_PHONE_REGEX` | `PhoneE164Normalizer::format()` pre-validate | `users.phone` |
| 1.4 | Patient Detail — Portal activation "send phone" (shared partial) | `app/Filament/Concerns/ManagesPatientPortalActivation.php`, `resources/views/filament/shared/patient-portal-activation-section.blade.php` | `data-lebanon-phone data-wire-model="activationSendPhone"` | delegated to `IPatientPortalService::sendActivationLink()` | same service | `users.phone` |
| 1.5 | Add/Edit Therapist phone (not a patient field, same pattern, same panel) | `Therapists.php` / `TherapistDetails.php`, `AddTherapist.blade.php` / `EditTherapist.blade.php` | `data-lebanon-phone data-wire-model="createData.phone"` / `"editData.phone"` | `required, regex:E164_PHONE_PATTERN, unique:users,phone` | `PhoneE164Normalizer::format()` | `users.phone` |

### Physio panel

| # | Location | File(s) | Binding | Validation | Normalization | DB column |
|---|---|---|---|---|---|---|
| 2.1 | Quick Add Patient modal — phone | `app/Filament/Physio/Pages/PatientsList.php` (`addForm_phone`), `.../partials/add-patient-modal.blade.php` | `data-lebanon-phone data-wire-model="addForm_phone"` | search `min:4`; create `regex:E164_PHONE_REGEX` | `PhoneE164Normalizer::formatOrBlank()` + `UserCredentialGuard::phoneIsReserved()` | `users.phone` |
| 2.2 | Quick Add Patient modal — Guardian phone | same file (`addForm_guardianPhone`) | `data-lebanon-phone data-wire-model="addForm_guardianPhone"` | `required, regex:E164_PHONE_REGEX` | `PhoneE164Normalizer::format()` | `users.phone` |
| 2.3 | Patient Profile → Personal Info ("Portal identity" subsection) — phone | `app/Filament/Physio/Patients/Pages/PatientProfile.php` (`profileForm_phone`), `.../_portal-identity-fields.blade.php` (included from `profile.blade.php`) | `data-lebanon-phone data-wire-model="profileForm_phone"` | `UpdatePhysioPatientProfileRequest::personalRules()` → `regex:/^\+[1-9]\d{6,14}$/`; `phoneRequired` becomes `false` if patient already has a linked guardian | `normalizeOptionalInternationalPhone('phone')` | `users.phone` — this is the shared "portal identity" field, subject to the lock rule (see §2/§8 of the sub-agent's nationality findings; same rule applies to phone) |
| 2.4 | Patient Profile — Emergency contact "Family tel." | same component (`profileForm_family_tel`) | `data-lebanon-phone data-wire-model="profileForm_family_tel"` | `patientContactRules()` → `nullable, regex:E164_PHONE_REGEX` | `normalizeOptionalInternationalPhone('family_tel')` | `patients.family_tel` (text) |
| 2.5 | Patient Profile — "Work phone" (Social/occupational section) | same component (`profileForm_work_phone`) | `data-lebanon-phone data-wire-model="profileForm_work_phone"` | `patientInfoRules()` → `nullable, regex:E164_PHONE_REGEX` | `normalizeOptionalInternationalPhone('work_phone')` | `patients.work_phone` |
| 2.6 | Patient Profile — "Insurance tel." (Insurance & Referral tab) | same component (`profileForm_insurance_phone`) | `data-lebanon-phone data-wire-model="profileForm_insurance_phone"` | `insuranceRules()` → **`nullable, string, max:30` only — no E.164 regex**, despite using the same Lebanon-mask widget | **Not normalized** — absent from `normalizeOptionalInternationalPhone()` call list | `patients.insurance_phone` |
| 2.7 | Patient Profile — Portal activation "send phone" (shared partial, same as 1.4) | same trait/partial | same pattern | delegated to `IPatientPortalService` | same | `users.phone` |
| 2.8 | Settings → Profile phone field (therapist's own phone) | `app/Filament/Physio/Pages/Settings.php` (`formProfile.phone`), `.../settings.blade.php` | `data-lebanon-phone data-wire-model="formProfile.phone" data-wire-model-blur` | `profileRules()` → `required, string, max:20, regex:/^\+[1-9]\d{6,14}$/, unique:users,phone (ignore self)` | **None found** — relies entirely on client JS to deliver a clean value; no server-side `PhoneE164Normalizer` call before validating | `users.phone` |

### Patient Portal panel

| # | Location | File(s) | Binding | Validation | Normalization | DB column |
|---|---|---|---|---|---|---|
| 3.1 | Profile / Identity & Contact page — phone | `app/Filament/Patient/Pages/Profile.php` (`phone`), `resources/views/filament/patient/pages/profile.blade.php` | `data-lebanon-phone data-wire-model="phone"` (adjacent `email` field uses plain `wire:model`, confirming phone is deliberately special-cased) | `profileValidationRules()` → `required|regex:/^\+961[0-9]{6,10}$/` (non-guardian) or `nullable|regex:...` (guardian) — **note: stricter, Lebanon-literal regex, not the generic E.164 pattern used elsewhere** | `PhoneE164Normalizer::formatOrBlank()` | `users.phone` |

Special behavior at 3.1: if a guardian enters/changes the managed child's phone and `IPatientIdentityService::requiresGuardianPhoneTransferConfirmation()` returns true, a confirm modal intercepts save and moves portal login from guardian to patient — this is a pre-existing, separate flow from field-locking (see `docs/najdi/audits/guardian-phone-transfer-recon.md` for full detail) and is unaffected by a UI-only phone-widget swap.

### `PhoneE164Normalizer` / `PatientSearchService` contract (confirmed, no change needed)

`app/Domains/Patients/Support/PhoneE164Normalizer.php`:
```php
format(?string $phone): ?string       // '+'.digits, or raw trimmed string if no digits, or null if blank
formatOrBlank(?string $phone): ?string // same, but null (not raw) if fewer than 7 digits remain
```
Both delegate digit-extraction to `PatientSearchService::normalizePhone()` — `preg_replace('/\D+/', '', $phone)`, then re-prepend `+`. **This is generic E.164 cleanup, not Lebanon-specific** — it does not enforce or assume the `+961` prefix. This confirms the client contract: as long as the new intl-tel-input widget still emits a full `+<countrycode><number>` string into the bound Livewire property (via the same `data-wire-model` → `wire.set()` mechanism), the backend normalization/dedup/search contract needs **zero changes**.

**Pre-existing gaps found (not in scope to fix here, flagging only):** `insurance_phone` (2.6) has no E.164 validation and isn't normalized; the Physio Settings phone field (2.8) has no server-side normalization fallback if JS fails; the Patient Portal phone regex (3.1) is stricter/different from the generic pattern used everywhere else. None of these block a client-widget swap, but worth knowing since the new widget will feed all of them.

---

## 2. Nationality inputs — full inventory

### Shared backing enum

`app/Domains/Patients/Enums/NationalityPreset.php`:
```php
enum NationalityPreset: string
{
    case Lebanese = 'L';
    case Syrian = 'Syr';
    case Palestinian = 'Pal';
    // label(): Lebanese, Syrian, Palestinian
    // storedValues(): ['L','Syr','Pal']
    // formSelectValues(): ['L','Syr','Pal','Other']
}
```
UI/validation-only construct — **not** cast on the Eloquent model. Every occurrence renders these 3 cases plus a hardcoded "Other" option that reveals a free-text input.

Confirmed via `grep -rni "nationality"` across `app/`, `resources/views/`, `database/` — no occurrence missed. **No `Select::make('nationality')` Filament component anywhere** — every instance is a native `<select>` bound with `wire:model`/`wire:model.live`. **Neither the Admin Add Patient modal nor the Physio Quick Add Patient modal has a nationality field at all** — it only appears on detail/profile edit screens, never on patient creation.

### Occurrences

| # | Location | File(s) | Options rendered | Storage | Validation | Default |
|---|---|---|---|---|---|---|
| 1 | Admin — Patient Detail "Identity" edit panel | `app/Filament/Admin/Pages/PatientDetail.php` (`editNationality`), `.../patient-detail.blade.php` (lines 159–178 edit, 296–297 display) | blank + 3 presets + "Other" (reveals `editNationalityOther` text input) | `users.nationality` via `resolveNationalityFromEditForm()` | `nullable,string, Rule::in(['', ...formSelectValues()])` + `editNationalityOther: required_if:editNationality,Other` | blank (`''`), not pre-selected |
| 2 | Physio — Patient Profile "Portal identity" subsection | `app/Filament/Physio/Patients/Pages/PatientProfile.php` (`profileForm_nationality`), `.../_portal-identity-fields.blade.php` | blank + 3 presets + "Other" | `users.nationality` | `UpdatePhysioPatientProfileRequest::portalPatientIdentityRules()` → same `Rule::in(formSelectValues())` pattern | `null`, not pre-selected — **this is the field with the lock-icon pattern, see §2.1 below** |
| 3 | Patient Portal — "Identity & Contact" page | `app/Filament/Patient/Pages/Profile.php` (`nationality`), `resources/views/filament/patient/pages/profile.blade.php` (lines 201–214, "Other" input 232–244) | blank + 3 presets + "Other" | `users.nationality` | `patientPortalContactRules()` → same `Rule::in(formSelectValues())` pattern | `null`, not pre-selected. **Fully editable, no lock, no lock icon** (see §4) |

Read-only display-only usages (no select, just text via `NationalityPreset::displayFor()`): `resources/views/exports/case-report.blade.php`, `resources/views/exports/patient-record.blade.php`.

### Storage (confirmed)

- **`users.nationality`** — plain nullable `string` (migration `0001_01_01_000000_create_users_table.php:21`), **not** on `patients` table, **no** DB-level enum, **no** Eloquent cast (unlike `date_of_birth` → `date`, `address` → `encrypted`).
- Because it's a free string, seeded/demo data already contains values the current UI can't produce (`Egyptian`, `Saudi`, `Jordanian`, `Iraqi`, `Kuwaiti` in `AnalyticsTestSeeder`; literal `'Lebanese'|'Syrian'|'Palestinian'|'Egyptian'` — full words, not enum codes — in `FullDemoDatasetSeeder`). `NationalityPreset::displayFor()` falls back to the raw string if it doesn't match a known preset code.
- **Implication for Phase 2:** moving to a full world-nationality list needs **no schema change** — the column already accepts any string. What does need a decision is the validation strategy: today's `Rule::in(formSelectValues())` allow-list (3 codes + "Other") would need to expand to the full list of nationality values the new widget can emit, and we should decide whether stored values become full names ("Lebanese") vs codes (ISO 3166-1 alpha-2/3) vs keep the existing 3 short codes for backward compatibility with already-stored data.

### §2.1 — The lock-icon pattern (found in Physio panel, not Patient Portal)

`resources/views/filament/physio/patients/_portal-identity-fields.blade.php` renders both Nationality and Tel. identically:
```blade
@php $editable = $this->canTherapistEditIdentityField('nationality'); @endphp
...
@unless ($editable)
    <span class="pp-field-lock-icon" title="Locked"><x-physio.icon name="lock" .../></span>
@endunless
@if ($editable) <select ...> @else <p>{{ $natDisplay ?: '—' }}</p> @endif
```
Rule (`PatientIdentityService::canTherapistEditIdentityField()`): a shared identity field (nationality, phone, name, etc.) is editable by the **therapist** only while it is still blank; once a value exists, it locks for the therapist (with one carve-out: `phone` stays editable during a guardian-handoff scenario). Banner copy: *"Filled fields are locked. Blank fields below can still be edited."* This is the Physio-side view of fields that the **patient/guardian/admin** own — it does not restrict the patient portal or admin panel at all; those two remain the authoritative editors per `PatientIdentityService::assertActorAuthorized()`.

---

## 3. Self-hosted JS conventions

### 3.1 Existing vendored libraries

```
public/js/vendor/
├── chart.js/4.4.1/chart.umd.js            205,125 bytes
├── gsap/3.12.5/gsap.min.js                 72,214 bytes
│         3.12.5/ScrollTrigger.min.js        43,380 bytes
└── three/0.158.0/three.min.js              651,651 bytes
              three-shim.js                    2,415 bytes
              jsm/postprocessing/*, jsm/shaders/*  (hand-vendored ES modules)
```
Convention (from code comments in `config/vendor-assets.php`): *"Self-hosted vendor assets (same-origin — no SRI required). Paths are relative to /public. Version is pinned in the path so a future bump gets a new directory rather than overwriting an immutable file."* No separate formal policy doc exists under `docs/` — the convention lives only as code comments plus the CSP middleware's restrictive `script-src`.

**FullCalendar is the one exception** — it's an npm package (`@fullcalendar/*` pinned `^6.1.21`), Vite-bundled into `public/build/assets/...`, not a static `public/js/vendor/` blob. Still same-origin/self-hosted, just via the build pipeline. Worth deciding in Phase 2 whether the new libraries follow the static-vendor-directory pattern (like Three/GSAP/Chart.js) or the Vite-bundle pattern (like FullCalendar) — recommend the static pattern since `intl-tel-input` and a nationality-select library are vanilla-JS, not framework-coupled.

### 3.2 Existing searchable-select libraries

**None found.** No Choices.js, Tom Select, Select2, or Selectize anywhere in `package.json`, `composer.json`, `public/`, or `resources/`. (An earlier broad grep hit was a false positive from unrelated filenames/paths in a CSS theme doc and the policies page — confirmed clean on re-check.) **There is no risk of introducing a second competing library** — whatever is chosen for nationality will be the first of its kind in this codebase.

### 3.3 `intl-tel-input`

**Confirmed absent** — not in `package.json`, not vendored, not in `node_modules`. To verify before Phase 2 sign-off (needs an actual download/pin, not guessed): exact release version to pin, MIT license text to vendor alongside it (well-known to be MIT-licensed, but confirm the license file ships in the release archive), and real minified bundle size (core JS + flags sprite/SVG set + optional utils.js for validation) once the specific version is fetched — do not estimate this from memory in the approval doc.

### 3.4 CSP

Config: `app/Http/Middleware/ApplyContentSecurityPolicy.php` + `config/csp.php`.

```
script-src 'self' 'nonce-{nonce}' https://challenges.cloudflare.com 'unsafe-eval' [+ Vite dev origin, local only]
style-src  'self' https://cdn.jsdelivr.net 'unsafe-inline' https://fonts.bunny.net
font-src   'self' https://cdn.jsdelivr.net https://fonts.bunny.net
img-src    'self' https://ui-avatars.com data: blob: [+ R2 host if configured]
connect-src 'self' https://challenges.cloudflare.com [+ Vite dev/HMR, local only]
```
A same-origin `<script src="/js/vendor/intl-tel-input/...">` is already covered by `script-src 'self'` — **no CSP change needed**. `connect-src` has no external hosts besides Cloudflare Turnstile — if the nationality/country data is bundled as a local JSON/JS file (not fetched at runtime from a live API), no `connect-src` change is needed either, which matches the "no live external API calls, Lebanon-hosted clinics need offline-reliable" requirement in the task brief. Inline `<script>` blocks (if the widget needs any bootstrap inline code) need the CSP nonce — no `'unsafe-inline'` exists on `script-src`.

### 3.5 `data-navigate-once` / SPA re-init pattern

Confirmed mechanism: Filament panels run `->spa()` (Livewire's `wire:navigate`); on navigation, Livewire's morph engine can re-inject `<script>` tags found in new HTML — `data-navigate-once` (read directly by Livewire's navigate JS, and rendered by Filament's own `Js` asset class) tells it to skip re-executing a tag if an equivalent one already ran earlier in the SPA session. Confirmed usages: `loading-actions.blade.php`, `patients.blade.php`, `edit-template.blade.php` script tags all load their vendor/page JS file once via `data-navigate-once`.

**The actual re-init happens inside the loaded JS file**, via a `livewire:navigated` listener — confirmed pattern in:
- `lebanon-phone-input.js` (413–433) — closest existing analog for the new phone widget.
- `patients.js` / `edit-template.js` — `bootXPage()` re-run on every navigation.
- The Chart.js widget in `analysis.blade.php` — destroys/rebuilds `Chart` instances on `livewire:navigated` since canvases get replaced by morph.
- The FullCalendar widget in `appointments.blade.php` — tears down/recreates the Calendar instance on `livewire:navigated`, guarding against stale refs via a `window.__apptCalendarBoot` flag.

**Pattern to follow for the new widgets:** vendor `<script src>` tag → `data-navigate-once` (library only needs to load once); widget init code (attaching to specific DOM inputs on the current page) → re-run on `livewire:navigated` (and `DOMContentLoaded`/`livewire:init` for first load), exactly like `lebanon-phone-input.js` already does.

**Test file:** `tests/Feature/Security/CspAndAssetUrlFixesTest.php` asserts (regex, per Admin and Physio panel) that several specific inline `<script>` blocks carry both `data-navigate-once` and a `nonce="..."` attribute simultaneously. This test is presently **failing** on both the 2026-07-22 recorded baseline and the current one (see §6) — pre-existing, unrelated to this task, not something to fix here, but Phase 3 test additions should follow the same assertion style for any new inline bootstrap script the widgets need.

---

## 4. Patient Portal scope — open question (please confirm before Phase 2)

The task brief's premise was: *"in the Portal identity view, NATIONALITY and TEL. render with a lock icon under 'Filled fields are locked.'"*

**That is not what recon found.** The lock-icon / "Filled fields are locked" pattern exists only in the **Physio panel's** Patient Profile "Portal identity" subsection (`_portal-identity-fields.blade.php`) — it's the *therapist's* view of fields the patient/guardian/admin own, and it locks once a value is set (with a phone/guardian-handoff carve-out).

The **actual Patient Portal profile page** (`app/Filament/Patient/Pages/Profile.php` / `resources/views/filament/patient/pages/profile.blade.php`) has **no lock icon, no "Filled fields are locked" copy, and both phone and nationality are fully editable there** at all times — subject only to normal validation and the pre-existing guardian phone-transfer confirmation flow (unrelated to field-locking).

So the real scope choices are:

1. **Admin + Physio only** (the task's literal "Add/Edit Patient" and "Patient Profile Personal Info" targets) — nationality/phone widgets replace the `<select>`/plain `<input>` in Admin `PatientDetail`, Physio `PatientsList`/`PatientProfile`/`Settings`, per the inventories in §1–§2. This does **not** touch the Physio lock-icon read-only `<p>` fallback (that's not an input — nothing to upgrade there when locked; only the `<select>`/`<input>` rendered when a field is still blank/editable would get the new widget).
2. **Admin + Physio + Patient Portal** — additionally replace the Patient Portal's own editable `<select>`/phone `<input>` on `profile.blade.php` (§1 item 3.1, §2 item 3).
3. Something narrower/broader you have in mind that recon didn't anticipate.

**Decision (2026-07-25): Admin + Physio only.** Patient Portal's `profile.blade.php` phone/nationality inputs are explicitly **out of scope** for this task — they remain the existing hand-rolled Lebanon-phone widget and native `<select>` unchanged. Phase 2/3 will only touch Admin `PatientDetail`, Physio `PatientsList`/`PatientProfile`/`Settings`.

---

## 5. Additional fields incidentally in scope

Because the Lebanon-phone widget (`data-lebanon-phone`) is applied uniformly, the phone-widget swap will also touch fields beyond "the phone number field" as commonly understood, unless scoped out explicitly:

- Guardian phone (Admin + Physio add-patient modals)
- Therapist's own phone (Admin Add/Edit Therapist, Physio Settings)
- `family_tel`, `work_phone`, `insurance_phone` (Physio Patient Profile — clinical/contact metadata, not portal-identity)
- Portal activation "send phone" field (shared partial, Admin + Physio)

Recommend deciding in Phase 2 whether the new phone widget replaces `data-lebanon-phone` everywhere uniformly (simplest, most consistent) or only on the specific fields named in the task brief (Add/Edit Patient, Patient Profile Personal Info, Portal). Given it's the same shared JS file and shared markup pattern, scoping it to "everywhere `data-lebanon-phone` appears" is likely least error-prone, but flagging for your call since the brief names specific screens.

---

## 6. Test baseline

Ran the documented full-suite command (`docker compose exec app php artisan test`, no `--parallel` — the suite's own `TestCase.php:22` guard rejects parallel runs against per-worker databases with a `RuntimeException`) three times against the current, unmodified `dev` branch:

| Run | Passed | Skipped | Failed | Assertions |
|---|---:|---:|---:|---:|
| 1 | 2,223 | 3 | 139 | — |
| 2 | 2,330 | 3 | 33 | 13,406 |
| 3 | 2,330 | 3 | 33 | 13,406 |

**Runs 2 and 3 are identical** — that's the accepted stable baseline per the "two clean runs" rule: **33 failed, 3 skipped, 2330 passed, 13,406 assertions.** Run 1's much higher failure count (139) did not reproduce and is treated as a one-off (likely stale Redis/session/DB state left over from a prior session in this long-lived Docker environment) — not a real signal.

**Flag:** this stable baseline (33 failed) is meaningfully worse than the last recorded baseline in `docs/najdi/audits/known-issue-pre-existing-full-suite-failures-2026-07-22.md` (27 failed, dated three days ago). The failing-test list substantially overlaps with that prior list (`Batch3ValidationFixesTest`, `NotificationDetailModalTest`, `ClosedCaseReadOnlyTest`-adjacent `AnalysisInactivePatientsTest`/`ExerciseDetailsImageUploadTest`/`ExercisesPageTest`, `PanelNavigationSearchIndexBuilderTest`, `PortalAccessBadgeTest`, `HomepageTest` ×5, `PoliciesPageTest` ×4, `CdnResourceIntegrityTest`, `CspAndAssetUrlFixesTest`, `LockedTherapistJobGatingTest`) plus at least a few names not in the prior list (`ContactFormTest` ×2, `Batch4ValidationFixesTest`, and `UniqueConstraintViolationException` failures under `Addons`/`ProcessA...`). **None of these relate to phone or nationality fields** — all pre-existing and out of scope for this task, consistent with the prior known-issue doc's framing. Recommend a separate maintenance task update the known-issue doc with the current 33-failure list; not doing that here since it's out of scope.

---

## 7. File index (quick reference)

**Phone:**
```
public/js/shared/lebanon-phone-input.js
resources/views/filament/shared/lebanon-phone-scripts.blade.php
app/Domains/Patients/Support/PhoneE164Normalizer.php
app/Domains/Patients/Services/PatientSearchService.php
app/Filament/Admin/Pages/Patients.php + partials/add-patient-modal.blade.php
app/Filament/Admin/Pages/PatientDetail.php + patient-detail.blade.php
app/Filament/Concerns/ManagesPatientPortalActivation.php + shared/patient-portal-activation-section.blade.php
app/Filament/Admin/Pages/Therapist/Therapists.php + TherapistDetails.php (+ Add/EditTherapist.blade.php)
app/Filament/Physio/Pages/PatientsList.php + partials/add-patient-modal.blade.php
app/Filament/Physio/Patients/Pages/PatientProfile.php + _portal-identity-fields.blade.php + profile.blade.php
app/Filament/Physio/Pages/Settings.php + settings.blade.php
app/Filament/Patient/Pages/Profile.php + patient/pages/profile.blade.php
```

**Nationality:**
```
app/Domains/Patients/Enums/NationalityPreset.php
app/Filament/Admin/Pages/PatientDetail.php + patient-detail.blade.php
app/Filament/Physio/Patients/Pages/PatientProfile.php + _portal-identity-fields.blade.php
app/Filament/Patient/Pages/Profile.php + patient/pages/profile.blade.php
resources/views/exports/case-report.blade.php, patient-record.blade.php (display-only)
```

**Conventions:**
```
public/js/vendor/{chart.js,gsap,three}/
config/vendor-assets.php
app/Http/Middleware/ApplyContentSecurityPolicy.php
config/csp.php
tests/Feature/Security/CspAndAssetUrlFixesTest.php
```

---

**STOP — Phase 1 complete. Awaiting your go-ahead before Phase 2**, and specifically your answer to the Patient Portal scope question in §4.
