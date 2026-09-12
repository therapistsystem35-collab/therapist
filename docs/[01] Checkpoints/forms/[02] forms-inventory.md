# TheraLink — Forms / modals inventory (Phase 0)

**Date:** 2026-09-12  
**Phase:** 0 of `[01] forms-remediation-plan.md`  
**Decision (product):** **Pattern A for all modals** — no permanent exceptions. Custom shells (SurveyJS fill chrome, pain map, previews, storage quota, thank-you, etc.) must migrate to the Pattern A stack (`x-form-modal` for forms/views; `x-confirm-modal` only for confirm/alert/celebration within the same `tm-*` system).  
**Freeze:** Do not add any new non-Pattern-A modal. New work must use Pattern A + Loading Case 1.  
**Method:** Static scan of `resources/views/filament/**` + shared modal components (2026-09-12). Loading labels are from the **modal Blade itself** (parent page Alpine flags may still implement Case 1 — re-check when migrating).

### Legend

| Column | Meaning |
|--------|---------|
| **Shell** | `A` = `<x-form-modal>`; `confirm` = `<x-confirm-modal>`; `custom` = other overlay (must migrate → A or confirm) |
| **Loading** | `Case 1` = busy-button + `lock-when` in partial; `busy only` = busy-button without lock; `wire:loading` = raw Livewire; `none/parent` = no Case 1 markers in partial (may live on parent — verify) |
| **Validation** | Where rules live today |
| **Priority** | **P0** custom shell (must migrate); **P1** A/confirm but loading/UX gap; **P2** already A + Case 1 or read-only OK for later polish |
| **Target** | Always Pattern A stack |

### Counts

| Shell | Count |
|-------|------:|
| Pattern A (`x-form-modal`) | ~56 |
| `x-confirm-modal` | ~16 |
| **custom (P0 migrate)** | **~10** |
| **Total inventoried** | **~84** |

| Loading on partial | Count (approx.) |
|--------------------|----------------:|
| Case 1 | ~34 |
| none/parent | ~34 |
| busy only | ~5 |
| wire:loading | ~4 |

---

## P0 — Custom shells (migrate to Pattern A first)

| Modal / form | Panel | Shell | Loading | Validation source | Owner page / Livewire | Tests | Priority | Target |
|--------------|-------|-------|---------|-------------------|----------------------|-------|----------|--------|
| `adjust-storage-quota-modal` | Shared | custom | wire:loading | Page inline (`saveQuota`) | Admin Storage + `TherapistDetails` | `TherapistDetailsStorageTest`, `TherapistDetailsQuotaLimitTest` | P0 | A |
| `appointment-detail-modal` | Physio | custom | busy only | Page / Appointments | `Appointments`, appointments-chain | needs test | P0 | A |
| `subscribe-thank-you-modal` | Physio | custom | none/parent | n/a (success) | Subscription | `SubscriptionSubscribeFlowTest` | P0 | confirm (celebration) or A view |
| `exercise-attachment-preview-modal` | Physio | custom | none/parent | n/a (preview) | Exercise details | `ExercisesPageTest` | P0 | A (view) |
| `case-text-preview-modal` | Physio | custom | none/parent | n/a | `PatientCaseDetail` | needs test | P0 | A (view) |
| `session-text-preview-modal` | Physio | custom | none/parent | n/a | `CaseSessionPanel` | `CaseSessionEmbedTest` | P0 | A (view) |
| `pain-map-modal` | Physio | custom | busy only | Page / PainMap actions | `PatientCaseDetail` | `PainMapTest` | P0 | A |
| `fill-template-modal` | Physio | custom | busy only | Template fill Livewire | `PatientCaseDetail`, `CaseSessionPanel` | `CaseTemplateFillTest`, `SessionTemplateFillTest` | P0 | A (large — design SurveyJS inside `tm-*`) |
| `fill-template-modal-store` | Physio | custom | none/parent | Alpine store helper | same | same | P0 | fold into A shell |
| `ui/overlay/modal` | Shared | custom | n/a | generic component | unused by Pattern A path? | needs verify | P0 | delete or stop using |

