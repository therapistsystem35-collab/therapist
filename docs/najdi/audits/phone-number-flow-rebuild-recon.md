# Phone Number Flow Rebuild — Phase 1 Recon

**Date:** 2026-09-12  
**Scope:** Full re-verification of `docs/najdi/audits/phone-number-flow-audit.md` (2026-09-11), extended for the four rebuild requirements (two number classes, leading-zero safety, spaced read/write everywhere, unified WhatsApp pre-send gate).  
**Mode:** Read-only — no application changes.  
**Stop gate:** Phase 2 waits on review of this file.

---

## Executive summary

| Requirement | Current state (verified) | Gap vs target |
|-------------|------------------------|---------------|
| **R1 — Two explicit number classes** | Single `PhoneE164Normalizer::format()` branches on `+`, digit length, and `961` prefix; no named Lebanese vs international entry points. | Need `normalizeLebaneseLocal()` / `normalizeInternationalE164()` (or equivalent) with separate tests; retire implicit “everything else” paths where possible. |
| **R2 — Leading-zero safety** | Most PHP write/read gates use `trim(...) === ''`, not `empty($phone)`. Remaining risks: JS `stripLebanonTrunkZero` when composing E.164, Blade `empty($result['phone'])`, stale encrypted-phone comment in appointment search, `users.phone` varchar(20). | Audit listed patterns; no `type="number"` on phone fields; no numeric DB phone columns. |
| **R3 — Spaced display on read and write** | `PhoneDisplayFormatter` spaces **Lebanon E.164 only** (`+961` + 6–8 digits). Input widget stores **digits-only** in the local field; **no live `xx xxx xxx` mask** while typing (pad leading `0` on blur for LB only). Several read surfaces still raw. | Extend formatter + one shared mask component; apply to every surface in §7 inventory + follow-up list. |
| **R4 — WhatsApp validation parity** | **One path** (`AppointmentReminderRecipientResolver::validPhone`) uses `formatOrBlank` + E.164 regex; **six other send paths** use trim-only non-empty checks. | Single pre-send gate before `WhatsAppChannel::send()`. |

**Drift since 2026-09-11 audit:** `lebanon-phone-input.js` is **gone**; all panel/public identity phones use `<x-phone-country-input>` / `<x-phone-country-input-static>` backed by `public/js/shared/flag-searchable-select.js`. Patient portal profile validation now uses `PhoneNumberRules` (not Lebanon-only regex). Physio profile normalizes `insurance_phone` with the same path as other contact phones. Prior audit line references are **directionally** still valid; line numbers may differ slightly.

---

## 1. Confirmed current state (by requirement)

### R1 — Two number classes (Lebanese local vs international E.164)

**Canonical PHP normalizer:** `app/Domains/Patients/Support/PhoneE164Normalizer.php`

| Method | Behavior |
|--------|----------|
| `format()` | Single entry: `+` → `normalizeInternationalDigits()`; bare 7 digits → `'0'.$digits`; bare 8 digits → as-is; long `961…` digit string → international path. |
| `formatOrBlank()` | Blank trim → null; incomplete dial-only `+961` → null; else delegates to `format()`. |
| `comparable()` | After `formatOrBlank`: Lebanon E.164 → local comparable (7-digit NSN → prefix `0`); other `+` → `'+'.$digits`; else digit string. |

**Validation:** `PhoneNumberRules` — Lebanon 7/8 NSN rules after trunk handling; generic `E164_PATTERN` for non-Lebanon; rejects bare 7-digit locals without `+` (padding alone must not validate).

**7-digit Lebanese legacy (code + data):**

- **Code:** Still first-class — `format()` pads 7 → `0xxxxxxx`; `PhoneNumberRules` allows 7 NSN when E.164 and prefix `3`; `BackfillLeadingZeroPhoneNumbers` mutates legacy 7-digit `users.phone`; tests in `PhoneLoginTest`, `AddPatientSearchMatchingTest`, `PatientProfileSectionSaveTest`, etc.
- **Data:** `docs/najdi/audits/phone-normalization.md` (2026-09-10 local Docker): 52 users, all compact `+961…`, **0** seven-digit-only raw values. **Production not queried** in this recon (host PHP 8.3 cannot run artisan; local docker compose app service unavailable). Treat 7-digit as **supported in code**, **possibly rare/absent in current dev DB**.

