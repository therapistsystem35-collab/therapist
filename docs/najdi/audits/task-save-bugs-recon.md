# Silent save failures + phone display inconsistency — Phase 1 Recon

Date: 2026-07-25  
Mode: Phase 1 read-only — no application fixes, no schema changes, no commits.  
Scope: Physio Patient Profile sections (Activities, Clinical Note, Insurance & Referral) + phone capture/normalize/display across Admin, Physio, Patient panels.

---

## 0. Executive summary

| Finding | Verdict |
|---|---|
| Backend Action → Service → Repository path | **Works** when the DTO is populated (verified via Action execute + existing Livewire `->set()` referral test) |
| Toast vs persistence | Toast is **unconditional** after `persistProfileDetails()` — it does not prove rows changed |
| Why phones save but sibling text fields don’t | **Different client binding path**, not a separate backend path: phones use `data-lebanon-phone` → `$wire.set(..., live=true)`; text fields use deferred `wire:model="profileForm_*"` |
| Stale UI vs true DB miss | Evidence points to **true null/empty writes** (or failed encrypt write for long varchar values), not a missing `unset($this->patient)` — refresh-after-save already exists |
| Phone spacing inconsistency | **By design of current stack**: inputs show spaced mask; storage/normalizer strip to compact E.164; **view mode echoes raw DB** with no shared display formatter |
| `users.phone` storage | **Plain text** (not encrypted). Stored as compact E.164 (e.g. `+96181999222`) after normalizer / lebanon-phone sync |
| Encrypted `string(255)` landmine | Secondary: ciphertext overflows `varchar(255)` at plaintext **≥ ~32 chars** (Postgres throws; no toast). Explains why short E.164 phones always fit; does **not** alone explain short-text blank+toast |

**Stop gate:** awaiting go-ahead before Phase 2 fixes.

---

## 1. Shared save pipeline (all three broken sections)

All three sections live on one Filament page:

| Layer | Location |
|---|---|
| Blade | `resources/views/filament/physio/patients/profile.blade.php` |
| Livewire page | `app/Filament/Physio/Patients/Pages/PatientProfile.php` |
| Validation | `app/Domains/Patients/Requests/UpdatePhysioPatientProfileRequest.php` |
| DTO | `app/Domains/Patients/DTO/Patient/UpdatePatientProfileDetailsData.php` |
| Action | `app/Domains/Patients/Actions/Patient/UpdatePatientProfileDetailsAction.php` |
| Service | `app/Domains/Patients/Services/PatientService::updateProfileDetails()` |
| Repository | `app/Domains/Patients/Repositories/PatientRepository::updateProfileDetails()` → `$patient->update($attributes)` + `fresh(['user'])` |

### Common server sequence

```
wire:click saveX
  → syncArrayProfileFormFromPatientInfoProperties($patient)   // flat profileForm_* → $profileForm[]
  → validate(UpdatePhysioPatientProfileRequest::*Rules())    // keys are profileForm.<field>
  → persistProfileDetails($patient)
       → buildProfileDetailsDto() from $this->profileForm
       → preserveLockedUserIdentityInDto(...)                // identity from User row when skipUserIdentity
       → UpdatePatientProfileDetailsAction::execute(..., skipUserIdentity: true)
       → PatientService writes ALL profile columns listed in attributes array
       → refreshPatientDisplayState($updated)                // unset($this->patient); fillProfileFormFromPatient
  → notifySuccess('… saved.')                                // unconditional
  → (optional) dispatch('…-edit-close') / editingX = false
```

**Mass-assignment:** target columns are on `Patient::$fillable`. Not the primary bug.

**DTO:** readonly constructor; no silent field dropping. Missing optional args default to `null` — relevant only if the Livewire array never received the typed value.

**Important architectural detail:** every section save persists the **full** profile attribute set (activities + insurance + clinical + referral + demographics, etc.), not a partial patch. Empty Livewire props therefore risk **nulling unrelated columns** on any section save.

---

## 2. Section A — Activities

### UI binding

| Control | Binding | Save |
|---|---|---|
| Personal / Work / Devices textareas | deferred `wire:model="profileForm_activities_*"` inside Alpine `x-data="{ editing: false }"` + `x-show="editing"` | `wire:click="saveActivities"` |
| View mode | `$patient->activities_personal\|work\|devices` | — |

### Livewire method

`PatientProfile::saveActivities()` (≈1173–1193) → `activitiesRules()` → `persistProfileDetails()` → toast `"Activities saved."` → `activities-edit-close`.

### DB columns

`patients.activities_personal|work|devices` — `text`, **not encrypted**, on `$fillable`.

### Why toast can fire while UI shows `—`