---

## Admin — Pattern A / confirm

| Modal / form | Shell | Loading | Validation source | Owner | Tests | Priority | Target |
|--------------|-------|---------|-------------------|-------|-------|----------|--------|
| `AddTherapist` | A | Case 1 | Page `rules()` on `Therapists` | `Therapists` | `TherapistMinimalCreateTest` | P2 | A ✓ |
| `EditTherapist` | A | Case 1 | Page `rules()` on `TherapistDetails` | `TherapistDetails` | `TherapistDetailsEditTest` | P2 | A ✓ |
| `DeleteTherapistConfirm` | confirm | none/parent | n/a | `Therapists` | `AdminTherapistDeleteGuardTest` | P1 | confirm + Case 1 |
| `add-plan-subscription-modal` | A | Case 1 | Page | `TherapistDetails` | `TherapistDetailsSubscriptionAssignmentTest` | P2 | A ✓ |
| `add-manual-days-subscription-modal` | A | Case 1 | Page | `TherapistDetails` | same | P2 | A ✓ |
| `add-quota-limit-modal` | A | Case 1 | Page | `TherapistDetails` | `TherapistDetailsQuotaLimitTest` | P2 | A ✓ |
| `send-referral-gift-modal` | A | Case 1 | Page | `TherapistDetails` | `TherapistDetailsSubscriptionsTest` | P2 | A ✓ |
| `remove-quota-limit-confirm` | confirm | none/parent | n/a | `TherapistDetails` | `TherapistDetailsQuotaLimitTest` | P1 | confirm + Case 1 |
| `export-therapist-confirm` | confirm | none/parent | n/a | `TherapistDetails` | `TherapistDetailsExportTest` | P1 | confirm + Case 1 |
| `edit-payment-amount-modal` | A | Case 1 | Livewire table | Admin payments table | needs tighten | P2 | A ✓ |
| `add-subscription-plan-modal` | A | Case 1 | `SubscriptionPlans::rules()` | `SubscriptionPlans` | `SubscriptionPlansPageTest` | P2 | A ✓ |
| `edit-subscription-plan-modal` | A | Case 1 | same (+ Alpine draft) | Plans + PlanDetails | same | P2 | A ✓ |
| `edit-addon-catalog-modal` | A | Case 1 | Page | `SubscriptionPlans` | same | P2 | A ✓ |
| `add-discount-modal` | A | Case 1 | Page | `PlanDetails` | same | P2 | A ✓ |
| `view-discount-modal` | A | none/parent | n/a view | `PlanDetails` | same | P2 | A ✓ |
| `view-subscription-modal` | A | none/parent | n/a view | `PlanDetails` | same | P2 | A ✓ |
| `delete-subscription-plan-confirm` | confirm | none/parent | n/a | `PlanDetails` | same | P1 | confirm + Case 1 |
| `toggle-discount-status-confirm` | confirm | none/parent | n/a | `PlanDetails` | same | P1 | confirm + Case 1 |
| `add-patient-modal` | A | busy only | **inline** on `Patients` (rule bag `StorePhysioPatientRequest` exists but **unused** by Filament) | Admin `Patients` | `AdminPatientsPageTest` | P1 | A + Case 1; Phase 5 → rule bag |
| `create-admin-modal` | A | Case 1 | Page | `Admins` | `AdminsPageTest` | P2 | A ✓ |
| `edit-admin-modal` | A | Case 1 | Page | `Admins` | same | P2 | A ✓ |
| `add-admin-exercise-modal` | A | none/parent | Page / Alpine draft | Admin `Exercises` | needs Admin exercises test | P1 | A + Case 1 |
| `edit-admin-exercise-modal` | A | none/parent | Alpine draft | Admin `Exercises` | needs test | P1 | A + Case 1 |
| `edit-exercise-details-modal` | A | none/parent | Page | Admin exercise details | needs test | P2 | A + Case 1 if writes |
| `delete-exercise-details-confirm` | confirm | none/parent | n/a | same | needs test | P1 | confirm + Case 1 |
| `create-template-modal` | A | none/parent | `Templates::rules()` | Admin `Templates` | `TemplatesPageTest` | P1 | A + Case 1 |
| `edit-template-modal` | A | none/parent | same | same | same | P1 | A + Case 1 |
| `broadcast-notification-modal` | A | Case 1 | Page | Notifications | `AdminBroadcastNotificationTest` | P2 | A ✓ |
| `view-contact-submission-modal` | A | wire:loading | n/a view + actions | Contact submissions | `ContactSubmissionsPageTest` | P1 | A; Case 1 on actions |
| `system-activity-details-modal` | A | none/parent | n/a view | System activity | needs test | P2 | A ✓ |
| `view-system-error-modal` | A | none/parent | n/a view | System errors | `SystemErrorsPageTest` | P2 | A ✓ |