**Competing normalization (not the same comparable key):**

| Path | Implementation |
|------|----------------|
| Login / dedup / `phone_normalized` | `PhoneE164Normalizer::comparable()` |
| Waiting list dedup | `WaitingListPhoneNormalizer::digits()` → `formatOrBlank` + default `+961` heuristic + **digit strip** (not `comparable()`) |
| Public contact form | **No** `PhoneE164Normalizer`; trim + loose regex only |
| Appointment toolbar search | Digit strip substring on stored `users.phone` |
| Admin patient list filter | SQL `LIKE` on raw `users.phone` |

There are **not** two explicit named normalizer classes today — one class with conditional branches.

---

### R2 — Leading-zero safety

**Grep: `empty(` near phone variables**

| Location | Line(s) | Risk |
|----------|---------|------|
| `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php` | 348, 352, 356, 390, 394, 398 | `empty($result['phone'])` — would treat `"0"` as missing (unlikely phone value, but forbidden pattern). |
| `resources/views/filament/admin/pages/partials/add-patient-modal.blade.php` | 539, 543, 547 | Same |
| `resources/views/filament/admin/pages/partials/broadcast-notification-modal.blade.php` | 145 | `empty($suggestion['phone'])` |

**No matches** in `app/**/*.php` for `empty($…phone…)`.

**PHP contact / presence checks (safe pattern):** `PatientService::hasPatientPhone()` — `trim(...) !== ''` (~609–611). WhatsApp paths use `trim(...) === ''` skip. `UserObserver` — `trim((string) $raw) === ''` for nulling `phone_normalized`.

**Grep: `ltrim(` on digit/phone strings**

| Location | Line | Notes |
|----------|------|-------|
| `app/Domains/Users/Support/UserCredentialGuard.php` | 92 | `ltrim($normalized, '+')` for **exact** `users.phone` match variant — strips plus only, not trunk zero. |
| `app/Domains/Patients/Support/PhoneNumberRules.php` | 76–91 | `stripLebanonTrunkZero()` — **intentional** single national `0` after `+961` for E.164 storage. |
| `app/Domains/Patients/Support/PhoneE164Normalizer.php` | 108 | Uses `stripLebanonTrunkZero` in international digit path. |
| `public/js/shared/flag-searchable-select.js` | 7–10, 201, 328 | `stripLebanonTrunkZero(digits)` — removes leading `0` from **local input** when building hidden E.164 (`+961` + NSN without trunk). Display repads via `padLebanonLocalDisplay` on **blur only**. |

No `ltrim($digits, '0')` on full phone strings found.

**Grep: `(int)` / `intval(` on phone values**

| Location | Notes |
|----------|-------|
| `app/Domains/Patients/Support/PhoneCountryHelper.php` | 65 — `(int) $dial` for dial-code array key lookup only, not subscriber number. |
| Tests / DTOs | `(int) $patient->id` etc. — not casting phone strings. |

**Grep: `type="number"` bound to phone**

No phone field uses `type="number"`. Phone inputs use `type="tel"` or hidden text for E.164 wire sync.

**Numeric DB columns storing phone**

All phone-bearing columns verified as `string` / `text` in migrations: `users.phone`, `users.phone_normalized`, `patients.family_tel`, `work_phone`, `insurance_phone`, `contact_submissions.phone`, `phone_digits`, `therapist_locations.phone`, `whish_payment_intents.payer_phone`, legacy `waiting_list_entries.phone` / `phone_digits`.

**Other leading-zero / storage risks**

