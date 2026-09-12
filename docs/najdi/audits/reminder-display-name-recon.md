# Reminder Display Name Override — Phase 1 Recon

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Date:** 2026-09-03  
**Status:** Recon only — no code changes, no commits  
**Stop gate:** Review required before Phase 2 implementation

---

## Executive summary

Therapists can already preview WhatsApp appointment reminders on **Settings → Appointment → Reminder preview**. The therapist-name slot in Twilio variable `{{3}}` is assembled in one place — `AppointmentReminderService::buildReminderVariables()` — and currently reads `User::fullName()` from the appointment's owning therapist. The Settings preview mirrors that via `Settings::reminderTherapistName()`.

The feature adds a nullable `therapist_profiles.reminder_display_name` override, resolved as `reminder_display_name ?? account full name` at send time and in the preview. UI lives in the existing Reminder preview card. Persistence and resolution belong in the Application layer (Action + model helper), not in the Filament page.

**Key recon finding for live preview:** Location and phone already update live via Alpine `$wire.entangle(...).live` + `x-text`, but the therapist name is still **server-rendered Blade** (`{{ $therapistName }}`) and does **not** update as the user types. Phase 2 must align the name field with the location/phone entangle pattern and switch the preview copy to `x-text`.

---

## 1. Reminder send path — therapist name variable

### 1.1 Call chain

```
SendAppointmentReminderJob::handle()
  → SendAppointmentReminderAction::execute($appointmentId, $jobId, $attempt)
    → AppointmentReminderService::send($appointmentId, $jobId, $attempt)
      → buildReminderVariables($appointment, $recipientName)
      → IMessageChannel::send(MessageData { contentSid, variables })
```

| Layer | File | Role |
|---|---|---|
| Job | `app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php` | Retry boundary; no variable logic |
| Action | `app/Domains/Appointments/Actions/SendAppointmentReminderAction.php` | Pass-through to service (`execute()` lines 15–18) |
| Service | `app/Domains/Appointments/Services/AppointmentReminderService.php` | **Single source** for variable assembly |
| Repository | `app/Domains/Appointments/Repositories/AppointmentReminderRepository.php` | Loads appointment for execution |

### 1.2 Exact variable assembly (therapist full name = slot `3`)

```315:335:app/Domains/Appointments/Services/AppointmentReminderService.php
    private function buildReminderVariables(AppointmentSchedule $appointment, string $recipientName): array
    {
        $therapistName = trim((string) $appointment->therapist?->fullName());

        $variables = [
            '1' => $recipientName,
            '2' => Carbon::parse((string) $appointment->time)->format('g:i A'),
            '3' => $therapistName !== '' ? $therapistName : 'Therapist',
        ];

        if ($appointment->location_type !== AppointmentLocationType::Clinic) {
            return $variables;
        }

        $location = $this->resolveClinicLocation($appointment);

        $variables['4'] = $this->formatClinicLocationVariable($location);
        $variables['5'] = $this->formatClinicContactPhoneVariable($location, $appointment);

        return $variables;
    }
```

- **Twilio slot:** `'3'` (both clinic and private templates).
- **Current source:** `$appointment->therapist` → `User::fullName()` (`app/Domains/Users/Models/User.php:267–272`).
- **Fallback when empty:** literal `'Therapist'`.
- **No other call sites** assemble reminder template variables; tests assert `$message->variables['3']` via the recording channel in `tests/Feature/Domains/Appointments/AppointmentReminderTest.php`.

### 1.3 What the service has at assembly time

`findForExecution()` eager-loads:

```18:20:app/Domains/Appointments/Repositories/AppointmentReminderRepository.php
        return AppointmentSchedule::query()
            ->with(['therapist', 'patient.user', 'therapistLocation'])
            ->find($appointmentId);
```

- **`therapist`** is a `User` (`AppointmentSchedule::therapist()` → `belongsTo(User::class, 'therapist_id')`).
- **`therapist.therapistProfile` is not eager-loaded.** Phase 2 must add it (or load inside resolution) to avoid N+1 on every send.

### 1.4 Recommended resolution helper placement

