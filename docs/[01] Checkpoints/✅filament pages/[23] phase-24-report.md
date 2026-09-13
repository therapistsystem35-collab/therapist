# Phase 24 Report — Remove `PatientFolderStore` stub (option 2)

**Date:** 2026-09-13  
**Reference:** `docs/[01] Checkpoints/✅filament pages/[01] phased-fat-pages-plan.md` (§ Phase 24)

---

## 1. Decision

**Option 2 — Delete the folder UI until product needs it.**

Rationale:
- `PatientFolderStore::all()` returned hard-coded fake ids (`1` / `2`) and names; sample items were already empty.
- `PatientProfile` loaded `$folders` but **never rendered them** in Blade — dead production path.
- `PatientFolder` was an empty table + inert “Add Note / Upload” chrome reachable only via direct URL.
- Persisting folders (option 1) would invent product schema without a consumer UI; a demo flag (option 3) would keep a non-product surface alive.

When product needs custom patient folders, add migration + Model + Repository + Service and a real UI — do not revive a stub catalog.

---

## 2. What shipped

| Change | Detail |
|---|---|
| Deleted | `PatientFolderStore.php`, `PatientFolder.php`, `patient-folder.blade.php` |
| `PatientProfile` | Removed unused `$folders` + store call |
| `PhysioStyleRegistry` | Dropped `PatientFolder` mapping |
| Shell | Removed `patient-folder` path from `data-physio-patient-flow` matcher |
| Tests | Mobile-flow smoke retargeted to `PatientProfile` |
| Seeder comment | “Patient folders” → “Patient record pages” |

---

## 3. Exit criteria

- [x] No hard-coded patient folder catalog in production UI.
- [x] Profile / record smoke green (`PatientProfilePageTest`, `PatientMobileFlowTest`).

---

## 4. Out of scope

- Greenfield folder persistence / CRUD.
- Redesign of real record sections (History, Intake, Cases, Documents) — unchanged.