| Risk | Evidence |
|------|----------|
| Mixed storage shape on `users.phone` | `format()` can persist 8-digit local (`03123456`) or `+961…` E.164; WhatsApp/reminders assume E.164 for strict path only. |
| `users.phone` length 20 | `0001_01_01_000000_create_users_table.php` — long international formatted strings could truncate. |
| JS local field is digits-only while typing | Leading `0` preserved in UI after blur pad, but E.164 composition strips trunk `0` from local segment (by design for `+961`). |
| Stale comment | `PatientRepository::searchForTherapist()` ~803–805 claims encrypted `users.phone` — **false**; plain string on `User`. |

---

### R3 — Spaced display (read + write)

**Read formatter:** `PhoneDisplayFormatter` — Lebanon compact E.164 → `+961 XX XXX XXX`; **all else** trimmed passthrough (includes 8-digit local, international E.164, contact raw strings).

**Write / live input:** Shared widget `resources/views/components/phone-country-input.blade.php` + `phone-country-input-static.blade.php`, Alpine `phoneCountryInput` / static init in `flag-searchable-select.js`:

- Local input: digits only, maxlength 8 (LB) or `15 - dialLength` (intl).
- **No** spacing while typing (no `xx xxx xxx` mask).
- Lebanon: `padLebanonLocalDisplay` on blur (7-digit → leading `0`).
- Hidden field / Livewire: full E.164 string.

**Surfaces using `@phoneDisplay` / `PhoneDisplayFormatter` (confirmed still wired):** physio/admin patient lists, guardian section, portal readonly identity, appointment detail payload, therapist list/details, exports (patient/case), contact **email** templates, patient portal reports, day-print appointments.

**Input mask “exists today”?** **Partial** — country picker + digit clamp + LB leading-zero pad on blur; **not** the required consistent spaced grouping on read and live write.

---

### R4 — WhatsApp pre-send validation (overview)

See §4 table. Only appointment reminders normalize + E.164-regex gate before send. Activation accepts any non-empty trimmed stored phone (e.g. `03123456` local) — Twilio may reject or mis-route vs E.164 sends.

---

## 2. Storage inventory (re-verified)

Unchanged from prior audit unless noted:

| Table | Column | Encrypted | Unique (DB) | Notes |
|-------|--------|-----------|-------------|-------|
| `users` | `phone` | No | **Yes** (raw) | `string(20)` |
| `users` | `phone_normalized` | No | Index only | Set in `UserObserver::saving()` via `UserPhoneNormalized::fromRawPhone()` |
| `patients` | `family_tel`, `insurance_phone` | Yes | No | `work_phone` **plain** |
| `therapist_locations` | `phone` | No | No | max 40 validation only on physio settings |
| `contact_submissions` | `phone`, `phone_digits` | No | Partial unique on `phone_digits` for `waiting_list` | `phone_digits` via `WaitingListPhoneNormalizer` |
| `whish_payment_intents` | `payer_phone` | No | No | Provider raw |

Identity phone for patients/therapists: `users.phone` (accessors on `Patient`, `TherapistProfile`).

---

## 3. Write paths (re-verified highlights)