---

## Physio — Pattern A / confirm

| Modal / form | Shell | Loading | Validation source | Owner | Tests | Priority | Target |
|--------------|-------|---------|-------------------|-------|-------|----------|--------|
| `add-patient-modal` | A | Case 1 | **inline** on `PatientsList` (`StorePhysioPatientRequest` unused) | `PatientsList` | `PatientsListPageTest` | P2 shell / P1 Phase 5 | A ✓; unify rules |
| `create-case-modal` | A | none/parent | `StoreCaseRequest` | Patient profile / cases list | `PatientProfilePageTest` | P1 | A + Case 1 |
| `edit-case-list-modal` | A | Case 1 | `UpdateCaseRequest` | same | same | P2 | A ✓ |
| `edit-case-modal` | A | Case 1 | `UpdateCaseRequest` / case detail | `PatientCaseDetail` | needs test | P2 | A ✓ |
| `edit-case-notes-modal` | A | Case 1 | Page | `PatientCaseDetail` | needs test | P2 | A ✓ |
| `edit-case-discharge-modal` | A | Case 1 | Page | same | `DischargeSummaryTest` | P2 | A ✓ |
| `edit-case-activities-modal` | A | Case 1 | `UpdatePhysioPatientProfileRequest::caseDetailActivitiesRules` | same | needs test | P2 | A ✓ |
| `edit-case-referral-modal` | A | Case 1 | `…::caseDetailReferralRules` | same | `PatientCaseDetailReferralSaveTest` | P2 | A ✓ |
| `edit-case-referral-background-modal` | A | Case 1 | same family | same | same | P2 | A ✓ |
| `close-case-modal` | A | none/parent | Page | same | needs test | P1 | A + Case 1 |
| `assign-template-modal` | A | none/parent | Page | case detail / assigned templates | `CaseDocumentsAndTemplatesPagesTest` | P1 | A + Case 1 |
| `remove-assigned-template-modal` | A | none/parent | Page | same | same | P1 | A + Case 1 |
| `assign-template-success-modal` | confirm | none/parent | n/a | same | same | P1 | confirm (celebration) |
| `upload-case-document-modal` | A | Case 1 | Page | same | same | P2 | A ✓ |
| `upload-case-document-success-modal` | confirm | none/parent | n/a | same | same | P1 | confirm |
| `export-modal` | A | busy only | Page | Patient profile | needs test | P1 | A + Case 1 |
| `booking-appointment-form-modal` | A | Case 1 | Page | profile / appointments-chain | `PatientProfileBookingTest` | P2 | A ✓ |
| `activation-link-confirm-modal` | confirm | none/parent | n/a | profile | needs test | P1 | confirm + Case 1 |
| `deactivate-patient-confirm-modal` | confirm | none/parent | n/a | patients list | `PatientsListPageTest` | P1 | confirm + Case 1 |
| `reactivate-patient-confirm-modal` | confirm | none/parent | n/a | patients list | same | P1 | confirm + Case 1 |
| `delete-patient-confirm-modal` | confirm | none/parent | n/a | profile | same | P1 | confirm + Case 1 |
| `unlink-blocked-modal` | confirm | none/parent | n/a | profile | needs test | P1 | confirm |
| `guardian-handoff-confirm-modal` | confirm | none/parent | n/a | subjective-info | needs test | P1 | confirm + Case 1 |
| `appointment-form-modal` | A | none/parent | Page `Appointments` | `Appointments` | needs test | P1 | A + Case 1 |
| `location-form-modal` | A | none/parent | Page / Alpine draft | Physio `Settings` | needs test | P1 | A + Case 1 |
| `create-exercise-modal` | A | Case 1 | Page | Exercises / session panel | `ExercisesPageTest` | P2 | A ✓ |
| `exercise-form-modal` | A | Case 1 | Page | Exercises | same | P2 | A ✓ |
| `exercise-details-edit-modal` | A | none/parent | Page | Exercise details | same | P2 | A + Case 1 if writes |
| `exercise-upload-image-modal` | A | Case 1 | Page | same | `ExerciseDetailsImageUploadTest` | P2 | A ✓ |
| `exercise-delete-confirm-modal` | confirm | Case 1 | n/a | same | `ExercisesPageTest` | P2 | confirm ✓ |
| `create-transaction-modal` | A | Case 1 | `IncomeStatement::rules()` | Income Statement | `IncomeStatementPageTest` | P2 | A ✓ |
| `edit-transaction-modal` | A | Case 1 | same | same | same | P2 | A ✓ |
| `category-form-modal` | A | none/parent | Page | same | same | P1 | A + Case 1 |
| `category-delete-modal` | confirm | Case 1 | n/a | same | same | P2 | confirm ✓ |
| `cancel-subscription-modal` | A | wire:loading | Page | Subscription | `SubscriptionCancelFlowTest` | P1 | A + Case 1 |
| `subscribe-confirmation-modal` | A | wire:loading | Page | Subscription | `SubscriptionSubscribeFlowTest` | P1 | A + Case 1 |
| `add-session-exercise-modal` | A | Case 1 | `SessionFormRules` | `CaseSessionPanel` | `CaseSessionEmbedTest` | P2 | A ✓ |
| `add-session-payment-modal` | A | Case 1 | Page | same | `SessionPaymentQuickEntryTest` | P2 | A ✓ |
| `edit-session-modal` | A | Case 1 | `SessionFormRules` | same | `CaseSessionEmbedTest` | P2 | A ✓ |
| `template-survey-preview-modal` | A | Case 1 | n/a preview | Templates | `TemplateDetailsPageTest` / `PreviewTemplatePageTest` | P2 | A ✓ |

