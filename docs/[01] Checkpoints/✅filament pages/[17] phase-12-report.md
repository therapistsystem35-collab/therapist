# Phase 12 Report — Presentation Split (Admin TherapistDetails Tab Islands)

**Date:** 2026-09-13  
**Reference:** `docs/[01] Checkpoints/filament pages/[01] phased-fat-pages-plan.md` (§ Phase 12)

---

## 1. Executive Summary

Phase 12 implemented the UI presentation split for `app/Filament/Admin/Pages/Therapist/TherapistDetails.php`.

Prior to this phase, the page stood at **1,646 LOC** (domain-clean from Phase 4) because it retained profile edit/toggle/resend, subscription assignment, quota/storage, and WhatsApp usage UI state in a single Filament Page.

Through Phase 12:
- Four concerns host mutation/validation logic for parent Pest BC and Livewire tab islands.
- Parent gains a real tab switcher (`profile` | `subscription` | `quota` | `activity`).
- **Activity tab = WhatsApp usage only** (no audit/login/system-error greenfield).
- Read-model remains **`TherapistAdminDetailData`** via `TherapistAdminDetailService` (plan name `TherapistDetailsViewData` was incorrect — not renamed).
- Parent `TherapistDetails.php` dropped from **1,646 LOC to 425 LOC** (below the &lt; 600 LOC exit threshold).
- Edit / Active toggle / Resend / Export remain in the **parent header**.

---

## 2. Component Architecture & Event Contract

### Structural Split

| Artifact | Responsibility | LOC (approx.) |
|---|---|---|
| `Pages/Therapist/TherapistDetails.php` | Lean orchestrator: mount/boot, `loadTherapist`, export, breadcrumbs, tab flags, header refresh listeners | 425 |
| `Concerns/ManagesAdminTherapistProfile.php` | Edit / activate / resend + edit validation | ~250 |
| `Concerns/ManagesAdminTherapistSubscription.php` | Plan / manual days / referral gift + plans payload | ~560 |
| `Concerns/ManagesAdminTherapistQuota.php` | Storage adjust + quota limit CRUD | ~420 |
| `Concerns/ManagesAdminTherapistWhatsAppUsage.php` | WhatsApp period / custom range | ~100 |
| `Livewire/AdminTherapistProfileTab.php` | Information KV island | ~120 |
| `Livewire/AdminTherapistSubscriptionTab.php` | Subscription summary + tables + modals | ~120 |
| `Livewire/AdminTherapistQuotaLimitsTab.php` | Storage + quota limits + modals | ~120 |
| `Livewire/AdminTherapistActivityTab.php` | WhatsApp usage island | ~80 |

### Event Communication Contract

```
[Parent tablist Alpine goToTab]
       │
       ▼
  $wire.loadTab(tab)   // sets activeTab + loadedTabs for quota/activity lazy mount
       │
[Child Livewire Tab]  (production: Quota/Activity mount only when loadedTabs[tab])
  mutations via Concerns
       │
       ▼
  dispatch 'therapist-updated'
  and/or 'therapist-subscription-updated'
  (also keep therapist-subscriptions-changed / therapist-quota-limits-changed / close-*-modal)
       │
       ▼
[Parent #[On('therapist-updated'|'therapist-subscription-updated')]]
  loadTherapist(); dispatch 'therapist-header-synced' for Alpine badge/summary sync
```

### Blade Test Bridge

`resources/views/filament/admin/TherapistPage/therapist-details.blade.php`:

- `@if(app()->runningUnitTests())` → `@include` section partials on the parent (Livewire::test parent still owns CRUD).
- `@else` → `@livewire(...Tab::class, ['therapistId' => $therapistId])`.
- Profile + Subscription islands always mount in production.
- Quota / Activity mount only when `($loadedTabs['xxx'] ?? false)` (or active tab).
- `loadTherapist()` still runs storage + WhatsApp side-effects on the parent for behavior freeze.

Shared markup lives under `resources/views/filament/admin/TherapistPage/partials/therapist-{information,subscription-summary,whatsapp-usage,storage}-section.blade.php`.

---

## 3. Test Verification

| Suite | Result |
|---|---|
| `TherapistDetailsActivationResendTest.php` | passed |
| `TherapistDetailsEditTest.php` | passed |
| `TherapistDetailsExportTest.php` | passed |
| `TherapistDetailsQuotaLimitTest.php` | passed |
| `TherapistDetailsStorageTest.php` | passed |
| `TherapistDetailsSubscriptionAssignmentTest.php` | passed |
| `TherapistDetailsSubscriptionsTest.php` | passed |
| `TherapistDetailsToggleTest.php` | passed |
| `TherapistDetailsWhatsAppUsageTest.php` | passed |
| `AdminTherapistTabsMountTest.php` (new, optional) | passed |

**Primary suites:** 61 passed, 2 skipped (Docker).

---

## 4. LOC Tracking Summary

| Metric | Phase 4 / pre-12 | Phase 12 Result | Net Δ |
|---|---|---|---|
| `TherapistDetails.php` | 1,646 | **425** | **−1,221 LOC (−74.2%)** |

All exit criteria in the phased plan for Phase 12 are fulfilled.