| Flow | Normalization / validation | Drift notes |
|------|---------------------------|-------------|
| Physio/Admin add patient | `normalizeAddFormPhonesForValidation()` → `formatOrBlank` / `format`; `PhoneNumberRules` in actions | Physio dup: `phoneIsReserved` then `userByNormalizedPhone` (~1167+). Admin: `userByNormalizedPhone` only (~927+). |
| `PatientRepository::createPatientUser()` | Dedup on `phone_normalized`, backfill scan, exact phone | Still returns existing user silently (~658–679). |
| Guardian create | `GuardianService` → `format()` on create | Phone-only dedup unchanged. |
| Shared identity | `UpdateSharedPatientIdentityAction` → trim only on phone in `PatientIdentityService` (~372–375); dup via `userByNormalizedPhone` | No `PhoneNumberRules` in service layer. |
| Admin patient identity | `PatientDetail::saveIdentity()` → `format()` + `PhoneNumberRules::optional()` | Parallel to shared identity action. |
| Physio profile phones | `ManagesPatientSubjectiveSections` — `normalizeProfilePhoneFields`, live `updated()` on four phone props | **insurance_phone** now in normalize list (~1323–1328) — prior audit gap partially closed. |
| Therapist CRUD | `TherapistService::normalizePhoneOrFail()` | — |
| Admin user create | `AdminUserFieldGuard` E.164 regex; **create modal** plain tel + pattern (~109–118) — **no** country picker | |
| Admin system settings profile | Plain `tel`, `max:20`, `uniquePhoneRule` — **no** `PhoneNumberRules` (~374 `SystemSettings.php`, view ~198–205) | |
| Physio settings profile | `<x-phone-country-input>` + `PhoneNumberRules` (~900+ `Settings.php`) | |
| Location phone | Plain tel Alpine (`location-form-fields-alpine.blade.php` ~23–29), nullable max 40 | |
| Activation capture | `PhoneNumberRules::required()`; `recordActivationPhone()` trim write | |
| Public contact | `ContactSubmissionRequest` regex only; store raw optional phone | **No** `PhoneE164Normalizer` |
| Waiting list | `JoinWaitingListRequest` regex + `WaitingListPhoneNormalizer` for duplicate check & `phone_digits` on insert | Controller → `ContactSubmissionService` / `ContactSubmissionRepository` |
| Whish | Raw `payer_phone` | |

---

## 4. WhatsApp send paths — validation gates (side by side)

All sends ultimately call `WhatsAppChannel::send()` (`app/Domains/Automation/Channels/WhatsAppChannel.php`), which only normalizes the `whatsapp:` prefix — **no** E.164 validation.

| # | Flow | File | Phone source | Pre-send gate |
|---|------|------|--------------|---------------|
| 1 | Patient portal activation | `NotificationDispatcher::sendActivationMessage()` | `resolvePhone()`: trim patient `users.phone`, else oldest guardian phone | **Non-empty trim only** (~82–105) |
| 2 | Appointment reminder | `AppointmentReminderService` → `AppointmentReminderRecipientResolver::resolve()` | Patient then guardian phones for appointment | **`formatOrBlank` + `/^\+[1-9]\d{6,14}$/`** (~55–63) |
| 3 | Password reset OTP | `DispatchPasswordResetOtpJob` | `$this->phone ?? $user->phone` | **Non-empty trim** (~55–58); `to: 'whatsapp:'.$phone` |
| 4 | Account lockout | `DispatchAccountLockoutNotificationJob` | Same | **Non-empty trim** (~49–52) |
| 5 | Login ready | `SendLoginReadyMessageAction` | `$user->phone` | **Non-empty trim** (~26–29) |
| 6 | Therapist activation | `SendTherapistActivationMessageAction` | `$user->phone` | **Non-empty trim**; throws if empty (~30–34) |
| 7 | Subscription expiry | `SubscriptionExpiryWhatsAppSenderService::sendIfStillDue()` | Therapist `users.phone` | **Non-empty trim** (~67–72) |

**Admin broadcast notifications** use in-app/email channels for recipients — not Twilio WhatsApp (suggestions show raw `phone` in UI only).

**Gap (G5 from prior audit, still open):** A number can pass `PhoneNumberRules` at write time (including 8-digit local storage) and pass activation trim gate, but **fail** reminder `validPhone()` or Twilio E.164 expectations.

---

## 5. Read / lookup paths (re-verified)

| Path | Matching logic | Drift |
|------|----------------|-------|
| Login | Phone regex on login field → `UserCredentialGuard::findAuthenticatableByPhone()` | Unchanged |
| `userByNormalizedPhone` | `phone_normalized` exact + backfill scan | Unchanged |
| Add-patient search | `comparable()` partial / exact fallback | Unchanged |
| Appointment toolbar | Digit substring on stored phone | Comment still wrong (encryption) |
| Admin list | `LIKE` raw phone + service-layer comparable for some searches | Unchanged |

---

## 6. Display surfaces missing correct formatting