---

## Patient panel

| Modal / form | Shell | Loading | Validation source | Owner | Tests | Priority | Target |
|--------------|-------|---------|-------------------|-------|-------|----------|--------|
| Exercises list modal (inline in `case-detail.blade.php`) | A | verify parent | n/a / page | Patient `CaseDetail` | `CaseDetailProgressTest` | P1 | A + Case 1 if actions |
| Phone transfer confirm (inline in `profile.blade.php`) | confirm | verify parent | `UpdatePhysioPatientProfileRequest` / page | Patient `Profile` | `PatientProfilePageTest` | P1 | confirm + Case 1 |

---

## Shared components (used by Admin + Physio Settings)

| Modal / form | Shell | Loading | Validation | Owner | Tests | Priority | Target |
|--------------|-------|---------|------------|-------|-------|----------|--------|
| `settings-password-confirm-modal` | confirm | Case 1 | Settings page | Admin + Physio Settings | `SystemSettingsPageTest` | P2 | confirm ✓ |
| `settings-save-confirm-modal` | confirm | none/parent | Settings page | same | same | P1 | confirm + Case 1 |
| `devices-revoke-confirm-modal` | confirm | none/parent | Settings page | Physio Settings | needs test | P1 | confirm + Case 1 |
| `notification-detail-modal` | A | none/parent | n/a view | Shared notifications | `NotificationDetailModalTest` (Admin + Physio) | P2 | A ✓ |

---

## Not modal (note for Phase 5 / fat-pages — do not ignore)