1. Toast does not inspect update results.
2. If `profileForm_activities_*` are still `null`/empty at save time, DTO gets `null`, SQL writes null, `refreshPatientDisplayState` reloads nulls → blank view.
3. Backend path is fine when props are set (Action smoke via tinker wrote `"Personal acts"` etc. successfully).

### Phone contrast

No phone field in this card — failure here is **not** “phone path works, text path doesn’t” within the same card; it is the same deferred-`wire:model` pattern used by other broken text fields.

### Likely root cause (ranked)

1. **Primary (UI → Livewire):** deferred `wire:model` values not present in the Livewire updates payload when Save runs (Alpine `x-show` edit island and/or interference from live `$wire.set` morphs elsewhere on the page). Livewire feature tests use `->set()`, which **bypasses** this and would not catch it.
2. **Not:** missing `$fillable`, missing DTO fields, missing `unset($this->patient)` (refresh already implemented).
3. **Not:** encryption (columns are plaintext).

### Phase 2 verification

- Browser Network: Livewire commit for `saveActivities` — confirm whether `profileForm_activities_*` appear under `updates`.
- After save: `DB::table('patients')->where('id', …)->value('activities_personal')` (plaintext).
- Assert rendered HTML contains the new text without reload.

---

## 3. Section B — Clinical Note

### UI binding

| Control | Binding | Save |
|---|---|---|
| Textarea | deferred `wire:model="profileForm_clinical_note"` inside Livewire `@if ($this->editingNote)` | `wire:click="saveNote"` |
| View | `$patient->clinical_note ?: 'No clinical note yet.'` | — |

### Livewire method

`PatientProfile::saveNote()` (≈1212–1232) → `clinicalNoteRules()` → `persistProfileDetails()` → `editingNote = false` → toast `"Clinical note saved."`.

### DB column

`patients.clinical_note` — `text` + **`encrypted` cast**. Ciphertext fits (text column). Action smoke read/write OK for short notes.

### Why toast + still “No clinical note yet.”

Same as Activities: empty `profileForm_clinical_note` → null DTO → encrypted null write → refresh → empty view message. Toast still fires.

Edit mode uses **Livewire `@if`**, not Alpine `x-show` — so Alpine-only theories are incomplete; the common factor with Activities is still **deferred `wire:model` on `profileForm_*`** plus full-profile persist.

### Phase 2 verification

- Network payload for `saveNote` includes `profileForm_clinical_note`.
- Eloquent `$patient->fresh()->clinical_note` equals submitted text (cast decrypts).
- Raw DB column starts with Laravel encrypt payload (`eyJ…`), not plaintext.

---

## 4. Section C — Insurance & Referral / Referral & Clinical Intake

Two separate cards/methods; bug report toast `"Referral & diagnosis saved."` maps to referral; insurance toast is `"Insurance saved."`.

### 4.1 Insurance card

| Field | Input binding | Column | Encrypted? | Column type |
|---|---|---|---|---|
| Provider | deferred `wire:model="profileForm_insurance_provider"` | `insurance_provider` | yes | `string(255)` |
| Holder | deferred `wire:model="profileForm_insurance_holder_name"` | `insurance_holder_name` | yes | `string(255)` |
| Insurance tel. | `data-lebanon-phone` + `data-wire-model="profileForm_insurance_phone"` | `insurance_phone` | yes | `string(255)` |

Save: `saveInsurance()` → `insuranceRules()` → `persistProfileDetails()` → toast → `insurance-edit-close`.

Alpine edit island (`x-show="editing"`), same pattern as Activities.

### 4.2 Referral & Clinical Intake card

| Field | Binding | Column | Encrypted? |
|---|---|---|---|
| Referred by Dr. | deferred `wire:model="profileForm_reffered_by"` | `reffered_by` (**intentional typo column — do not rename**) | no |
| Date of referral | deferred `wire:model="profileForm_referred_date"` | `referred_date` | date cast |
| CC / PMH / FH / GHS / Diagnosis | deferred `wire:model="profileForm_{note,pmh,family_history,general_health_status,diagnosis}"` | matching columns | note/pmh/FH/GHS/diagnosis encrypted; text |

Save: `saveReferral()` → `referralRules()` → `persistProfileDetails()` → `editingReferral = false` → toast `"Referral & diagnosis saved."`.

Edit mode is Livewire `@if ($this->editingReferral)` (like Clinical Note).

Existing test **passes** when props are forced:

`tests/Feature/Filament/Physio/PatientProfilePageTest.php` → `it('saves referral and diagnosis from the profile page')` uses `->set('profileForm_reffered_by', …)->call('saveReferral')` and asserts DB.

### 4.3 Why Insurance Tel. is the one field that sticks