| Surface | File:line | Current output |
|---------|-----------|----------------|
| Admin patient detail (view mode) | `patient-detail.blade.php` ~281 | `{{ $patient['phone'] ?? '—' }}` raw |
| Admin add-patient search hits | `admin/.../add-patient-modal.blade.php` ~540 | `{{ $result['phone'] }}` raw |
| Physio add-patient search hits | `physio/.../add-patient-modal.blade.php` ~349, ~391 | raw |
| Portal activation guardian hint | `patient-portal-activation-section.blade.php` ~54 | raw `$portalActivation->guardianPhone` |
| Admin contact submission modal | `view-contact-submission-modal.blade.php` ~36 | raw presenter string |
| Contact row presenter | `ContactSubmissionRowPresenter.php` ~33 | raw or `—` |
| Admin patients CSV export | `AdminPatientsExport.php` ~131 | raw `$user->phone` |
| Admin admins list | `admins.blade.php` ~183 | raw `$admin->phone` |
| Whish admin | `whish-pay.blade.php` ~148 | raw `payer_phone` |
| Physio location card read | `physio/pages/settings.blade.php` ~756 | raw `$location->phone` |
| Broadcast user suggestions | `broadcast-notification-modal.blade.php` ~146 | raw (display only) |
| International / 8-digit local anywhere `@phoneDisplay` | `PhoneDisplayFormatter.php` ~29–30 | Passthrough trim — **no** intl grouping |

**Tel links** sometimes use raw E.164 in `href` (e.g. `patient-info-summary`, `therapist-detail`) while label uses `@phoneDisplay` — acceptable for dialing; label spacing still inconsistent for non-LB-E.164.

---

## 7. Public Contact Us & waiting list (end-to-end)

### Contact Us

| Stage | Behavior |
|-------|----------|
| Input UI | `x-phone-country-input-static` on `public/contact.blade.php` ~182 |
| Client validation | `public/js/filament/public/contact.js` — optional phone, min 7 chars if present; reads E.164 via `theralinkReadPhoneE164` when wired |
| Server validation | `ContactSubmissionRequest` — nullable, regex `[0-9+().\-\s]{3,30}`, max 30 |
| Normalization | Trim / collapse spaces only (`prepareForValidation`) — **not** `PhoneE164Normalizer` |
| Storage | `contact_submissions.phone` as submitted; `phone_digits` **null** (non–waiting-list) |
| Display (admin) | Raw in modal / presenter / mail uses `@phoneDisplay` (Lebanon E.164 only) |

### Waiting list

| Stage | Behavior |
|-------|----------|
| Input UI | `x-phone-country-input-static` in `waiting-list-section.blade.php` |
| Client validation | `public/js/public-home.js` — required E.164 from `theralinkReadPhoneE164`, regex length |
| Server validation | `JoinWaitingListRequest` — required loose regex; duplicate via `WaitingListPhoneNormalizer::digits()` on `contact_submissions.phone_digits` |
| Normalization | **Dedup key only:** `WaitingListPhoneNormalizer` wraps `PhoneE164Normalizer::formatOrBlank` + LB default dial heuristic; stored **`phone` human string unchanged** |
| Storage | `ContactSubmissionRepository::create()` — waiting list rows get `phone_digits` |
| Shared normalizer? | **Partial** — digit key uses E.164 normalizer; display/storage string does not |

---

## 8. Input widget inventory (panels)

| Surface | Component |
|---------|-----------|
| Admin/Physio add patient, guardian, patient detail edit, therapists, physio profile, portal identity, activation send, patient portal profile | `<x-phone-country-input>` |
| Public contact + waiting list | `<x-phone-country-input-static>` |
| Admin system settings profile | Plain `<input type="tel">` |
| Admin create admin modal | Plain tel + HTML `pattern` E.164 |
| Therapist location (physio settings) | Plain tel Alpine |

**Legacy:** `lebanon-phone-input.js` — **removed** (0 files). Old audit references are obsolete.

---

## 9. Data risks affecting Phase 2

### `phone_normalized` unique index

