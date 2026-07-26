# Domain Architecture Reorganization — Addons + Devices — Recon

Date: 2026-07-26
Status: **STOP GATE 1 — awaiting approval, no files touched**

## Summary of key findings (read this first)

1. **Addons**: 20 files, single self-contained set. Proposed target is a mini-domain
   nested under Subscriptions: `App\Domains\Subscriptions\Addons\...`, preserving its
   internal `Actions/DTO/Enums/Interface/Models/Repositories/Services` layout as-is.
2. **Devices**: 8 files. **The anticipated "split in two" does not apply.** Every file
   in `app/Domains/Devices` is exclusively therapist-facing "my devices" list/revoke
   functionality, consumed only by `app/Filament/Physio/Pages/Settings.php` (the
   Physio panel Settings page) and bound only in `app/Providers/DevicesServiceProvider.php`.
   There is **zero** device-trust-token / "remember this device" / login-flow code
   inside `app/Domains/Devices` — that logic already lives in `App\Core\Auth`
   (`DeviceFingerprint` model, `DeviceDetectionService`,
   `ClearStaleDeviceFingerprintSessionsAction`), which the Devices domain merely
   *depends on* and which is already correctly placed in Core. So there is nothing to
   carve out into Core — the whole domain moves as one unit into Therapists:
   `App\Domains\Therapists\Devices\...`.
3. **No mixed-responsibility files found.** No file in Devices does both
   auth/session-security work and therapist-facing UI work — the reads confirmed each
   file has exactly one job (see 1b below). Nothing is being held back from the move
   plan on that basis.