| Option | Verdict |
|---|---|
| Model method on `TherapistProfile` | **Preferred** — `reminderDisplayName(): string` encapsulates `reminder_display_name ?? user.fullName()` + `'Therapist'` fallback |
| Inline in `buildReminderVariables()` | Rejected — duplicates preview logic |
| New DTO for variables | Rejected — over-engineering; only slot `3` value changes |

**Usage in send path:**

```php
$profile = $appointment->therapist?->therapistProfile;
$name = $profile?->reminderDisplayName() ?? trim((string) $appointment->therapist?->fullName()) ?: 'Therapist';
```

Or, after eager-loading `therapist.therapistProfile`, call `$appointment->therapist->therapistProfile->reminderDisplayName()` when profile exists.

Settings preview should call the **same** model method (via loaded profile), not reimplement in `Settings::reminderTherapistName()`.

---

## 2. Settings UI — Appointment tab & Reminder preview

### 2.1 Page class and view

| Concern | Path |
|---|---|
| Filament page (Livewire) | `app/Filament/Physio/Pages/Settings.php` |
| Blade view | `resources/views/filament/physio/pages/settings.blade.php` |
| WhatsApp mockup component | `resources/views/components/appointment-reminder-preview.blade.php` |
| Scoped CSS (preview layout) | `public/css/filament/Physio/Pages/settings.css` (`.appt-preview-*`) |
| Feature tests | `tests/Feature/Filament/Physio/SettingsPageTest.php` |

- Appointment tab panel: `settings.blade.php` lines 570–757 (`x-show="activeTab === 'appointment'"`).
- Reminder preview card is gated by `$appointmentRemindersEnabled` (`Settings::appointmentRemindersEnabled()` → `IFeatureAccessService::hasAutomation()`).
- Left panel: **Appointment locations** (CRUD via location modals + Livewire actions).
- Right panel: **Reminder preview** (when automation feature enabled).

### 2.2 Current therapist name in preview

**Page helper** (mirrors service today, reads account name only):

```898:903:app/Filament/Physio/Pages/Settings.php
    private function reminderTherapistName(): string
    {
        $name = trim((string) Auth::user()?->fullName());

        return $name !== '' ? $name : 'Therapist';
    }
```

Passed to the view via `getViewData()` as `'reminderTherapistName' => $this->reminderTherapistName()`.

**Blade component** embeds name as static HTML:

```32:32:resources/views/components/appointment-reminder-preview.blade.php
                            <p>Hello x, this is a reminder that you have an appointment tomorrow at x with {{ $therapistName }}.</p>
```

(Same pattern on lines 39, 47, 51 for EN/AR clinic + private bubbles.)

### 2.3 Live preview wiring — location swap pattern (reuse for name)

Alpine root on the Reminder preview card:

```673:683:resources/views/filament/physio/pages/settings.blade.php
                    x-data="{
                        template: 'clinic',
                        location: $wire.entangle('formPreviewLocation.address').live,
                        phone: $wire.entangle('formPreviewLocation.phone').live,
                        therapistName: @js($reminderTherapistName),
                        value(value) {
                            const normalized = String(value || '').trim();

                            return normalized === '' ? 'x' : normalized;
                        },
                    }"
```

| Mechanism | Property / event | Live update? |
|---|---|---|
| Location dropdown | `wire:model.live="previewLocationId"` | Yes — triggers `Settings::updated('previewLocationId')` → `syncPreviewLocationFormFromSelected()` |
| Preview address | `$wire.entangle('formPreviewLocation.address').live` | Yes — `x-text="value(location)"` in mockup |
| Preview phone | `$wire.entangle('formPreviewLocation.phone').live` | Yes — `x-text="value(phone)"` in mockup |
| Therapist name | `@js($reminderTherapistName)` (static Alpine init) | **No** — Blade `{{ $therapistName }}` only re-renders on full Livewire morph |

**Phase 2 live-preview recipe for name:**

1. Add public Livewire property, e.g. `public string $formReminderDisplayName = ''`.
2. Initialize in `mount()` to effective display value (`override ?? Auth::user()->fullName()`).
3. Replace Alpine init with `therapistName: $wire.entangle('formReminderDisplayName').live`.
4. Change `appointment-reminder-preview.blade.php` therapist lines to `x-text="value(therapistName)"` (or pass through parent Alpine scope).
5. Optional: add `wire:model.live="formReminderDisplayName"` on the input for direct binding (entangle alone may suffice).

