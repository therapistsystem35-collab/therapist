# Add Patient bug — Physio dashboard (Phase 1 recon)

**Date:** Saturday, September 12, 2026  
**Scope:** Read-only investigation — `/physio-dashboard/patients` → Add Patient modal → **+ Create patient**  
**Symptom (reported):** Button stuck on “Creating…”, no inline modal error; Filament toast “Error while loading page / There was an error while attempting to load this page…” (sometimes doubled); patient not created.

---

## Executive summary

| Item | Finding |
| --- | --- |
| **Root cause** | Fatal PHP `Error` in `PhoneNumberRules::isValid()` — static method calls `$this->digitsForValidation()` (line 40). Introduced in commit `70786d82` (2026-09-11). |
| **When it fires** | Any create path that runs Laravel validation using `PhoneNumberRules::validationRule()` (closure calls `self::isValid()`), including **+ Create patient** and **Create new patient** after search. |
| **Why Search can still work** | `searchPatient()` validates phone with `nullable|string|min:4` only — it does **not** call `PhoneNumberRules::isValid()`. |
| **“Error while loading page” toast** | Filament panel SPA hook on failed Livewire HTTP responses (typically **500**), not application copy. |
| **Patient not in list** | Create transaction never completes; DB row is not inserted. |
| **Duplicate phone / encrypted `address`** | Ruled out as primary cause for this failure mode (server dies before persistence). |

**Phase 2 fix (minimal):** In `app/Domains/Patients/Support/PhoneNumberRules.php:40`, change `$this->digitsForValidation($trimmed)` → `self::digitsForValidation($trimmed)`. Re-run `PhoneNumberRulesTest` and `PatientsListPageTest` create paths in Docker.

---

## 1. UI entry points — page, modal, buttons

### Filament page (Physio panel)

| Role | Class / route |
| --- | --- |
| Page | `App\Filament\Physio\Pages\PatientsList` |
| Panel path | `physio-dashboard` (`PhysioPanelProvider`) |
| Slug | `patients` → **`/physio-dashboard/patients`** |
| View | `resources/views/filament/physio/pages/patients.blade.php` |
| Modal partial | `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php` |

Alpine page controller: `window.physioPatientsListPage()` in `patients.blade.php` (submit helpers, draft persistence, busy flags).

### Modal buttons in `searchState === 'idle'`

| Button | Client handler | Livewire method | Purpose |
| --- | --- | --- | --- |
| **Cancel** | `addPatientDraftCancel($wire)` | (draft helper + close) | Close without create |
| **+ Create patient** | `submitCreatePatientDirectly()` → `$wire.createPatientDirectly(collectAddPatientFormPayload())` | `PatientsList::createPatientDirectly()` | Skip search; create new user + patient for current therapist |
| **Search** | `submitPatientSearch()` → `$wire.searchPatient(collectAddPatientFormPayload())` | `PatientsList::searchPatient()` | System-wide patient-user search; sets `searchState` to `idle` / `results` / `toomany` / `notfound` |

After **Search** returns `notfound`, footer switches to **Create new patient** → `submitCreatePatient()` → `createNewPatient()` (same validation/create stack as direct create, plus `searchState === 'notfound'` guard).

**References:**

- Footer buttons: `add-patient-modal.blade.php` ~542–595  
- Alpine wiring: `patients.blade.php` ~127–143  
- Server methods: `PatientsList.php` ~834–908 (`searchPatient`), ~1006–1091 (`createNewPatient`), ~1093–1165 (`createPatientDirectly`)

### Shared modal / state

One modal hosts **search + direct create + link existing + not-found create**. Shared Livewire properties: `addForm_*`, `searchState`, `searchResults`. This sharing is **by design** (typed once, branch by `searchState`); it is **not** the cause of the 500. The failure is in shared **phone validation** used only on create paths, not on search.

### `wire:ignore` on the form fieldset

The modal wraps inputs in `<fieldset wire:ignore …>` (`add-patient-modal.blade.php` ~29–35). Livewire morph does not refresh that DOM, so **inline `@error` messages may not appear** even when validation fails normally. That amplifies the “no error in the modal” report but is secondary to the current **500** (which prevents a successful validation response altogether).

---

## 2. Create path trace (direct create)