- Column: nullable, indexed, **not unique** (`2026_09_10_000001_add_phone_normalized_to_users_table.php`).
- Uniqueness on identity phone today: **`users.phone` raw unique** + `uniquePhoneRule()` — does not align with comparable dedup.
- **Known collision class:** `tests/Feature/Console/BackfillPhoneNormalizedCommandTest.php` — `+96171110058` and bare `71110058` map to same comparable `71110058`. Command reports collision groups and still succeeds.
- **Production / local DB collision count:** Not run in this recon (artisan unavailable on host; docker app service not runnable). Prior local audit (`phone-normalization.md`): 52 users, 52 distinct comparables, **0 collision groups** on that snapshot.
- **Phase 2 implication:** Run `theralink:backfill-phone-normalized` (dry-run) in target environment before unique index; merge or fix collision groups; consider widening `phone_normalized` if international comparables exceed 20 chars.

### Malformed / legacy rows

- `BackfillPhoneNormalizedCommand` skips rows where `UserPhoneNormalized::fromRawPhone` returns null (`not-a-phone` test case).
- `BackfillLeadingZeroPhoneNumbers` — mutates 7-digit all-numeric `users.phone` via `format()`.
- Waiting list migration historically threw on `phone_digits` collisions when normalizing (`2026_08_22_180000_remove_waiting_list_ip_uniqueness.php`).

### Format diversity

- Code supports 7- and 8-digit Lebanese paths; dev DB snapshot was all `+961…` compact E.164.
- Contact/waiting list store **un-normalized display strings** in `phone` — may not match `users.phone` conventions.

---

## 10. Prior audit gap checklist (G1–G15)

| ID | Status 2026-09-12 |
|----|-------------------|
| G1 Guardian phone-only dedup | Still intentional |
| G2 Silent user reuse on phone match | Still |
| G3 Admin vs physio dup gate | Still |
| G4 Appointment search digit strip | Still |
| G5 Activation vs reminder validation | Still — central to R4 |
| G6 `phone_normalized` not unique | Still |
| G7 `work_phone` plaintext | Still |
| G8–G10 Doc drift | Still (DB reference, flows doc) |
| G11 SMS sync removed | Still N/A |
| G12 `family_tel` typo | Still respected |
| G13 Admin system settings phone rules | Still weak vs `PhoneNumberRules` |
| G14 Location phones | Still weak |
| G15 Backfill scans | Still present in `UserCredentialGuard`, `PatientSearchService` |

---

## 11. Proposed single-source-of-truth design (Phase 2 blueprint)

Stop gate: implement only after approval. Names follow existing conventions; adjust if product wants different storage (always E.164 on `users.phone` vs dual local/E.164).

### 11.1 Normalizer — one entry facade, two explicit paths

**Class:** extend or wrap `PhoneE164Normalizer` (avoid second competing class).

| Public method | Responsibility |
|---------------|----------------|
| `normalizeLebaneseLocal(?string $input): ?string` | Accept national 7/8 digit forms (with leading `0`), country-picker composed partials; return canonical **stored display** shape (team decision: always `+961…` E.164 **or** 8-digit local — pick one for `users.phone`; recon suggests **E.164 for WhatsApp parity**). |
| `normalizeInternationalE164(?string $input): ?string` | Require / produce full E.164 `+` + 1–15 digits; no LB trunk heuristics. |
| `comparable(?string $phone): string` | Keep as dedup/login index; delegate to the two paths above internally instead of implicit branches. |
| `formatOrBlank` / `format` | Thin aliases documented as “auto-detect” **or** deprecated in favor of explicit calls at write boundaries. |

**Retire / redirect:**

- `WaitingListPhoneNormalizer` — call shared comparable/digit helper for `phone_digits`, not a parallel dial heuristic (keep LB default for UX if needed, but one digit pipeline).
- Appointment toolbar search — use `comparable()` or `phone_normalized` if exposed on joined user (performance note: therapist-scoped set is bounded).
- Public contact — optional: normalize optional phone to E.164 on write for consistent display (product decision).

### 11.2 Comparable / index strategy