**Note:** The preview card currently has **no visible address/phone inputs** — only the location `<select>` and mockup. Address/phone live values sync when the user switches preview location (`syncPreviewLocationFormFromSelected()`). CSS class `.appt-preview-fields` exists for a two-column field grid but is unused in Blade; the new name input can sit in `.appt-preview-controls` above the "Preview location" label per spec.

### 2.4 Save pattern on the Appointment tab

| Tab section | Save method | Confirm modal? | Toast? | Domain delegation |
|---|---|---|---|---|
| Profile | `saveProfile()` | Yes (`requestSettingsSave`) | Yes | `UpdateAuthenticatedUserProfileAction` |
| Currency / LBP | `saveCurrency()` | Yes | Yes | `UpdateTherapistCurrencyAction` (no audit) |
| Preview location | `savePreviewLocationDetails()` | **No** — direct `wire:submit` | Yes | `UpdateTherapistLocationAction` → `TherapistLocationService` (no audit) |
| Location CRUD | `saveLocation()` / modals | Delete confirm only | Yes | Create/Update/Delete location Actions |

**Recommendation for reminder display name save:** Follow the **preview location** pattern on the same tab — dedicated save action on the Reminder preview form, Filament `Notification` toast, no full page reload. User spec also mentions save confirmation (toast/inline) — consistent with `savePreviewLocationDetails()` (lines 588–592).

Do **not** use `requestSettingsSave` confirm modal unless product explicitly wants parity with Profile tab.

**Persistence must not go through profile save** — `saveProfile()` updates `users.first_name` / `last_name` via `UpdateAuthenticatedUserProfileAction`; the new field must use a separate Action updating only `therapist_profiles.reminder_display_name`.

---

## 3. Data model

### 3.1 Target table

`therapist_profiles` — created in `database/migrations/2026_04_29_000001_create_therapist_profiles_table.php`.

Model: `app/Domains/Therapists/Models/TherapistProfile.php`

Current `$fillable` does not include display-name fields. Phase 2 adds `reminder_display_name`.

### 3.2 Proposed column

```php
$table->string('reminder_display_name')->nullable();
```

- Laravel `string()` → VARCHAR(255).
- Nullable; empty/whitespace-only saves → `null` (reuse `trimToNull` pattern from `TherapistLocationService::trimToNull()`).

### 3.3 Name length conventions (for validation)

| Field | Source | Max length |
|---|---|---|
| `users.first_name` | `Settings::profileRules()` | 100 |
| `users.middle_name` | same | 100 |
| `users.last_name` | same | 100 |
| `User::fullName()` | concatenation of non-empty parts | up to ~302 incl. spaces |
| DB `users.*` columns | `0001_01_01_000000_create_users_table.php` | 255 (default string) |

**Recommendation:** validate `formReminderDisplayName` with `['nullable', 'string', 'max:255']` — matches DB column and existing string columns; sufficient for any realistic display name including full account name.

---

## 4. Audit logging pattern

Settings changes on therapist profile fields that are **not** user identity should follow **`UpdateTherapistPanelThemeAction`**:

```49:55:app/Domains/Therapists/Actions/UpdateTherapistPanelThemeAction.php
        $this->auditLogService->log(
            'therapist.panel_theme_updated',
            $updated,
            actorId: $data->therapistUserId,
            oldValues: ['panel_theme' => $oldTheme],
            newValues: ['panel_theme' => $theme],
        );
```

**Proposed action name:** `therapist.reminder_display_name_updated`  
**Entity:** `TherapistProfile`  
**Payload:** `oldValues` / `newValues` with `reminder_display_name` (nullable string; log `null` when cleared)

Phase 2 should also register label/description in:

- `app/Domains/System_Loggings/Support/ActivityLabels.php`
- `app/Domains/System_Loggings/Services/ActivityDescriptionResolver.php`

(`UpdateTherapistCurrencyAction` and location updates do **not** audit — panel theme is the correct precedent.)

---

## 5. Phase 2 file scope (confirmed)

### 5.1 Must touch

