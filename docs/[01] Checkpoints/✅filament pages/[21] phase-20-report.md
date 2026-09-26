# Phase 20 Report — Presentation Split (Admin Therapists list)

**Date:** 2026-09-13  
**Reference:** `docs/[01] Checkpoints/filament pages/[01] phased-fat-pages-plan.md` (§ Phase 20)

---

## 1. Executive Summary

Phase 20 thinned `app/Filament/Admin/Pages/Therapist/Therapists.php` from **803 LOC to 395 LOC** (below the &lt; 500 LOC exit bar).

Create-with-subscription was already Action-backed (`CreateTherapistAction` → `CreateTherapistWithSubscriptionAction`). Remaining bulk was Pattern A create validation/plans payload plus an orphaned list-page `updateTherapist` used by Pest. Filters already called `TherapistService`.

**Shipped:**
- `ManagesAdminTherapistCreate` (create + plans payload + `updateTherapist` for Pest dual-host)
- Nested `AdminTherapistCreateModal` + `runningUnitTests()` Blade bridge
- `admin-therapist-directory-changed` refresh + Alpine `therapistCreateWire()`

**Not invented:** edit drawer on the list (edit stays on TherapistDetails).

---

## 2. Architecture

| Artifact | Role | LOC |
|---|---|---|
| `Pages/Therapist/Therapists.php` | Filters, table, toggle, delete, dual-host Concern | 395 |
| `Concerns/ManagesAdminTherapistCreate.php` | Create/update form + plans payload | 455 |
| `Livewire/AdminTherapistCreateModal.php` | Thin shell + `open-admin-add-therapist` | ~70 |

```
Alpine openCreateTherapistModal
  → Livewire.dispatch('open-admin-add-therapist')
Child submitNewTherapist → CreateTherapistAction
  → close-create-therapist-modal + admin-therapist-directory-changed
Parent #[On] → resetPage()
```

---

## 3. Tests

| Suite | Result |
|---|---|
| `AdminTherapistCreateModalTest` | 3 passed |
| `TherapistMinimalCreateTest` | 8 passed |
| `TherapistsListFiltersTest` | 8 passed |
| (+ prior custom terms / delete guard smoke in earlier run) | green |

Also set Livewire error bag on create validation failure so phone-error UX / Pest `assertHasErrors` stay correct.

---

## 4. LOC

| Metric | Before | After | Δ |
|---|---|---|---|
| `Therapists.php` | 803 | **395** | **−408 (−51%)** |