**Not a separate older backend path.** Same `saveInsurance` → same DTO keys → same `PatientService` attributes → same `update()`.

Difference is **client sync**:

| Path | Mechanism | Livewire `$set` live? |
|---|---|---|
| Insurance tel. | `public/js/shared/lebanon-phone-input.js` → `wire.set(prop, cleanE164)` | **Yes — `$wire.set` defaults `live = true`** (Livewire 3.8.2) |
| Provider / holder | deferred `wire:model` | Only on next commit; vulnerable if ephemeral never got the typed value / morph wiped DOM |

Additionally, E.164 phones are short (≈12 chars) so encrypted payload (~200 chars) **fits** `varchar(255)`. Provider/holder plaintext **≥ ~32 characters** produces ciphertext ≥ 256 chars → Postgres `SQLSTATE[22001] value too long for type character varying(255)` (verified via tinker). That path **throws** (no success toast). Short values like `NSSF` encrypt to ~200 chars and fit — so blank+toast for short provider text still points at empty Livewire props, not overflow.

`normalizeOptionalInternationalPhone()` is called for `phone` / `family_tel` / `work_phone` on contact/info saves — **`insurance_phone` is intentionally not normalized server-side** (client already sends compact E.164). Still persists because `wire.set` delivered it.

### 4.4 Family Tel. / Work Phone (working controls in other cards)

| Field | Binding | Normalize on save? | Encrypted? |
|---|---|---|---|
| Family tel. | lebanon-phone → `profileForm_family_tel` | yes (`savePatientContact` / `savePatientInfo`) | yes (`text`) |
| Work phone | lebanon-phone → `profileForm_work_phone` | yes (`savePatientInfo`) | **no** |

Same client `wire.set` advantage. Sibling deferred fields in those cards (emergency name/relation, profession, etc.) were not confirmed in the bug screenshots — Phase 2 should regression-test them; they share the deferred-`wire:model` risk.

---

## 5. Phone formatting inventory (Admin / Physio / Patient)

### 5.1 Capture (input)

Shared widget: `public/js/shared/lebanon-phone-input.js` via `resources/views/filament/shared/lebanon-phone-scripts.blade.php` (all three panel providers).

- **Display in input:** spaced mask `+961 XX XXX XXX`.
- **Value synced to Livewire:** compact E.164 `+961` + up to 8 subscriber digits (`toE164`), via `$wire.set(data-wire-model, clean)`.
- Comment in file: *“Display-only formatting; Livewire receives clean E.164”*.

### 5.2 Normalize / store

| Helper | Behavior |
|---|---|
| `PhoneE164Normalizer::format` / `formatOrBlank` | Strip non-digits via `PatientSearchService::normalizePhone`, re-prepend `+` → **always compact** |
| Physio profile | `normalizeOptionalInternationalPhone` for `phone`, `family_tel`, `work_phone` only |
| Admin / Patient portal creates & edits | Same normalizer patterns (see `docs/najdi/audits/task-phone-nationality-recon.md`) |

### 5.3 `users.phone` (confirmed)

- Column is **plain text** (User casts encrypt `address`, not `phone`).
- After widget/normalizer: stored **compact** (e.g. `+96181999222`), not spaced.
- Accessor `Patient::getPhoneAttribute()` returns `$this->user?->phone`.

### 5.4 Display (read-back) — where inconsistency is introduced

**No shared phone display presenter exists.** View mode almost everywhere echoes the raw column:

Examples:

- Physio profile view: `{{ $patient->phone }}`, `{{ $patient->family_tel }}`, `{{ $patient->work_phone }}`, `{{ $patient->insurance_phone }}`
- Physio patients list / appointments: raw `user->phone`
- Admin patients list / patient detail: raw phone
- Patient portal / exports / mail: raw phone

Therefore:

- After a lebanon-phone save → DB compact → **view shows compact**.
- Seed/legacy/manual spaced values → **view shows spaced**.
- Input mask still shows spaced while editing → looks like “sometimes spaced, sometimes not” across the product.

**Phase 2 recommendation (no storage change unless proven necessary):** add one shared support/presenter (e.g. `App\Domains\Patients\Support\PhoneDisplayFormatter`) that formats known Lebanon E.164 to `+961 XX XXX XXX` (passthrough for non-Lebanon), use it in all read-back Blade sites; keep storing compact E.164.

### 5.5 Phone input sites (for formatter + binding fixes)

Covered in phone/nationality recon; key Physio profile ones: portal phone, family tel, work phone, insurance tel, activation send phone. Admin: add-patient, patient detail, therapists. Patient portal: profile phone.

---

## 6. Candidates ruled in / out