```
submitCreatePatientDirectly()  [Alpine + collectAddPatientFormPayload()]
  → PatientsList::createPatientDirectly(?array $formPayload)
      → authorize('create', Patient::class)
      → hydrateAddPatientFormFromPayload($formPayload)
      → syncGuardianFieldsWithCheckbox()
      → normalizeAddFormPhonesForValidation()
      → checkPhoneDuplicate(forDirectCreate: true)  [may addError + return]
      → validateAddPatientCreation()
            → $this->validate(... PhoneNumberRules::required|optional ...)
            → validationRule() closure → PhoneNumberRules::isValid()  ★ FATAL HERE
      → CreatePatientAction::execute(CreatePatientData, therapistId, null)
            → validatePhones() [same rules — would also hit isValid()]
            → PatientService::createForTherapist()
                  → PatientRepository::createPatientUser() / createPatientRecord()
      → Cache::forget(PATIENT_USER_LIST_KEY)
      → closeAddModal() + success Notification + redirect PatientProfile
```

**Action:** `app/Domains/Patients/Actions/Patient/CreatePatientAction.php`  
**Service:** `app/Domains/Patients/Services/PatientService.php` (`createForTherapist`, ~50–277)  
**Repository:** `app/Domains/Patients/Repositories/PatientRepository.php` (`createPatientUser` ~646–717, `createPatientRecord` ~719–742)

### Exception handling on the page (not silent for expected domain errors)

`createPatientDirectly()` catches `PatientPracticeSettingRequiredException`, `PatientContactRequiredException`, `PatientLimitExceededException`, and maps some `RuntimeException` messages via `mapCreatePatientRuntimeException()`. Unmapped exceptions **rethrow** (~1142–1147) → global handler → **500** + LogBull.

`validateAddPatientCreation()` catches `ValidationException` only to send a Filament “Could not create patient” toast, then **rethrows** (~1236–1247) so Livewire keeps field errors — but that path is never reached when `isValid()` throws `Error` instead of returning.

There is **no** empty `catch` that would swallow the current failure; the client sees a generic Filament failure toast instead.

---

## 3. “Error while loading page” notification

**Not defined in app code.** Source:

| Layer | Location |
| --- | --- |
| Copy | `vendor/filament/filament/resources/lang/en/error-notifications.php` — keys `title` / `body` |
| Registration | `vendor/filament/filament/src/Panel/Concerns/HasErrorNotifications.php` (~79–84) — default `''` status bucket |
| Client trigger | `vendor/filament/filament/resources/js/error-notifications.js` |

Mechanism: on `livewire:init`, `Livewire.hook('request', …)` `fail` callback runs when the Livewire update HTTP response is **not OK**. Filament calls `preventDefault()` and sends a **danger** `FilamentNotification` with the translated title/body (~34–38).

Physio panel uses `->spa()` (`PhysioPanelProvider.php` ~137), so failed updates surface through this hook rather than a full page error view.

**Typical status for this bug:** **500** from uncaught `Error: Using $this when not in object context`.

**Double toast:** Plausible if two Livewire requests fail in quick succession (e.g. double activation before `tlRunWire` sets `createPatientDirectlySubmitting`, or a follow-up request). Each failed request can emit one Filament error notification. Not investigated exhaustively in Phase 1.

---

## 4. Ruled-out / secondary hypotheses

| Hypothesis | Assessment |
| --- | --- |
| Validation (phone format, duplicate `96199999999`) | Duplicate handling returns early with `addError` + **200** response (`checkPhoneDuplicate`, ~1167–1226). Invalid format would normally be `ValidationException` (422-style Livewire handling), not this generic 500. |
| DB unique constraint / encrypted column on create | `createPatientUser` / `User` casts do not touch `address` on create. Failure occurs **before** `CreatePatientAction::execute()` completes validation. User #29-style corrupt `address` affects **profile load**, not this create step. |
| Request timeout | Local reproduction fails in ~2.5s with immediate `Error`, not timeout. |
| Swallowed exception in create path | No; unmapped throwables propagate. |

---

## 5. LogBull / Laravel logs

### Local Docker (recon run)

- **Repro command:**  
  `docker compose exec app php artisan test --filter='creates a patient directly without date of birth'`  
- **Result:** `Error: Using $this when not in object context` at `PhoneNumberRules.php:40`, stack via `PatientsList.php:1431` (`clearContactDetailsRequiredErrorWhenPhoneValid` → `isValid`) and via `validationRule()` during `createPatientDirectly`.

- **CLI repro:**  
  `PhoneNumberRules::isValid('+96199999999')` → same `Error`.

`storage/logs/laravel.log` on this environment did not show a fresh add-patient stack at recon time (scheduler noise unrelated). The test output is sufficient local proof.

### Production LogBull (what to query)

Filter around the user’s reproduction window:

- **Event / message:** `exception.uncaught` on channel `logbull` (`UncaughtExceptionReporter`, `bootstrap/app.php` ~58–67).
- **Exception class:** `Error` (not `ValidationException` — those are skipped from LogBull).
- **Message:** `Using $this when not in object context`
- **File:** `app/Domains/Patients/Support/PhoneNumberRules.php` line **40**
- **URL:** likely `POST` Livewire update on `/physio-dashboard/patients` (or full URL with `livewire/update`).
- **User:** authenticated physio therapist.

Also check PHP-FPM / Laravel `local.ERROR` if LogBull is unavailable.

---

## 6. Local Docker reproducibility

| Step | Result |
| --- | --- |
| Docker stack | **Up** (`docker compose ps` — app, nginx, postgres healthy) |
| Pest: direct create | **Fails** — `PatientsListPageTest` “creates a patient directly without date of birth or gender” |
| Pest: unit rules | **Fails** — `PhoneNumberRulesTest` (6 failed) — any case invoking `isValid()` with non-empty phone hits line 40 |

**Exact exception:**

```text
Error: Using $this when not in object context
at app/Domains/Patients/Support/PhoneNumberRules.php:40
  $rawDigits = $this->digitsForValidation($trimmed);
```

**Introducing commit:** `70786d82` — “Add phone number validation for patient creation and update tests” (2026-09-11) added the `$this->digitsForValidation` call inside static `isValid()` but added `digitsForValidation` as `private static`.

---

## 7. Stuck “Creating…” spinner (UX)

Busy state:

- Alpine flag: `createPatientDirectlySubmitting`  
- Set/cleared by `window.tlRunWire` in `public/js/filament/loading-actions.js` (~1–10) — `finally` resets the flag when the `$wire` promise settles.

On HTTP **500**, Livewire’s fetch handler invokes Filament’s `fail` hook with `preventDefault()` (`vendor/livewire/livewire/dist/livewire.js` ~4449–4459), **skips** normal component morph, and does not run success handlers. Depending on client timing, the `$wire` promise may reject or complete without updating the component; **`tlRunWire`’s `finally` usually clears the flag**, but the modal remains open with no success redirect and only the generic Filament toast — which matches “stuck” reports if the flag or `lockWhen` on `<x-form-modal>` keeps the modal locked, or if a second in-flight request leaves `createPatientDirectlySubmitting` true.

Primary fix remains server-side: stop returning 500 on create.

---

## 8. Phase 2 — proposed fix (implementation not done in Phase 1)

1. **One-line correction:** `PhoneNumberRules.php:40` — use `self::digitsForValidation($trimmed)` instead of `$this->digitsForValidation($trimmed)`.
2. **Verify:**  
   - `tests/Unit/Domains/Patients/Support/PhoneNumberRulesTest.php`  
   - `tests/Feature/Filament/Physio/PatientsListPageTest.php` (create / direct create / guardian / duplicate phone cases)  
   - `tests/Feature/Filament/LebanonPhoneLengthValidationTest.php`  
   - Admin add-patient paths if deployed (`Admin/Pages/Patients.php` uses the same rules).
3. **Optional hardening (separate from hotfix):** Consider whether `wire:ignore` on the add-patient fieldset should be narrowed so `@error` feedback is visible on validation failures (toast + modal errors).
4. **Deploy verification on theralink.cloud:** Create patient with same phone used in QA; confirm redirect to profile and list refresh — no Filament “Error while loading page” toast.

---

## 9. File reference index

| File | Lines (approx.) | Relevance |
| --- | --- | --- |
| `app/Filament/Physio/Pages/PatientsList.php` | 834–908, 1006–1165, 1167–1248, 1427–1437, 1461–1491 | Search / create / validation / phone duplicate |
| `app/Domains/Patients/Support/PhoneNumberRules.php` | 30–71, 105–136, **40**, 181–184 | **Defect:** `$this` in static `isValid()` |
| `app/Domains/Patients/Actions/Patient/CreatePatientAction.php` | 26–70 | Action + phone re-validation |
| `app/Domains/Patients/Services/PatientService.php` | 50–277 | Transactional create |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 646–742 | User + patient insert |
| `resources/views/filament/physio/pages/patients.blade.php` | 31–155, 192 | Alpine submit + busy flags |
| `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php` | 17–35, 542–595 | Modal + buttons |
| `public/js/filament/loading-actions.js` | 1–10 | `tlRunWire` busy reset |
| `vendor/filament/filament/resources/js/error-notifications.js` | 1–41 | Generic error toast |
| `vendor/filament/filament/resources/lang/en/error-notifications.php` | 5–7 | Toast copy |

---

**Phase 1 complete.** No code changes were made in this phase.