4. Composer autoload needs no edit (`App\` → `app/` already covers new paths); a plain
   `composer dump-autoload` after the moves is sufficient.

---

## 1a. Full file inventory

### Addons (20 files, current namespace root `App\Domains\Addons`)

| File | Current namespace | Responsibility |
|---|---|---|
| `Actions/CancelTherapistAddonAction.php` | `...Addons\Actions` | Cancels a therapist's active add-on subscription (turns off auto-renew, stamps `cancelled_at`) |
| `Actions/MarkAddonPaymentPaidAction.php` | `...Addons\Actions` | Marks an `AddonPayment` as paid, guarding against re-marking refunded payments |
| `Actions/PurchaseTherapistAddonAction.php` | `...Addons\Actions` | Creates a new `TherapistAddon` + its initial `AddonPayment` inside a DB transaction |
| `Actions/UpdateAddonCatalogAction.php` | `...Addons\Actions` | Updates price/active flag on an `AddonCatalog` entry |
| `DTO/CancelTherapistAddonData.php` | `...Addons\DTO` | Input DTO for cancel action |
| `DTO/PurchaseTherapistAddonData.php` | `...Addons\DTO` | Input DTO for purchase action |
| `DTO/UpdateAddonCatalogData.php` | `...Addons\DTO` | Input DTO for catalog update action |
| `Enums/AddonStatus.php` | `...Addons\Enums` | `Active/Cancelled/Expired` status enum |
| `Interface/Repositories/IAddonCatalogRepository.php` | `...Addons\Interface\Repositories` | Contract for addon catalog persistence |
| `Interface/Repositories/IAddonPaymentRepository.php` | `...Addons\Interface\Repositories` | Contract for addon payment persistence |
| `Interface/Repositories/ITherapistAddonRepository.php` | `...Addons\Interface\Repositories` | Contract for therapist-addon persistence |
| `Interface/Services/IAddonAccessService.php` | `...Addons\Interface\Services` | Contract: "does therapist have an active addon by key" |
| `Models/AddonCatalog.php` | `...Addons\Models` | Eloquent model, table `addon_catalog` |
| `Models/AddonPayment.php` | `...Addons\Models` | Eloquent model for addon payments, casts status to `Subscriptions\Enums\PaymentStatus` |
| `Models/TherapistAddon.php` | `...Addons\Models` | Eloquent model linking a therapist to a catalog entry |
| `Repositories/AddonCatalogRepository.php` | `...Addons\Repositories` | Implements `IAddonCatalogRepository` |
| `Repositories/AddonPaymentRepository.php` | `...Addons\Repositories` | Implements `IAddonPaymentRepository` |
| `Repositories/TherapistAddonRepository.php` | `...Addons\Repositories` | Implements `ITherapistAddonRepository` |
| `Services/AddonAccessService.php` | `...Addons\Services` | Implements `IAddonAccessService` |
| `Services/AddonExpiryProcessingService.php` | `...Addons\Services` | Cron-driven expiry/renewal/notification processing, used by `ProcessAddonExpiryCommand` |

### Devices (8 files, current namespace root `App\Domains\Devices`)

| File | Current namespace | Responsibility | Classification |
|---|---|---|---|
| `Actions/RevokeDeviceSessionAction.php` | `...Devices\Actions` | Lets a therapist revoke *another* of their own device sessions from the Devices list; delegates to `Core\Auth\Actions\RevokeUserSessionsAction`, writes an audit log entry | Therapist-facing |
| `DTO/DeviceSessionData.php` | `...Devices\DTO` | Read-model DTO for one row in the therapist's device list (browser/OS/current/revocable + label) | Therapist-facing |
| `Exceptions/DeviceSessionNotRevocableException.php` | `...Devices\Exceptions` | Domain exception with 3 named constructors (current device / already logged out / not owned) | Therapist-facing |
| `Interface/Repositories/IDeviceSessionRepository.php` | `...Devices\Interface\Repositories` | Contract: active fingerprints for user / find one fingerprint for user | Therapist-facing |
| `Interface/Services/IDeviceSessionService.php` | `...Devices\Interface\Services` | Contract: list device sessions for user | Therapist-facing |
| `Repositories/DeviceSessionRepository.php` | `...Devices\Repositories` | Implements `IDeviceSessionRepository` by querying `Core\Auth\Models\DeviceFingerprint` | Therapist-facing |
| `Services/DeviceSessionService.php` | `...Devices\Services` | Implements `IDeviceSessionService`; calls `Core\Auth\Actions\ClearStaleDeviceFingerprintSessionsAction` before listing | Therapist-facing |
| `Support/IpAddressMasker.php` | `...Devices\Support` | Display-only IP masking helper for the Devices UI list | Therapist-facing |

**Classification result: 8/8 files are Therapist-facing. 0 files are auth/security. 0 files are mixed.**
No file is held back from the move plan — there's no ambiguous case to resolve.

The actual auth/session-security device code already lives in Core and is **not
part of this move** (listed here only for traceability, since Devices code depends on it):
- `app/Core/Auth/Models/DeviceFingerprint.php`
- `app/Core/Auth/Services/DeviceDetectionService.php`
- `app/Core/Auth/Actions/ClearStaleDeviceFingerprintSessionsAction.php`
- `app/Core/Auth/Actions/RevokeUserSessionsAction.php`

---

## 1b. Devices classification (detail)

Grep for trust-token / "remember this device" concepts anywhere in `app/` returned
zero matches. There is no persistent device-trust/"remember me" feature in this
codebase today — only:
- Ephemeral per-login `DeviceFingerprint` rows (Core/Auth) used for the active-device
  list and session revocation, and
- The therapist-facing read/revoke UI over those rows (`Domains/Devices`, moving to
  Therapists).

No splitting decision is needed since nothing mixes the two concerns.

---

## 1c. Reference map — every file needing an import/namespace update

### Addons references (outside the domain's own internal cross-references, which are covered by the move itself)

| File | Line(s) | What it imports |
|---|---|---|
| `app/Domains/Subscriptions/Services/ExpiryNoticeService.php` | 7-9 | `Addons\Enums\AddonStatus`, `Addons\Interface\Repositories\ITherapistAddonRepository`, `Addons\Models\TherapistAddon` |
| `app/Filament/Admin/Pages/Therapist/TherapistDetails.php` | 14-22 | 3 Actions, 2 DTOs, `AddonStatus`, `TherapistAddon`, `IAddonPaymentRepository`, `ITherapistAddonRepository` |
| `app/Filament/Physio/Pages/Subscription.php` | 7-12 | 2 Actions, 2 DTOs, `IAddonCatalogRepository`, `ITherapistAddonRepository` |
| `app/Filament/Admin/Pages/SubscriptionPlans.php` | 7-10 | `UpdateAddonCatalogAction`, `UpdateAddonCatalogData`, `IAddonCatalogRepository`, `AddonCatalog` |
| `app/Livewire/AiAssistantWidget.php` | 7 | `IAddonAccessService` |
| `app/Console/Support/ExpiryQaAccountProvisioner.php` | 7-10 | `AddonStatus`, `AddonCatalog`, `AddonPayment`, `TherapistAddon` |
| `app/Console/Commands/ProcessAddonExpiryCommand.php` | 7 | `AddonExpiryProcessingService` |
| `app/Providers/AppServiceProvider.php` | 173, 174, 178, 179, 183, 184, 188, 189 | 4 interface→implementation bindings |
| `database/seeders/AddonCatalogSeeder.php` | 7 | `AddonCatalog` |
| `tests/Feature/Filament/Admin/TherapistDetailsAiAddonTest.php` | 5-12 | 2 Actions, 2 DTOs, `AddonStatus`, `AddonCatalog`, `TherapistAddon`, `AddonAccessService` |
| `tests/Feature/Addons/ProcessAddonExpiryCommandTest.php` | 5-7 | `AddonStatus`, `AddonCatalog`, `TherapistAddon` |
| `tests/Feature/Filament/Admin/SubscriptionPlansPageTest.php` | 5 | `AddonCatalog` |
| `tests/Feature/Subscriptions/LockedTherapistJobGatingTest.php` | 5-7 | `AddonStatus`, `AddonCatalog`, `TherapistAddon` |
| `tests/Feature/Filament/Physio/SubscriptionPageTest.php` | 5, 413, 416, 418, 438, 444 | `AddonCatalog` (import) + 5 fully-qualified `\App\Domains\Addons\...` references inline |
| `tests/Unit/Domains/Addons/UpdateAddonCatalogActionTest.php` | 5-7 | `UpdateAddonCatalogAction`, `UpdateAddonCatalogData`, `AddonCatalog` |
| `tests/Feature/Livewire/AiAssistantWidgetAccessTest.php` | 5-7 | `AddonCatalog`, `TherapistAddon`, `AddonStatus` |
| `tests/Unit/Domains/Addons/AddonAccessServiceTest.php` | 5-8 | `AddonStatus`, `AddonCatalog`, `TherapistAddon`, `AddonAccessService` |
| `tests/Feature/Subscriptions/ExpiryNoticeFlowTest.php` | 5-7 | `AddonStatus`, `AddonCatalog`, `TherapistAddon` |

No Blade view, route file, config file, or factory references `Domains\Addons`.
Migrations (`2026_07_23_120002/3/4/5_*`) are plain Schema-builder classes with no
namespace reference to the domain — untouched.

### Devices references

| File | Line(s) | What it imports |
|---|---|---|
| `app/Filament/Physio/Pages/Settings.php` | 7-9 | `RevokeDeviceSessionAction`, `DeviceSessionNotRevocableException`, `IDeviceSessionService` |
| `app/Providers/DevicesServiceProvider.php` | 7-10 | `IDeviceSessionRepository`, `IDeviceSessionService`, `DeviceSessionRepository`, `DeviceSessionService` (registers both bindings) |
| `tests/Unit/Domains/Devices/Services/DeviceSessionServiceTest.php` | 6 | `IDeviceSessionService` |
| `tests/Unit/Domains/Devices/Actions/RevokeDeviceSessionActionTest.php` | 8-9 | `RevokeDeviceSessionAction`, `DeviceSessionNotRevocableException` |

No Blade view has a fully-qualified `Domains\Devices` reference — the word "Devices"
in `resources/views/filament/physio/pages/settings.blade.php:415` is just a UI
heading string (`<h2>Devices</h2>`), not a class reference. No config/route/factory
references.

---

## 1d. Existing Core / Therapists / Subscriptions conventions observed

- `app/Core/Auth/` already mixes Models, Actions, Services, Middleware, Jobs,
  Listeners, Exceptions, Http, Responses, Support flatly — this is where the
  device-fingerprint/session auth code already lives (see above). No new Core
  subfolder is needed for this task since nothing is moving into Core.
- Domain layer subfolder convention is consistently:
  `Actions/`, `DTO/` (or `DTOs/`), `Enums/`, `Interface/Repositories/`,
  `Interface/Services/`, `Models/`, `Repositories/`, `Services/`, plus ad hoc
  `Support/`, `Exceptions/`, `Events/`, `Listeners/`.
- **Sub-feature grouping precedent** exists in two places today:
  `Domains/Patients/{Actions,DTO}/{Medication,SurgicalHistory,Rehabilitation,...}/`
  and `Domains/Notifications/{Enums,Events,Messages,Routing/Rules}/{Clinical,Discipline,System}/`.
  In both cases, the sub-grouping folder sits **inside each layer folder**
  (e.g. `Actions/Medication/CreateMedicationAction.php`), and `Interface/` and
  `Models/` are never sub-grouped — interfaces and models stay flat with
  descriptive/prefixed class names.
- Service bindings: `Addons`, `Subscriptions`, `Therapists`, `Notifications`
  (partially) all bind inline inside `app/Providers/AppServiceProvider.php`.
  `Devices` is the one exception — it has its own dedicated
  `app/Providers/DevicesServiceProvider.php`, registered in
  `bootstrap/providers.php`.

---

## 1e. Dependency direction check

- **Addons** is already depended on directly by things outside `Domains/Subscriptions`
  today: `Filament/Admin/Pages/Therapist/TherapistDetails.php`,
  `Filament/Physio/Pages/Subscription.php`, `Filament/Admin/Pages/SubscriptionPlans.php`,
  `Livewire/AiAssistantWidget.php`, `Console/Commands/ProcessAddonExpiryCommand.php`,
  `Console/Support/ExpiryQaAccountProvisioner.php`, `database/seeders/AddonCatalogSeeder.php`.
  All of these are presentation/console/seed layer, not another Domain — so nesting
  Addons under Subscriptions doesn't create a Domain→Domain layering violation, it's
  the same shape of dependency Subscriptions itself already has from those callers.
- **Devices** is depended on directly only by `Filament/Physio/Pages/Settings.php`
  (presentation layer) and its own `DevicesServiceProvider`. Moving it under
  Therapists is a pure namespace change with no new cross-domain dependency created.
- Internally, `Addons` already depends on `Subscriptions\Enums\PaymentStatus` (3
  files) — moving Addons into Subscriptions makes this an intra-domain reference
  instead of a cross-domain one, which is a net simplification (not a logic change,
  just a consequence of the relocation).
- `Devices` already depends on `Core\Auth\Models\DeviceFingerprint`,
  `Core\Auth\Actions\ClearStaleDeviceFingerprintSessionsAction`,
  `Core\Auth\Actions\RevokeUserSessionsAction`, and
  `Domains\System_Loggings\Interface\Services\IAuditLogService`. Moving Devices into
  Therapists keeps all of these as-is (Therapists → Core and Therapists →
  System_Loggings dependencies already exist elsewhere in the codebase).

---

## Proposed exact target namespace mapping

### Addons → `App\Domains\Subscriptions\Addons\*`

| Old path | New path |
|---|---|
| `app/Domains/Addons/Actions/CancelTherapistAddonAction.php` | `app/Domains/Subscriptions/Addons/Actions/CancelTherapistAddonAction.php` |
| `app/Domains/Addons/Actions/MarkAddonPaymentPaidAction.php` | `app/Domains/Subscriptions/Addons/Actions/MarkAddonPaymentPaidAction.php` |
| `app/Domains/Addons/Actions/PurchaseTherapistAddonAction.php` | `app/Domains/Subscriptions/Addons/Actions/PurchaseTherapistAddonAction.php` |
| `app/Domains/Addons/Actions/UpdateAddonCatalogAction.php` | `app/Domains/Subscriptions/Addons/Actions/UpdateAddonCatalogAction.php` |
| `app/Domains/Addons/DTO/CancelTherapistAddonData.php` | `app/Domains/Subscriptions/Addons/DTO/CancelTherapistAddonData.php` |
| `app/Domains/Addons/DTO/PurchaseTherapistAddonData.php` | `app/Domains/Subscriptions/Addons/DTO/PurchaseTherapistAddonData.php` |
| `app/Domains/Addons/DTO/UpdateAddonCatalogData.php` | `app/Domains/Subscriptions/Addons/DTO/UpdateAddonCatalogData.php` |
| `app/Domains/Addons/Enums/AddonStatus.php` | `app/Domains/Subscriptions/Addons/Enums/AddonStatus.php` |
| `app/Domains/Addons/Interface/Repositories/IAddonCatalogRepository.php` | `app/Domains/Subscriptions/Addons/Interface/Repositories/IAddonCatalogRepository.php` |
| `app/Domains/Addons/Interface/Repositories/IAddonPaymentRepository.php` | `app/Domains/Subscriptions/Addons/Interface/Repositories/IAddonPaymentRepository.php` |
| `app/Domains/Addons/Interface/Repositories/ITherapistAddonRepository.php` | `app/Domains/Subscriptions/Addons/Interface/Repositories/ITherapistAddonRepository.php` |
| `app/Domains/Addons/Interface/Services/IAddonAccessService.php` | `app/Domains/Subscriptions/Addons/Interface/Services/IAddonAccessService.php` |
| `app/Domains/Addons/Models/AddonCatalog.php` | `app/Domains/Subscriptions/Addons/Models/AddonCatalog.php` |
| `app/Domains/Addons/Models/AddonPayment.php` | `app/Domains/Subscriptions/Addons/Models/AddonPayment.php` |
| `app/Domains/Addons/Models/TherapistAddon.php` | `app/Domains/Subscriptions/Addons/Models/TherapistAddon.php` |
| `app/Domains/Addons/Repositories/AddonCatalogRepository.php` | `app/Domains/Subscriptions/Addons/Repositories/AddonCatalogRepository.php` |
| `app/Domains/Addons/Repositories/AddonPaymentRepository.php` | `app/Domains/Subscriptions/Addons/Repositories/AddonPaymentRepository.php` |
| `app/Domains/Addons/Repositories/TherapistAddonRepository.php` | `app/Domains/Subscriptions/Addons/Repositories/TherapistAddonRepository.php` |
| `app/Domains/Addons/Services/AddonAccessService.php` | `app/Domains/Subscriptions/Addons/Services/AddonAccessService.php` |
| `app/Domains/Addons/Services/AddonExpiryProcessingService.php` | `app/Domains/Subscriptions/Addons/Services/AddonExpiryProcessingService.php` |

Rationale: this is the literal example given in the task brief, keeps the Addons
subtree cohesive as a single unit (minimizing risk vs. redistributing files across
Subscriptions' existing layer folders), and is a legitimate reading of the "sub-feature
nesting" convention already used elsewhere — the difference is this nests one level
higher (whole subtree) rather than per-layer, because Addons is a large cohesive
cluster (20 files across 7 layers) rather than a few extra Action/DTO files bolted onto
an existing layer, unlike the Patients/Notifications precedent.
**Alternative considered and rejected by default:** merge flat into
`Subscriptions/{Actions,DTO,Enums,Interface/Repositories,Interface/Services,Models,Repositories,Services}/Addons/*`,
mirroring the Patients/Notifications per-layer sub-grouping exactly. This is more
consistent with precedent but scatters 20 files across 7 already-populated folders
instead of keeping them as one reviewable unit. **Flagging for your explicit choice
at this gate** — proceeding with the cohesive-subtree option above unless you prefer
the per-layer-scatter alternative.

### Devices → `App\Domains\Therapists\Devices\*`

| Old path | New path |
|---|---|
| `app/Domains/Devices/Actions/RevokeDeviceSessionAction.php` | `app/Domains/Therapists/Devices/Actions/RevokeDeviceSessionAction.php` |
| `app/Domains/Devices/DTO/DeviceSessionData.php` | `app/Domains/Therapists/Devices/DTO/DeviceSessionData.php` |
| `app/Domains/Devices/Exceptions/DeviceSessionNotRevocableException.php` | `app/Domains/Therapists/Devices/Exceptions/DeviceSessionNotRevocableException.php` |
| `app/Domains/Devices/Interface/Repositories/IDeviceSessionRepository.php` | `app/Domains/Therapists/Devices/Interface/Repositories/IDeviceSessionRepository.php` |
| `app/Domains/Devices/Interface/Services/IDeviceSessionService.php` | `app/Domains/Therapists/Devices/Interface/Services/IDeviceSessionService.php` |
| `app/Domains/Devices/Repositories/DeviceSessionRepository.php` | `app/Domains/Therapists/Devices/Repositories/DeviceSessionRepository.php` |
| `app/Domains/Devices/Services/DeviceSessionService.php` | `app/Domains/Therapists/Devices/Services/DeviceSessionService.php` |
| `app/Domains/Devices/Support/IpAddressMasker.php` | `app/Domains/Therapists/Devices/Support/IpAddressMasker.php` |

Same cohesive-subtree rationale as Addons, for consistency between the two moves in
this same task. No split decision needed (see 1b — 8/8 files are therapist-facing).

**No files are excluded from this mapping** — there were no mixed-responsibility
or ambiguous files found in either domain.

---

## ServiceProvider / binding changes needed

1. `app/Providers/AppServiceProvider.php` lines 172-190: update 4 bindings'
   `use`-equivalent fully-qualified class strings from `App\Domains\Addons\...` to
   `App\Domains\Subscriptions\Addons\...`. No structural change — bindings stay
   inline in `AppServiceProvider` exactly as today.
2. `app/Providers/DevicesServiceProvider.php`: update its 4 `use` imports from
   `App\Domains\Devices\...` to `App\Domains\Therapists\Devices\...`. **Decision
   needed:** keep this as its own dedicated provider file (minimal-diff option,
   matches "just point bindings at new namespaces") vs. fold these 2 bindings into
   `AppServiceProvider` alongside the other Therapists bindings and delete the
   provider + its `bootstrap/providers.php` entry (more consistent with how
   Therapists/Addons/Subscriptions bindings are otherwise all inline, but is a
   structural change beyond a pure rename). **Default: keep `DevicesServiceProvider`
   as-is, only update its imports** — flagging the inconsistency as a separate
   note, not fixing it in this task, per the "don't refactor while you're in here"
   rule. Let me know if you'd rather consolidate it.
3. `bootstrap/providers.php`: no change either way under the default option (provider
   class name/path is untouched, since it lives outside `app/Domains`).

## Test file handling

Test files listed in the reference map need their `use`/FQCN imports updated in
place. **Default: test file paths are NOT relocated** (e.g.
`tests/Unit/Domains/Addons/*` stays at that path, `tests/Unit/Domains/Devices/*`
stays at that path) — only the import statements inside them change. Moving test
directories to mirror the new domain structure is a reasonable follow-up but is
extra churn beyond what this task requires; flagging in case you'd prefer test
directories moved too (e.g. `tests/Unit/Domains/Addons` →
`tests/Unit/Domains/Subscriptions/Addons`).

## Note for later (not fixed in this task)

`Devices` is the only domain with a dedicated single-purpose `ServiceProvider`
while `Addons`/`Subscriptions`/`Therapists` bind inline in `AppServiceProvider` —
worth a follow-up cleanup someday, not touched here per the move-only scope.