| Candidate | Status |
|---|---|
| Toast without checking write | **In** — unconditional `notifySuccess` |
| Missing `$fillable` | **Out** for these fields |
| DTO silently dropping fields | **Out** (defaults null only if not passed / empty string → `emptyToNullString`) |
| Stale computed `$this->patient` without refresh | **Out as sole cause** — `refreshPatientDisplayState` already `unset`s + refills |
| Separate phone-only save service | **Out** — same Action/Service |
| Lebanon-phone `wire.set(live=true)` vs deferred `wire:model` | **In — strongest correlation** with “only phones stick” |
| Encrypted `varchar(255)` overflow (≥32 char plaintext) | **In as secondary landmine** for insurance provider/holder / emergency name; **Out** as sole explanation for short-value blank+toast; Activities/clinical_note use `text` |
| Intentional typo columns | Untouched (`reffered_by`, etc.) |

---

## 7. Test baseline (scoped)

Environment: `docker compose exec -T app php artisan test` (host PHP 8.3 cannot run app; container is 8.4).

| Suite | Result |
|---|---|
| `tests/Feature/Filament/Physio/PatientProfilePageTest.php` | **22 passed** (65 assertions) |
| `tests/Unit/Domains/Patients/Actions/Patient/UpdatePatientProfileDetailsActionTest.php` | **3 passed** (8 assertions) |
| Combined when test DB was healthy | **25 passed** |

Notes:

- **No** existing Feature coverage for `saveActivities`, `saveInsurance`, or `saveNote`.
- Referral save **is** covered via Livewire `->set()` (bypasses browser binding).
- `PatientEncryptionTest` / Batch1 runs hit intermittent `therapist_testing` migrate flakes (`name_metaphone` / missing `migrations` relation) in this environment — treat as infra noise, not this bug.
- Full-suite baseline from phone recon (2026-07-25): **33 failed, 3 skipped, 2330 passed** — not re-run here.

Phase 2 should add per-section tests: `set` props → save → assert DB → assert HTML; plus at least one browser/Livewire payload assertion or Dusk-style check if deferred binding remains suspect.

---

## 8. Phase 2 fix sketch (for approval — not implemented)

1. **Ensure section fields reach the server**
   - Prefer `wire:model.blur` (or `.live`) on all Patient Profile deferred `profileForm_*` editors; and/or
   - Change lebanon-phone `wire.set(prop, clean, false)` so phone typing does not live-commit/morph mid-edit; and/or
   - On Save, explicitly `$wire.set` / read DOM before call (Pattern A style).
2. **Prefer partial updates per section** (only keys for that card) so empty props cannot null other sections — still via DTO/Action, not page SQL.
3. **Re-fetch after save** — already present; keep + assert in tests.
4. **Encrypted string columns** — if casts remain, migrate `insurance_provider`, `insurance_holder_name`, `insurance_phone`, `emergency_contact_*` from `string` → `text` (flag before doing; schema change). Do **not** rename typo columns.
5. **Phone display:** shared `PhoneDisplayFormatter` for all read-back surfaces; keep compact E.164 in DB.
6. **Regression tests** per section with DB + rendered assertions; report exact pass/fail counts.

---

## 10. Phase 2 empirical verification (2026-07-25)

Browser Playwright probes against `physio@example.com` (session-cookie auth; Turnstile blocks `/login`):

| Probe | Result |
|---|---|
| Clinical Note `saveNote` | **Payload includes** `profileForm_clinical_note` with typed value; DB persisted; UI showed probe text |
| Activities `saveActivities` (Alpine `x-show`) | **Payload includes** all three flat `profileForm_activities_*` keys; DB + UI OK |
| Insurance with phone typing | Provider/holder already on server via prior ephemeral; `saveInsurance` updates diff may only show unrelated `profileForm_work_phone: ""` from morph re-bind |

**Falsified as sole cause:** “deferred `wire:model` never reaches the server” for current code under Playwright `fill()`.

**Confirmed footguns still fixed in Phase 2:**

1. **Full-profile persist** — diagnostic proved insurance/contact saves could null unrelated columns when flats were empty.
2. **Lebanon-phone `$wire.set(prop, clean)` live default** — after every morph, 15–20 `/livewire/update` storms setting `profileForm_work_phone: ""` / insurance phone; changed to `wire.set(prop, clean, false)`.
3. **Nested `$profileForm[]` vs flat `profileForm_*`** — persist now reads flats into section attribute maps; nested array kept only for `profileForm.*` validation keys.
4. **Encrypted `varchar(255)` overflow** — migrated listed columns to `text`.

Playwright `fill()` ≠ every human interaction path; Livewire `->set()` tests still cannot replace browser binding. Both limitations noted in `PatientProfileSectionSaveTest.php`.