| File | Change |
|---|---|
| `database/migrations/*_add_reminder_display_name_to_therapist_profiles_table.php` | **New** — nullable column |
| `app/Domains/Therapists/Models/TherapistProfile.php` | `$fillable`, optional cast, `reminderDisplayName(): string` |
| `app/Domains/Appointments/Services/AppointmentReminderService.php` | `buildReminderVariables()` — slot `3` via profile helper |
| `app/Domains/Appointments/Repositories/AppointmentReminderRepository.php` | Eager-load `therapist.therapistProfile` in `findForExecution()` |
| `app/Filament/Physio/Pages/Settings.php` | Form property, mount init, save method, validation, delegate to Action |
| `resources/views/filament/physio/pages/settings.blade.php` | Input above "Preview location", entangle wiring |
| `resources/views/components/appointment-reminder-preview.blade.php` | `x-text` for therapist name (live preview) |
| `app/Domains/Therapists/DTO/UpdateTherapistReminderDisplayNameData.php` | **New** readonly DTO |
| `app/Domains/Therapists/Actions/UpdateTherapistReminderDisplayNameAction.php` | **New** — persist + `IAuditLogService` |
| `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` | New cases: no override, with override, empty → account name |

### 5.2 Likely touch (audit UX parity)

| File | Change |
|---|---|
| `app/Domains/System_Loggings/Support/ActivityLabels.php` | Label for new action |
| `app/Domains/System_Loggings/Services/ActivityDescriptionResolver.php` | Human-readable description |
| `tests/Feature/Filament/Physio/SettingsPageTest.php` | Optional — save + gating tests |

### 5.3 Must not touch

- `users` table or `UpdateAuthenticatedUserProfileAction`
- Twilio Content Template SIDs or variable keys/order (`'1'`–`'5'` unchanged)
- `SendAppointmentReminderAction` (pass-through stays thin)

---

## 6. Phase 2 implementation notes (for implementer)

### 6.1 Form pre-fill vs persisted value

- **Display in input:** effective name = `reminder_display_name ?? fullName()` (never empty if account has a name).
- **Persist:** only when trimmed value differs from account `fullName()`; otherwise `null`.
- **Clear override:** save empty/whitespace → `null` → send path falls back to account name.

### 6.2 DDD layering

```
Settings (Filament) → UpdateTherapistReminderDisplayNameAction
  → ITherapistRepository::update() (or dedicated repository method)
  → IAuditLogService::log()
```

No resolution or normalization logic in `Settings.php` beyond validation and DTO construction.

### 6.3 Preview when no locations yet

Reminder preview card body shows empty state when `$previewLocation === null`, but the spec places the name field **above "Preview location"** inside the card. Decide in Phase 2 whether the name input is visible even without locations (recommended: yes — override is independent of clinic locations).

---

## 7. Verification plan (Phase 2)

### 7.1 New Pest tests

Add to `AppointmentReminderTest.php`:

1. No `reminder_display_name` → variables `['3']` = account `fullName()` (existing test `'Maya Haddad'` already covers default path).
2. `reminder_display_name = 'Dr. Maya'` → variables `['3']` = `'Dr. Maya'`.
3. Save empty string to profile → column `null` → send uses account name.

Optional Settings feature test: save override via Livewire, assert DB + preview property.

### 7.2 Regression

- Full `AppointmentReminderTest` suite: **20 tests** — must stay green.
- Two consecutive full Pest runs with exact counts before baseline acceptance (per task brief).

### 7.3 Manual

1. Settings → Appointment → Reminder preview shows account name pre-filled.
2. Type override → mockup "with …" line updates without reload.
3. Save → toast; account name fields unchanged on Profile tab.
4. Trigger reminder (or inspect queued job / recording channel) → Twilio variable `3` uses override.

---

## 8. Open questions for reviewer (non-blocking defaults)

| Question | Default if unanswered |
|---|---|
| Separate "Save reminder name" button vs combined with "Save preview location"? | Separate button/ action keeps concerns isolated; name save does not require a selected location |
| Show name field when starter plan hides preview? | Hidden with preview card (same `appointmentRemindersEnabled` gate) |
| Normalize override casing via `NameCasing`? | No — free-form display string; only trim + empty→null |

---

**STOP — Phase 1 complete. Awaiting review before Phase 2 implementation.**
