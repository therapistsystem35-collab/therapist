

## Patient Creation Flow
**Two steps:**
1. Modal: first/middle/last name + DOB + gender + phone → creates patient
2. Redirect to profile page → therapist fills rest

**Rules:**
- Never store `age` — always calculate from `dob` via Carbon
- Auto-generate internal placeholder email for users table
- `file_no` auto-generated (`P-XXXXXXXXXX`)
- 3 DB operations wrapped in `DB::transaction` (user + patient + pivot)

---

## Patient Profile Page
**Page order:**
1. Header card (avatar, name, pills, stats, action buttons)
2. Patient Info *(editable)*
3. Referral & Diagnosis *(editable)*
4. Medication / Antecedents *(CRUD table)*
5. Note *(editable)*
6. Folders row

**Edit pattern** (all sections): Edit → inputs appear → Save/Cancel → toast

**Header pills:** File No | Phy Code | Age | Gender | Phone

---

## Display Rules (global)
| Rule | Value |
|---|---|
| Dates | `->format('M d, Y')` always |
| Age | `Carbon::parse(dob)->age` — show `—` if 0 or negative |
| Gender | Full word: Male / Female |
| Null values | Show `—` in gray `#9ca3af` |
| Card style | white bg, `border: 1px solid #e5e7eb`, `border-radius: 12px` |
| Page bg | `#f9fafb` |
| Primary blue | `#185FA5` |
| Toast | Green, auto-dismiss 3s |

---

## Static Folders Decision
**No custom folder creation** — folders are system-defined.

| Folder | Model | Color |
|---|---|---|
| Cases | `Injury` | Blue `#E6F1FB` |
| Medical History | `MedicalHistory` | Amber `#FAEEDA` |
| Surgical History | `SurgicalHistory` | Pink `#FBEAF0` |
| Rehabilitation | `PreviousRehabilation` | Teal `#E1F5EE` |
| Clinical Notes | notes | Purple `#EEEDFE` |
| Documents | `PatientDocument` | Gray `#F1EFE8` |

Click folder → navigate to dedicated page for that folder.

---

## Cases Module
**Key decision:** `Injury` model = Case. Don't create a new model.

- UI always says "Case" — never "Injury"
- Added `title` and `end_date` to injuries table
- Status: `active` (green) / `on_hold` (yellow) / `closed` (gray)
- `+ New Case` → centered modal dialog (not slide-over)
- Cases sorted: active first → on_hold → closed

---

## Page Flow
```
Patients List
  └── Patient Profile
        ├── Patient Info / Referral / Medication / Note
        └── Folders
              ├── Cases → Cases List → Case Detail
              │                           └── Session Detail
              │                                 └── Exercises CRUD
              ├── Medical History → CRUD page
              ├── Surgical History → CRUD page
              ├── Rehabilitation → CRUD page
              ├── Clinical Notes → (pending)
              └── Documents → (pending)
```

---

## Route Map
| Page | URL |
|---|---|
| Patient profile | `/physio-dashboard/patients/profile?patient_id=X` |
| Cases list | `/physio-dashboard/patients/cases?patient_id=X` |
| Case detail | `/physio-dashboard/patients/case?patient_id=X&case_id=Y` |
| Session detail | `/physio-dashboard/patients/session?patient_id=X&case_id=Y&session_id=Z` |
| Medical History | `/physio-dashboard/patients/medical-history?patient_id=X` |
| Surgical History | `/physio-dashboard/patients/surgical-history?patient_id=X` |
| Rehabilitation | `/physio-dashboard/patients/rehabilitation?patient_id=X` |

---

## Filament Panel Rules
- Panel ID: `physio`, path: `physio-dashboard`
- All patient pages: `$shouldRegisterNavigation = false`
- All patient pages need:
```php
public static function canAccess(): bool
{
    return auth()->user()?->isPhysioTherapist() ?? false;
}
```
- Pages auto-discovered via `discoverPages()` pointing to
  `app/Filament/Physio/Patients/Pages`

---

## Session Flow
Each case has multiple sessions (WorkoutSession).

**Session fields:** date, duration, pain before/after, progression, notes

**Session detail has:**
- Editable session info
- Exercises CRUD (from Exercise library)
- Documents (pending)

**Exercise CRUD uses:**
- `IExerciseRepository::allOrderedByName()` for dropdown
- `ISessionExerciseService` for add/update/remove

---

## DB Typos — Keep As-Is
| Typo | Location |
|---|---|
| `reffered_by` (double f) | `patients` table |
| `medicationm_name` (double m) | `medication_history` |
| `eequipment` (double e) | `session_exercise` pivot |
| `target_munscle` | `exercise` table |
| `difficulety_klevel` | `exercise` table |
| `alchohol_use` | `medical_history` — **dropped** (`2026_06_02_000003`) |
| `previous_rehabilation` | table + model name |

---

## Service Provider Bindings Summary
```
PatientServiceProvider:
  IPatientRepository, IPatientService
  IMedicationRepository, IMedicationService
  IMedicalHistoryRepository, IMedicalHistoryService
  ISurgicalHistoryRepository, ISurgicalHistoryService
  IRehabilitationRepository, IRehabilitationService

InjuryServiceProvider:
  IInjuryRepository, IInjuryService

SessionServiceProvider:
  ISessionRepository, ISessionService
  ISessionExerciseRepository, ISessionExerciseService
```

---