| Surface | Pattern today | Validation | Note |
|---------|---------------|------------|------|
| Medical history add/edit/upload | Inline expand forms + Alpine draft (`medical-history.blade.php`) | `StoreMedicalHistoryRecordRequest` / `UpdateMedicalHistoryRecordRequest` | Not a modal; if product wants Pattern A, convert to A modals in a dedicated PR after P0 list |
| Subjective / profile section saves | Inline sections | `UpdatePhysioPatientProfileRequest` | Same — forms debt, not modal shell |

---

## Phase 3–5 work queues (from this inventory)

### Phase 1 (dead CSS) — ✅ done
- [x] Delete `public/css/filament/Admin/Pages/plan-modal.css` (unreferenced)

### Phase 2 (shared shell) — ✅ done
- [x] Panel-thematize `form-modal.css` + `loading.css` (`html:has(.fi-panel-*)`)
- [x] Document allowed shells (`x-form-modal` / `x-confirm-modal`)
- [x] Shared write confirms → `busy-button` (settings-save, devices-revoke)

### Phase 3 (Case 1 loading) — ✅ done
- [x] Pattern A / confirm write modals → `lock-when` + `busy-button` (no modal primary `wire:loading`)
- [x] Cancel/subscribe + contact delete converted off `wire:loading`
- [ ] Custom shells (storage quota, etc.) remain Phase 4

**Next:** Phase 4 — migrate remaining custom shells → Pattern A (P0 list).

### Phase 3 — Case 1 loading (already A/confirm, loading gap) — start small
1. Admin: `add-admin-exercise-modal`, `edit-admin-exercise-modal`, `create-template-modal`, `edit-template-modal`
2. Admin: `add-patient-modal` (busy only → full Case 1)
3. Admin confirms: therapist delete/export/quota, plan delete, discount toggle
4. Physio: `category-form-modal`, `appointment-form-modal`, `location-form-modal`, `create-case-modal`, `close-case-modal`, assign/remove template
5. Physio: `cancel-subscription-modal`, `subscribe-confirmation-modal` (`wire:loading` → Case 1)
6. Physio confirms without Case 1 (activation, deactivate/delete patient, guardian, success modals)
7. Shared: `settings-save-confirm`, `devices-revoke`

### Phase 4 — Custom → Pattern A (P0 list above)
Order suggestion (risk ascending):
1. `subscribe-thank-you-modal` → confirm celebration  
2. Preview modals (attachment / case text / session text) → A view  
3. `adjust-storage-quota-modal` → A  
4. `appointment-detail-modal` → A  
5. `pain-map-modal` → A  
6. `fill-template-modal` (+ store) → A (largest)

### Phase 5 — Validation
| Workflow | Today | Fix |
|----------|-------|-----|
| Add patient Admin + Physio | Inline arrays; `StorePhysioPatientRequest` orphaned | Wire both pages to one rule bag |
| Cases | `StoreCaseRequest` / `UpdateCaseRequest` | Keep; ensure no duplicate Page arrays |
| Medical history | Rule bags on page | Keep; extract only if duplicated |
| Sessions | `SessionFormRules` | Keep; finish shared use |
| Plans / finance / therapists / templates | Page `rules()` | Extract bag only if second caller appears |

---

## Freeze note (team)

> **All new and migrated modals use Pattern A.**  
> Allowed shells only: `<x-form-modal>` and `<x-confirm-modal>` (same `tm-*` / `form-modal.css` system).  
> No new custom overlays, or `$showModal` + `@if` mount. (`plan-modal.css` removed in Phase 1.)
> Submit actions use Loading Case 1 (`*Submitting` + `busy-button` + `lock-when`).

---

## Phase 0 exit criteria

- [x] Inventory covers Admin + Physio + Patient + Shared modals  
- [x] Every Phase 3–5 target has owner + test hint (or “needs test”)  
- [x] Product freeze: Pattern A for all (no SurveyJS/pain-map exceptions)  
- [ ] Optional: paste freeze blurb into PR template  

**Next:** Phase 4 — migrate remaining custom shells → Pattern A (P0 list).

---

*Living document — update a row when a modal migrates (change Shell/Loading/Priority).*