- Continue `users.phone_normalized` maintained by `UserObserver`.
- Add **unique** index on `phone_normalized` where not null **after** collision remediation.
- Keep `users.phone` unique on raw until migration proves redundant; long-term: unique on `phone_normalized`, display in `users.phone` always formatted consistently.
- Waiting list: store `phone_digits` = digit-only E.164 from shared helper (already close).

### 11.3 Display — `PhoneDisplayFormatter`

- **Lebanese:** spaced national format `xx xxx xxx` for 8-digit local **and** `+961` E.164 (existing + extend for stored 8-digit bare).
- **International:** country-aware grouping via dial code + NSN length rules (config `phone_countries.php` or lib-style grouping table).
- Blade: keep `@phoneDisplay`; ensure all §6 surfaces use it or presenter wraps formatter.

### 11.4 Input — one shared mask component

- Evolve `phone-country-input` (+ static variant): live spacing mask shared JS module used by Livewire and public static forms.
- Replace plain tel fields: admin system settings, admin create modal, therapist location (or document location as “display number” exempt — product call).
- Behavior: never strip leading `0` from **visible** LB field; sync hidden E.164 using same PHP rules as server.
- Fix `syncWire` morph issue (`wire.set(..., false)`) per follow-up audit if still needed.

### 11.5 WhatsApp — `WhatsAppSendPhoneGate` (new support class)

Single method, e.g. `assertDeliverableE164(?string $storedPhone): string` or `?string`:

1. `formatOrBlank` (or explicit intl/LB path based on stored shape).
2. `PhoneNumberRules::isValid()` or stricter E.164 regex aligned with Twilio.
3. Used by all seven send paths **before** `MessageData` construction.

**Write alignment:** If gate rejects a stored value, write paths must already reject it (`PhoneNumberRules` on all `users.phone` writes).

### 11.6 Caller migration map

| Caller today | Point at |
|--------------|----------|
| All Filament/public phone inputs | Shared mask component |
| `PhoneNumberRules` | Unchanged validator; ensure all write paths invoke it (admin system settings, location, contact optional) |
| `UserObserver` / backfill commands | `comparable()` from new explicit paths |
| `NotificationDispatcher`, password/lockout/login/therapist activation/subscription jobs | `WhatsAppSendPhoneGate` |
| `AppointmentReminderRecipientResolver::validPhone` | Delegate to gate (delete duplicate regex) |
| `PhoneDisplayFormatter` | Extended intl + bare local |
| `ContactSubmissionRowPresenter`, exports, admin detail view | Formatter at present time |
| Docs: `TheraLink-DB-Reference.md`, portal architecture, project flows | Update encryption + `phone_normalized` + built shared identity |

---

## 12. Open questions for Najdi (before Phase 2)

1. **Storage canonical shape for Lebanese `users.phone`:** Always E.164 (`+9613720545`) vs allow 8-digit local (`03123456`) — WhatsApp gate strongly favors E.164 everywhere.
2. **Public contact optional phone:** Normalize to E.164 on save or keep literal user typing for CRM readability?
3. **Therapist location / Whish payer phones:** In scope for full rules or display-only exemptions?
4. **Unique index:** Accept collision merge playbook (keep older user, reassign other phone null + manual fix)?
5. **Live spacing mask:** Exact LB groups for 7-digit `03` landline vs 8-digit mobile — confirm `xx xxx xxx` for all 8-digit locals including leading `0`.

---

## 13. Appendix — grep command summary (2026-09-12)

Executed workspace searches:

- `empty(` + phone in PHP/Blade → 3 Blade files only (listed §R2).
- `ltrim(` → no phone-digit stripping; plus-strip in `UserCredentialGuard` only.
- `(int)` / `intval` on phone → none substantive (dial code cast only).
- `type="number"` → many unrelated numeric fields; **zero** phone bindings.
- WhatsApp `->send(new MessageData` → 7 call sites in `app/` (§4).

---

*End of Phase 1 recon. Phase 2 implementation blocked pending review.*
