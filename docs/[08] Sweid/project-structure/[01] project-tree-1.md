# File Tree: therapist-system

**Generated:** 5/27/2026, 2:33:41 PM
**Root Path:** `c:\Users\Ali\Desktop\therapist-system`

```
├── 📁 .github
│   └── 📁 workflows
│       ├── ⚙️ lint.yml
│       └── ⚙️ tests.yml
├── 📁 app
│   ├── 📁 Console
│   │   └── 📁 Commands
│   │       ├── 🐘 EncryptExistingPatientData.php
│   │       └── 🐘 MigratePhoneToUsers.php
│   ├── 📁 Core
│   │   ├── 📁 Auth
│   │   │   ├── 📁 Middleware
│   │   │   │   ├── 🐘 EnsureUserIsAdmin.php
│   │   │   │   ├── 🐘 EnsureUserIsPhysioTherapist.php
│   │   │   │   ├── 🐘 FilamentRedirectToLogin.php
│   │   │   │   ├── 🐘 PreventDoubleLoginSubmission.php
│   │   │   │   └── 🐘 RedirectAuthenticatedUsersByRole.php
│   │   │   ├── 📁 Models
│   │   │   │   ├── 🐘 DeviceFingerprint.php
│   │   │   │   └── 🐘 Session.php
│   │   │   ├── 📁 Responses
│   │   │   │   ├── 🐘 LoginResponse.php
│   │   │   │   └── 🐘 TwoFactorLoginResponse.php
│   │   │   └── 📁 Services
│   │   │       ├── 🐘 CreateNewUser.php
│   │   │       ├── 🐘 DeviceDetectionService.php
│   │   │       ├── 🐘 LoginAttemptService.php
│   │   │       ├── 🐘 LoginIdempotency.php
│   │   │       ├── 🐘 PasswordValidationRules.php
│   │   │       └── 🐘 ResetUserPassword.php
│   │   ├── 📁 ExceptionHandling
│   │   │   └── 🐘 SystemErrorReporter.php
│   │   ├── 📁 Filament
│   │   ├── 📁 Patient
│   │   │   └── 📁 Repositories
│   │   └── 📁 Support
│   │       ├── 📁 Rules
│   │       │   └── 🐘 ValidUserRole.php
│   │       ├── 📁 Traits
│   │       │   ├── 🐘 AuthorizesPhysioPatientAccess.php
│   │       │   └── 🐘 DecryptsRouteIds.php
│   │       ├── 🐘 ByteFormatter.php
│   │       └── 🐘 EncryptedId.php
│   ├── 📁 Domains
│   │   ├── 📁 Accountings
│   │   │   └── 📁 Models
│   │   ├── 📁 Analytics
│   │   │   └── 📁 Models
│   │   ├── 📁 Appointments
│   │   │   ├── 📁 DTO
│   │   │   │   ├── 🐘 CreateAppointmentData.php
│   │   │   │   └── 🐘 UpdateAppointmentData.php
│   │   │   ├── 📁 Enums
│   │   │   │   ├── 🐘 AppointmentStatus.php
│   │   │   │   └── 🐘 AppointmentType.php
│   │   │   ├── 📁 Interface
│   │   │   │   ├── 📁 Repositories
│   │   │   │   │   └── 🐘 IAppointmentRepository.php
│   │   │   │   └── 📁 Services
│   │   │   │       └── 🐘 IAppointmentService.php
│   │   │   ├── 📁 Models
│   │   │   │   └── 🐘 AppointmentSchedule.php
│   │   │   └── 📁 Repositories
│   │   │       └── 🐘 AppointmentRepository.php
│   │   ├── 📁 Exercises
│   │   │   ├── 📁 Actions
│   │   │   │   ├── 🐘 CreateExerciseAction.php
│   │   │   │   ├── 🐘 DeleteExerciseAction.php
│   │   │   │   └── 🐘 UpdateExerciseAction.php
│   │   │   ├── 📁 DTO
│   │   │   │   ├── 🐘 CreateExerciseData.php
│   │   │   │   ├── 🐘 DeleteExerciseData.php
│   │   │   │   └── 🐘 UpdateExerciseData.php
│   │   │   ├── 📁 Events
│   │   │   │   ├── 🐘 ExerciseCreated.php
│   │   │   │   ├── 🐘 ExerciseDeleted.php
│   │   │   │   └── 🐘 ExerciseUpdated.php
│   │   │   ├── 📁 Exceptions
│   │   │   │   └── 🐘 ExerciseCannotBeDeleted.php
│   │   │   ├── 📁 Interface
│   │   │   │   └── 📁 Repositories
│   │   │   │       └── 🐘 IExerciseRepository.php
│   │   │   ├── 📁 Models
│   │   │   │   ├── 🐘 Exercise.php
│   │   │   │   └── 🐘 ExerciseImage.php
│   │   │   ├── 📁 Policies
│   │   │   │   └── 🐘 ExercisePolicy.php
│   │   │   ├── 📁 Presenters
│   │   │   │   ├── 🐘 AdminExerciseSessionUsageRowPresenter.php
│   │   │   │   ├── 🐘 AdminExerciseSessionUsageStatsPresenter.php
│   │   │   │   ├── 🐘 ExerciseLibraryRowPresenter.php
│   │   │   │   └── 🐘 PhysioExerciseSessionUsageRowPresenter.php
│   │   │   ├── 📁 Repositories
│   │   │   │   └── 🐘 ExerciseRepository.php
│   │   │   └── 📁 Support
│   │   │       ├── 🐘 ExerciseBodyAreas.php
│   │   │       ├── 🐘 ExerciseDifficultyLevels.php
│   │   │       └── 🐘 ExerciseTargetMuscles.php
│   │   ├── 📁 Injuries
│   │   │   ├── 📁 Actions
│   │   │   │   ├── 🐘 CloseCaseAction.php
│   │   │   │   ├── 🐘 CreateCaseAction.php
│   │   │   │   ├── 🐘 DeleteCaseAction.php
│   │   │   │   ├── 🐘 DeleteInjuryDocumentAction.php
│   │   │   │   ├── 🐘 UpdateCaseAction.php
│   │   │   │   ├── 🐘 UploadInjuryDocumentAction.php
│   │   │   │   └── 🐘 UploadInjuryDocumentFileAction.php
│   │   │   ├── 📁 DTO
│   │   │   │   ├── 🐘 CreateCaseData.php
│   │   │   │   ├── 🐘 UpdateCaseData.php
│   │   │   │   ├── 🐘 UploadInjuryDocumentData.php
│   │   │   │   └── 🐘 UploadInjuryDocumentFileData.php
│   │   │   ├── 📁 Interface
│   │   │   │   ├── 📁 Repositories
│   │   │   │   │   ├── 🐘 IInjuryDocumentRepository.php
│   │   │   │   │   └── 🐘 IInjuryRepository.php
│   │   │   │   └── 📁 Services
│   │   │   │       ├── 🐘 IInjuryDocumentService.php
│   │   │   │       └── 🐘 IInjuryService.php
│   │   │   ├── 📁 Models
│   │   │   │   ├── 🐘 Injury.php
│   │   │   │   ├── 🐘 InjuryDocument.php
│   │   │   │   ├── 🐘 InjuryLifestyle.php
│   │   │   │   ├── 🐘 InjuryPhysicalAssessment.php
│   │   │   │   └── 🐘 InjuryPsychological.php
│   │   │   ├── 📁 Repositories
│   │   │   │   ├── 🐘 InjuryDocumentRepository.php
│   │   │   │   └── 🐘 InjuryRepository.php
│   │   │   ├── 📁 Requests
│   │   │   │   └── 🐘 StoreCaseRequest.php
│   │   │   └── 📁 Services
│   │   │       ├── 🐘 InjuryDocumentService.php
│   │   │       └── 🐘 InjuryService.php
│   │   ├── 📁 Notifications
│   │   │   └── 📁 Models
│   │   │       ├── 🐘 Notification.php
│   │   │       └── 🐘 Reminder.php
│   │   ├── 📁 Patients
│   │   │   ├── 📁 Actions
│   │   │   │   ├── 📁 MedicalHistory
│   │   │   │   │   ├── 🐘 CreateMedicalHistoryAction.php
│   │   │   │   │   ├── 🐘 DeleteMedicalHistoryAction.php
│   │   │   │   │   └── 🐘 UpdateMedicalHistoryAction.php
│   │   │   │   ├── 📁 Medication
│   │   │   │   │   ├── 🐘 CreateMedicationAction.php
│   │   │   │   │   ├── 🐘 DeleteMedicationAction.php
│   │   │   │   │   └── 🐘 UpdateMedicationAction.php
│   │   │   │   ├── 📁 Patient
│   │   │   │   │   ├── 🐘 CreatePatientAction.php
│   │   │   │   │   ├── 🐘 DeactivatePatientAction.php
│   │   │   │   │   ├── 🐘 DownloadPatientDocumentAction.php
│   │   │   │   │   ├── 🐘 ReactivatePatientAction.php
│   │   │   │   │   ├── 🐘 UnlinkPatientFromTherapistAction.php
│   │   │   │   │   ├── 🐘 UpdatePatientDocumentAction.php
│   │   │   │   │   └── 🐘 UpdatePatientProfileDetailsAction.php
│   │   │   │   ├── 📁 Rehabilitation
│   │   │   │   │   ├── 🐘 CreateRehabilitationAction.php
│   │   │   │   │   ├── 🐘 DeleteRehabilitationAction.php
│   │   │   │   │   └── 🐘 UpdateRehabilitationAction.php
│   │   │   │   ├── 📁 SurgicalHistory
│   │   │   │   │   ├── 🐘 CreateSurgicalHistoryAction.php
│   │   │   │   │   ├── 🐘 DeleteSurgicalHistoryAction.php
│   │   │   │   │   └── 🐘 UpdateSurgicalHistoryAction.php
│   │   │   │   ├── 🐘 DeletePatientDocumentAction.php
│   │   │   │   ├── 🐘 ExportCaseReportAction.php
│   │   │   │   ├── 🐘 ExportPatientRecordAction.php
│   │   │   │   └── 🐘 UploadPatientDocumentAction.php
│   │   │   ├── 📁 DTO
│   │   │   │   ├── 📁 MedicalHistory
│   │   │   │   │   ├── 🐘 CreateMedicalHistoryData.php
│   │   │   │   │   └── 🐘 UpdateMedicalHistoryData.php
│   │   │   │   ├── 📁 Medication
│   │   │   │   │   ├── 🐘 CreateMedicationData.php
│   │   │   │   │   └── 🐘 UpdateMedicationData.php
│   │   │   │   ├── 📁 Patient
│   │   │   │   │   ├── 🐘 CreatePatientData.php
│   │   │   │   │   └── 🐘 UpdatePatientProfileDetailsData.php
│   │   │   │   ├── 📁 Rehabilitation
│   │   │   │   │   ├── 🐘 CreateRehabilitationData.php
│   │   │   │   │   └── 🐘 UpdateRehabilitationData.php
│   │   │   │   ├── 📁 SurgicalHistory
│   │   │   │   │   ├── 🐘 CreateSurgicalHistoryData.php
│   │   │   │   │   └── 🐘 UpdateSurgicalHistoryData.php
│   │   │   │   └── 🐘 UploadPatientDocumentData.php
│   │   │   ├── 📁 Enums
│   │   │   │   └── 🐘 PatientInviteStatus.php
│   │   │   ├── 📁 Exceptions
│   │   │   │   └── 🐘 PatientDocumentFileNotFoundException.php
│   │   │   ├── 📁 Interface
│   │   │   │   ├── 📁 Repositories
│   │   │   │   │   ├── 🐘 IMedicalHistoryRepository.php
│   │   │   │   │   ├── 🐘 IMedicationRepository.php
│   │   │   │   │   ├── 🐘 IPatientDocumentRepository.php
│   │   │   │   │   ├── 🐘 IPatientRepository.php
│   │   │   │   │   ├── 🐘 IRehabilitationRepository.php
│   │   │   │   │   └── 🐘 ISurgicalHistoryRepository.php
│   │   │   │   └── 📁 Services
│   │   │   │       ├── 🐘 IMedicalHistoryService.php
│   │   │   │       ├── 🐘 IMedicationService.php
│   │   │   │       ├── 🐘 IPatientDocumentService.php
│   │   │   │       ├── 🐘 IPatientSearchService.php
│   │   │   │       ├── 🐘 IPatientService.php
│   │   │   │       ├── 🐘 IRehabilitationService.php
│   │   │   │       └── 🐘 ISurgicalHistoryService.php
│   │   │   ├── 📁 Models
│   │   │   │   ├── 🐘 MedicalHistory.php
│   │   │   │   ├── 🐘 MedicationHistory.php
│   │   │   │   ├── 🐘 Patient.php
│   │   │   │   ├── 🐘 PatientDocument.php
│   │   │   │   ├── 🐘 PreviousRehabilation.php
│   │   │   │   └── 🐘 SurgicalHistory.php
│   │   │   ├── 📁 Policies
│   │   │   │   └── 🐘 PatientPolicy.php
│   │   │   ├── 📁 Repositories
│   │   │   │   ├── 🐘 MedicalHistoryRepository.php
│   │   │   │   ├── 🐘 MedicationRepository.php
│   │   │   │   ├── 🐘 PatientDocumentRepository.php
│   │   │   │   ├── 🐘 PatientRepository.php
│   │   │   │   ├── 🐘 RehabilitationRepository.php
│   │   │   │   └── 🐘 SurgicalHistoryRepository.php
│   │   │   ├── 📁 Requests
│   │   │   │   ├── 🐘 StorePhysioPatientRequest.php
│   │   │   │   └── 🐘 UpdatePhysioPatientProfileRequest.php
│   │   │   ├── 📁 Services
│   │   │   │   ├── 🐘 MedicalHistoryService.php
│   │   │   │   ├── 🐘 MedicationService.php
│   │   │   │   ├── 🐘 PatientDocumentService.php
│   │   │   │   ├── 🐘 PatientSearchService.php
│   │   │   │   ├── 🐘 PatientService.php
│   │   │   │   ├── 🐘 RehabilitationService.php
│   │   │   │   └── 🐘 SurgicalHistoryService.php
│   │   │   └── 📁 Support
│   │   │       └── 🐘 PatientDocumentStorage.php
│   │   ├── 📁 Sessions
│   │   │   ├── 📁 Actions
│   │   │   │   ├── 🐘 AddExerciseToSessionAction.php
│   │   │   │   ├── 🐘 CreateSessionAction.php
│   │   │   │   ├── 🐘 DeleteSessionAction.php
│   │   │   │   ├── 🐘 RemoveExerciseFromSessionAction.php
│   │   │   │   ├── 🐘 UpdateExerciseInSessionAction.php
│   │   │   │   └── 🐘 UpdateSessionAction.php
│   │   │   ├── 📁 DTO
│   │   │   │   ├── 🐘 AddExerciseToSessionData.php
│   │   │   │   ├── 🐘 CreateSessionData.php
│   │   │   │   ├── 🐘 ListExerciseSessionUsageData.php
│   │   │   │   └── 🐘 UpdateSessionData.php
│   │   │   ├── 📁 Interface
│   │   │   │   ├── 📁 Repositories
│   │   │   │   │   ├── 🐘 ISessionExerciseRepository.php
│   │   │   │   │   └── 🐘 ISessionRepository.php
│   │   │   │   └── 📁 Services
│   │   │   │       ├── 🐘 ISessionExerciseService.php
│   │   │   │       └── 🐘 ISessionService.php
│   │   │   ├── 📁 Models
│   │   │   │   ├── 🐘 SessionDocument.php
│   │   │   │   ├── 🐘 SessionExercise.php
│   │   │   │   └── 🐘 WorkoutSession.php
│   │   │   ├── 📁 Repositories
│   │   │   │   ├── 📁 Concerns
│   │   │   │   │   └── 🐘 BuildsExerciseSessionUsageQuery.php
│   │   │   │   ├── 🐘 SessionExerciseRepository.php
│   │   │   │   └── 🐘 SessionRepository.php
│   │   │   └── 📁 Services
│   │   │       ├── 🐘 SessionExerciseService.php
│   │   │       └── 🐘 SessionService.php
│   │   ├── 📁 Settings
│   │   │   ├── 📁 Actions
│   │   │   │   ├── 🐘 UpdateBrandingSettingsAction.php
│   │   │   │   ├── 🐘 UpdateGeneralSettingsAction.php
│   │   │   │   ├── 🐘 UpdateNotificationSettingsAction.php
│   │   │   │   └── 🐘 UpdateUploadSettingsAction.php
│   │   │   ├── 📁 DTO
│   │   │   │   ├── 🐘 UpdateBrandingSettingsDTO.php
│   │   │   │   ├── 🐘 UpdateGeneralSettingsDTO.php
│   │   │   │   ├── 🐘 UpdateNotificationSettingsDTO.php
│   │   │   │   └── 🐘 UpdateUploadSettingsDTO.php
│   │   │   ├── 📁 Interface
│   │   │   │   ├── 📁 Repositories
│   │   │   │   │   └── 🐘 IAdminSettingRepository.php
│   │   │   │   └── 📁 Services
│   │   │   │       └── 🐘 IAdminSettingService.php
│   │   │   ├── 📁 Models
│   │   │   │   └── 🐘 AdminSetting.php
│   │   │   ├── 📁 Policies
│   │   │   │   └── 🐘 AdminSettingPolicy.php
│   │   │   ├── 📁 Repositories
│   │   │   │   └── 🐘 AdminSettingRepository.php
│   │   │   ├── 📁 Services
│   │   │   │   └── 🐘 AdminSettingService.php
│   │   │   └── 📁 Support
│   │   │       ├── 🐘 AdminSettingDefaults.php
│   │   │       └── 🐘 UploadAllowedExtensions.php
│   │   ├── 📁 Subscriptions
│   │   │   ├── 📁 Actions
│   │   │   │   ├── 🐘 CreateSubscriptionPlanAction.php
│   │   │   │   ├── 🐘 DeleteSubscriptionPlanAction.php
│   │   │   │   └── 🐘 UpdateSubscriptionPlanAction.php
│   │   │   ├── 📁 DTO
│   │   │   │   ├── 🐘 CreateSubscriptionPlanDTO.php
│   │   │   │   ├── 🐘 DeleteSubscriptionPlanDTO.php
│   │   │   │   └── 🐘 UpdateSubscriptionPlanDTO.php
│   │   │   ├── 📁 Enums
│   │   │   │   ├── 🐘 BillingCycle.php
│   │   │   │   ├── 🐘 PaymentStatus.php
│   │   │   │   ├── 🐘 SubscriptionDuration.php
│   │   │   │   ├── 🐘 SubscriptionPlan.php
│   │   │   │   └── 🐘 SubscriptionStatus.php
│   │   │   ├── 📁 Events
│   │   │   │   ├── 🐘 SubscriptionPlanCreated.php
│   │   │   │   ├── 🐘 SubscriptionPlanDeleted.php
│   │   │   │   └── 🐘 SubscriptionPlanUpdated.php
│   │   │   ├── 📁 Exceptions
│   │   │   │   └── 🐘 SubscriptionPlanCannotBeDeleted.php
│   │   │   ├── 📁 Interface
│   │   │   │   ├── 📁 Repositories
│   │   │   │   │   └── 🐘 ISubscriptionPlanRepository.php
│   │   │   │   └── 📁 Services
│   │   │   │       └── 🐘 ISubscriptionPlanService.php
│   │   │   ├── 📁 Models
│   │   │   │   ├── 🐘 Payment.php
│   │   │   │   ├── 🐘 Subscription.php
│   │   │   │   └── 🐘 SubscriptionPlan.php
│   │   │   ├── 📁 Policies
│   │   │   │   └── 🐘 SubscriptionPlanPolicy.php
│   │   │   ├── 📁 Repositories
│   │   │   │   └── 🐘 SubscriptionPlanRepository.php
│   │   │   ├── 📁 Services
│   │   │   │   └── 🐘 SubscriptionPlanService.php
│   │   │   └── 📁 Support
│   │   │       └── 🐘 SubscriptionPlanAuditSerializer.php
│   │   ├── 📁 System_Loggings
│   │   │   ├── 📁 Interface
│   │   │   │   └── 📁 Repositories
│   │   │   │       ├── 🐘 IAuditLogRepository.php
│   │   │   │       └── 🐘 ISystemErrorRepository.php
│   │   │   ├── 📁 Listeners
│   │   │   │   └── 🐘 RecordSubscriptionPlanAuditLogs.php
│   │   │   ├── 📁 Models
│   │   │   │   ├── 🐘 AuditLog.php
│   │   │   │   └── 🐘 SystemError.php
│   │   │   ├── 📁 Policies
│   │   │   │   ├── 🐘 AuditLogPolicy.php
│   │   │   │   └── 🐘 SystemErrorPolicy.php
│   │   │   └── 📁 Repositories
│   │   │       ├── 🐘 AuditLogRepository.php
│   │   │       └── 🐘 SystemErrorRepository.php
│   │   ├── 📁 Templates
│   │   │   ├── 📁 Actions
│   │   │   │   ├── 🐘 CreateAdminTemplateAction.php
│   │   │   │   ├── 🐘 CreateCustomTemplateAction.php
│   │   │   │   ├── 🐘 CreateFormEntryAction.php
│   │   │   │   ├── 🐘 DeleteCustomTemplateAction.php
│   │   │   │   └── 🐘 UpdateAdminTemplateAction.php
│   │   │   ├── 📁 DTO
│   │   │   │   ├── 🐘 CreateAdminTemplateData.php
│   │   │   │   ├── 🐘 CreateCustomTemplateData.php
│   │   │   │   ├── 🐘 CreateFormEntryData.php
│   │   │   │   └── 🐘 UpdateAdminTemplateData.php
│   │   │   ├── 📁 Enums
│   │   │   │   ├── 🐘 TemplateLevel.php
│   │   │   │   └── 🐘 TemplateType.php
│   │   │   ├── 📁 Interface
│   │   │   │   ├── 📁 Repositories
│   │   │   │   │   ├── 🐘 IFormEntryRepository.php
│   │   │   │   │   └── 🐘 ITemplateRepository.php
│   │   │   │   └── 📁 Services
│   │   │   │       ├── 🐘 IFormEntryService.php
│   │   │   │       └── 🐘 ITemplateService.php
│   │   │   ├── 📁 Models
│   │   │   │   ├── 🐘 FormAnswer.php
│   │   │   │   ├── 🐘 FormEntry.php
│   │   │   │   ├── 🐘 Template.php
│   │   │   │   └── 🐘 TemplateField.php
│   │   │   ├── 📁 Repositories
│   │   │   │   ├── 🐘 FormEntryRepository.php
│   │   │   │   └── 🐘 TemplateRepository.php
│   │   │   └── 📁 Services
│   │   │       ├── 🐘 FormEntryService.php
│   │   │       └── 🐘 TemplateService.php
│   │   ├── 📁 Therapists
│   │   │   ├── 📁 Actions
│   │   │   │   ├── 🐘 CheckTherapistDeletableAction.php
│   │   │   │   ├── 🐘 CreateTherapistAction.php
│   │   │   │   ├── 🐘 DeleteTherapistAction.php
│   │   │   │   ├── 🐘 ToggleTherapistStatusAction.php
│   │   │   │   └── 🐘 UpdateTherapistAction.php
│   │   │   ├── 📁 DTO
│   │   │   │   ├── 🐘 CreateTherapistDTO.php
│   │   │   │   ├── 🐘 FilterTherapistsDTO.php
│   │   │   │   ├── 🐘 TherapistDeletabilityResult.php
│   │   │   │   └── 🐘 UpdateTherapistDTO.php
│   │   │   ├── 📁 Enums
│   │   │   │   └── 🐘 TherapistType.php
│   │   │   ├── 📁 Interface
│   │   │   │   ├── 📁 Repositories
│   │   │   │   │   ├── 🐘 ITherapistDeletionGuardRepository.php
│   │   │   │   │   ├── 🐘 ITherapistRepository.php
│   │   │   │   │   └── 🐘 ITherapistUserSelectRepository.php
│   │   │   │   └── 📁 Services
│   │   │   │       └── 🐘 ITherapistService.php
│   │   │   ├── 📁 Models
│   │   │   │   └── 🐘 TherapistProfile.php
│   │   │   ├── 📁 Policies
│   │   │   │   └── 🐘 TherapistPolicy.php
│   │   │   ├── 📁 Repositories
│   │   │   │   ├── 🐘 TherapistDeletionGuardRepository.php
│   │   │   │   ├── 🐘 TherapistRepository.php
│   │   │   │   └── 🐘 TherapistUserSelectRepository.php
│   │   │   └── 📁 Services
│   │   │       └── 🐘 TherapistService.php
│   │   └── 📁 Users
│   │       ├── 📁 Enums
│   │       │   └── 🐘 UserRole.php
│   │       └── 📁 Models
│   │           └── 🐘 User.php
│   ├── 📁 Filament
│   │   ├── 📁 Admin
│   │   │   ├── 📁 Concerns
│   │   │   │   └── 🐘 HandlesAdminExercisePayload.php
│   │   │   └── 📁 Pages
│   │   │       ├── 📁 Therapist
│   │   │       │   ├── 🐘 TherapistDetails.php
│   │   │       │   └── 🐘 Therapists.php
│   │   │       ├── 🐘 ActivityLogs.php
│   │   │       ├── 🐘 Billing.php
│   │   │       ├── 🐘 Dashboard.php
│   │   │       ├── 🐘 ExerciseDetails.php
│   │   │       ├── 🐘 Exercises.php
│   │   │       ├── 🐘 Notifications.php
│   │   │       ├── 🐘 Patients.php
│   │   │       ├── 🐘 PlanDetails.php
│   │   │       ├── 🐘 Storage.php
│   │   │       ├── 🐘 SubscriptionPlans.php
│   │   │       ├── 🐘 SystemErrors.php
│   │   │       ├── 🐘 SystemSettings.php
│   │   │       └── 🐘 Templates.php
│   │   ├── 📁 Concerns
│   │   └── 📁 Physio
│   │       ├── 📁 Concerns
│   │       │   └── 🐘 HandlesPhysioExerciseWrite.php
│   │       ├── 📁 Pages
│   │       │   ├── 🐘 Analysis.php
│   │       │   ├── 🐘 Appointments.php
│   │       │   ├── 🐘 Billing.php
│   │       │   ├── 🐘 Dashboard.php
│   │       │   ├── 🐘 ExerciseDetails.php
│   │       │   ├── 🐘 Exercises.php
│   │       │   ├── 🐘 Income.php
│   │       │   ├── 🐘 Notifications.php
│   │       │   ├── 🐘 PatientsList.php
│   │       │   ├── 🐘 Settings.php
│   │       │   └── 🐘 TemplatesList.php
│   │       ├── 📁 Patients
│   │       │   ├── 📁 Concerns
│   │       │   │   └── 🐘 ManagesTemplateAssessments.php
│   │       │   ├── 📁 Pages
│   │       │   │   ├── 🐘 PatientAssessments.php
│   │       │   │   ├── 🐘 PatientCaseDetail.php
│   │       │   │   ├── 🐘 PatientCases.php
│   │       │   │   ├── 🐘 PatientFiles.php
│   │       │   │   ├── 🐘 PatientFolder.php
│   │       │   │   ├── 🐘 PatientMedicalHistory.php
│   │       │   │   ├── 🐘 PatientProfile.php
│   │       │   │   ├── 🐘 PatientRehabilitation.php
│   │       │   │   ├── 🐘 PatientSessionDetail.php
│   │       │   │   ├── 🐘 PatientSurgicalHistory.php
│   │       │   │   └── 🐘 PatientTemplates.php
│   │       │   └── 📁 Support
│   │       │       └── 🐘 PatientFolderStore.php
│   │       ├── 📁 Resources
│   │       │   └── 📁 PatientResource
│   │       │       └── 📁 Pages
│   │       │           └── 🐘 ViewPatient.php
│   │       └── 📁 Templates
│   │           ├── 🐘 EditTemplate.php
│   │           ├── 🐘 PreviewTemplate.php
│   │           └── 🐘 TemplateDetails.php
│   ├── 📁 Http
│   │   └── 📁 Controllers
│   │       ├── 📁 Physio
│   │       │   └── 🐘 ExerciseLibraryJsonController.php
│   │       └── 🐘 Controller.php
│   ├── 📁 Livewire
│   │   ├── 📁 Actions
│   │   │   └── 🐘 Logout.php
│   │   └── 📁 Filament
│   └── 📁 Providers
│       ├── 📁 Filament
│       │   ├── 🐘 AdminPanelProvider.php
│       │   └── 🐘 PhysioPanelProvider.php
│       ├── 🐘 AppServiceProvider.php
│       ├── 🐘 FortifyServiceProvider.php
│       ├── 🐘 InjuryServiceProvider.php
│       ├── 🐘 PatientServiceProvider.php
│       ├── 🐘 SessionServiceProvider.php
│       ├── 🐘 TemplateServiceProvider.php
│       └── 🐘 VoltServiceProvider.php
├── 📁 bootstrap
│   ├── 🐘 app.php
│   └── 🐘 providers.php
├── 📁 config
│   ├── 🐘 app.php
│   ├── 🐘 auth.php
│   ├── 🐘 cache.php
│   ├── 🐘 database.php
│   ├── 🐘 dompdf.php
│   ├── 🐘 filesystems.php
│   ├── 🐘 fortify.php
│   ├── 🐘 logging.php
│   ├── 🐘 mail.php
│   ├── 🐘 queue.php
│   ├── 🐘 services.php
│   ├── 🐘 session.php
│   ├── 🐘 subscriptions.php
│   ├── 🐘 therapist.php
│   └── 🐘 view.php
├── 📁 database
│   ├── 📁 data
│   │   ├── ⚙️ exercise-body-areas.json
│   │   ├── ⚙️ exercise-difficulty-levels.json
│   │   └── ⚙️ exercise-target-muscles.json
│   ├── 📁 factories
│   │   ├── 🐘 InjuryFactory.php
│   │   ├── 🐘 MedicalHistoryFactory.php
│   │   ├── 🐘 MedicationHistoryFactory.php
│   │   ├── 🐘 PatientFactory.php
│   │   ├── 🐘 PreviousRehabilitationFactory.php
│   │   ├── 🐘 SubscriptionPlanFactory.php
│   │   ├── 🐘 SurgicalHistoryFactory.php
│   │   ├── 🐘 TherapistProfileFactory.php
│   │   ├── 🐘 UserFactory.php
│   │   └── 🐘 WorkoutSessionFactory.php
│   ├── 📁 migrations
│   │   ├── 🐘 0001_01_01_000000_create_users_table.php
│   │   ├── 🐘 0001_01_01_000001_create_cache_table.php
│   │   ├── 🐘 0001_01_01_000002_create_jobs_table.php
│   │   ├── 🐘 2026_04_29_000001_create_therapist_profiles_table.php
│   │   ├── 🐘 2026_04_29_000002_create_patients_table.php
│   │   ├── 🐘 2026_04_29_000003_create_patient_therapist_visits_table.php
│   │   ├── 🐘 2026_04_29_000004_create_notifications_table.php
│   │   ├── 🐘 2026_04_29_000005_create_appointment_schedules_table.php
│   │   ├── 🐘 2026_04_29_000006_create_medical_history_table.php
│   │   ├── 🐘 2026_04_29_000007_create_medication_history_table.php
│   │   ├── 🐘 2026_04_29_000008_create_surgical_history_table.php
│   │   ├── 🐘 2026_04_29_000009_create_previous_rehabilation_table.php
│   │   ├── 🐘 2026_04_29_000010_create_patient_document_table.php
│   │   ├── 🐘 2026_04_29_000011_create_templates_table.php
│   │   ├── 🐘 2026_04_29_000012_create_template_fields_table.php
│   │   ├── 🐘 2026_04_29_000013_create_injuries_table.php
│   │   ├── 🐘 2026_04_29_000016_create_workout_sessions_table.php
│   │   ├── 🐘 2026_04_29_000017_create_session_documents_table.php
│   │   ├── 🐘 2026_04_29_000018_create_injury_documents_table.php
│   │   ├── 🐘 2026_04_29_000019_create_injury_physical_assessments_table.php
│   │   ├── 🐘 2026_04_29_000020_create_injury_lifestyles_table.php
│   │   ├── 🐘 2026_04_29_000021_create_injury_psychological_table.php
│   │   ├── 🐘 2026_04_29_000022_create_exercise_table.php
│   │   ├── 🐘 2026_04_29_000023_create_exercises_image_table.php
│   │   ├── 🐘 2026_04_29_000024_create_session_exercise_table.php
│   │   ├── 🐘 2026_04_29_000025_create_audit_logs_table.php
│   │   ├── 🐘 2026_04_29_000026_create_system_errors_table.php
│   │   ├── 🐘 2026_04_29_000027_create_reminders_table.php
│   │   ├── 🐘 2026_04_29_000028_create_subscription_plans_table.php
│   │   ├── 🐘 2026_04_29_000029_create_subscriptions_table.php
│   │   ├── 🐘 2026_04_29_000030_create_payments_table.php
│   │   ├── 🐘 2026_04_29_000031_create_form_entries_table.php
│   │   ├── 🐘 2026_04_29_000032_create_form_answers_table.php
│   │   ├── 🐘 2026_05_04_131500_create_sessions_table.php
│   │   ├── 🐘 2026_05_05_000001_create_device_fingerprints_table.php
│   │   ├── 🐘 2026_05_10_193000_create_admin_settings_table.php
│   │   ├── 🐘 2026_05_16_000001_encrypt_patients_sensitive_columns.php
│   │   ├── 🐘 2026_05_16_000002_encrypt_medication_history_sensitive_columns.php
│   │   ├── 🐘 2026_05_16_000003_encrypt_medical_history_sensitive_columns.php
│   │   ├── 🐘 2026_05_16_000004_encrypt_surgical_history_sensitive_columns.php
│   │   ├── 🐘 2026_05_16_000005_encrypt_previous_rehabilation_sensitive_columns.php
│   │   ├── 🐘 2026_05_16_000006_encrypt_injuries_sensitive_columns.php
│   │   ├── 🐘 2026_05_16_000007_encrypt_injury_assessments_sensitive_columns.php
│   │   ├── 🐘 2026_05_17_000001_add_phase2_patient_invitation_and_activation_columns.php
│   │   ├── 🐘 2026_05_17_100001_consolidate_phone_to_users.php
│   │   ├── 🐘 2026_05_17_100002_drop_phone_from_patients.php
│   │   ├── 🐘 2026_05_17_135946_rename_file_url_to_file_path_in_patient_document_table.php
│   │   ├── 🐘 2026_05_17_160000_add_file_size_columns_to_patient_document_table.php
│   │   ├── 🐘 2026_05_21_000001_rename_dob_to_date_of_birth_on_patients_table.php
│   │   ├── 🐘 2026_05_21_000002_rename_dob_to_date_of_birth_on_therapist_profiles_table.php
│   │   ├── 🐘 2026_05_21_000003_restructure_patient_therapist_visits_foreign_keys.php
│   │   ├── 🐘 2026_05_22_000001_add_gender_dob_to_users_table.php
│   │   ├── 🐘 2026_05_22_000002_backfill_gender_dob_from_patients_to_users.php
│   │   ├── 🐘 2026_05_22_000003_remove_identity_fields_from_patients_table.php
│   │   ├── 🐘 2026_05_22_000004_add_therapist_id_to_patients_table.php
│   │   ├── 🐘 2026_05_22_000005_remove_identity_fields_from_therapist_profiles_table.php
│   │   ├── 🐘 2026_05_22_000006_drop_email_from_patients_table.php
│   │   ├── 🐘 2026_05_22_000007_make_email_nullable_on_users_table.php
│   │   ├── 🐘 2026_05_22_000008_fix_patients_user_id_unique_constraint.php
│   │   ├── 🐘 2026_05_23_000001_move_blood_type_from_medical_history_to_patients.php
│   │   ├── 🐘 2026_05_23_000002_add_end_date_to_medication_history_table.php
│   │   ├── 🐘 2026_05_23_000003_add_is_active_to_patients_table.php
│   │   ├── 🐘 2026_05_23_000004_add_performance_indexes.php
│   │   └── 🐘 2026_05_26_000001_update_appointment_schedules_table.php
│   ├── 📁 seeders
│   │   ├── 🐘 AdminSettingSeeder.php
│   │   └── 🐘 DatabaseSeeder.php
│   └── ⚙️ .gitignore
├── 📁 docker
│   ├── 📁 nginx
│   │   └── ⚙️ default.conf
│   ├── 📁 php
│   │   ├── ⚙️ opcache.ini
│   │   └── ⚙️ uploads.ini
│   ├── 📄 SETUP.txt
│   └── 📄 entrypoint.sh
├── 📁 docs
│   ├── 📁 decisions
│   │   ├── 📝 Physio_patient-flow.md
│   │   └── 📝 physio-panel-light-mode-only.md
│   ├── 📁 sweid
│   │   ├── 📁 forms
│   │   │   ├── 📝 [01] overview_of_current_forms_types.md
│   │   │   ├── 📝 [02] overview_and_difference_ways_of_forms_used_to_decide.md
│   │   │   ├── 📝 [03] final_decision_forms_pattern.md
│   │   │   └── 📝 [04] forms_inventory_by_pattern.md
│   │   └── 📁 project_flow
│   │       ├── 📝 real_flow_example.md
│   │       └── 📝 what_is_my_project_request_flow.md
│   └── 📁 todo
│       ├── 📄 najdi.todo
│       └── 📄 sweid.todo
├── 📁 public
│   ├── 📁 CUsersAliDesktoptherapist-systemstorageframework
│   │   └── 📁 views
│   ├── 📁 CUsersAliDesktoptherapist-systemstoragelogs
│   ├── 📁 Images
│   │   ├── 🖼️ Logo.png
│   │   └── 🖼️ TheraLink-icon.png
│   ├── 📁 css
│   │   ├── 📁 components
│   │   ├── 📁 filament
│   │   │   ├── 📁 Admin
│   │   │   │   └── 📁 Pages
│   │   │   │       ├── 🎨 admin-dashboard.css
│   │   │   │       ├── 🎨 admin-exercise-details.css
│   │   │   │       ├── 🎨 billing.css
│   │   │   │       ├── 🎨 errors.css
│   │   │   │       ├── 🎨 exercises.css
│   │   │   │       ├── 🎨 logs.css
│   │   │   │       ├── 🎨 notifications.css
│   │   │   │       ├── 🎨 patients.css
│   │   │   │       ├── 🎨 plan-details.css
│   │   │   │       ├── 🎨 plan-modal.css
│   │   │   │       ├── 🎨 settings.css
│   │   │   │       ├── 🎨 storage.css
│   │   │   │       ├── 🎨 subscription-plans.css
│   │   │   │       ├── 🎨 templates.css
│   │   │   │       ├── 🎨 therapist-details.css
│   │   │   │       ├── 🎨 therapist-modal.css
│   │   │   │       └── 🎨 therapists.css
│   │   │   ├── 📁 Physio
│   │   │   │   ├── 📁 Pages
│   │   │   │   │   ├── 🎨 analytics.css
│   │   │   │   │   ├── 🎨 appointments.css
│   │   │   │   │   ├── 🎨 billing.css
│   │   │   │   │   ├── 🎨 dashboard.css
│   │   │   │   │   ├── 🎨 exercise-details.css
│   │   │   │   │   ├── 🎨 exercises.css
│   │   │   │   │   ├── 🎨 income.css
│   │   │   │   │   ├── 🎨 notifications.css
│   │   │   │   │   ├── 🎨 patients.css
│   │   │   │   │   ├── 🎨 settings.css
│   │   │   │   │   └── 🎨 templates.css
│   │   │   │   └── 📁 Patient
│   │   │   │       ├── 🎨 patientCase.css
│   │   │   │       ├── 🎨 patientCaseDetail.css
│   │   │   │       ├── 🎨 patientDetails.css
│   │   │   │       ├── 🎨 patientMedicalHistory.css
│   │   │   │       ├── 🎨 patientRehabilitation.css
│   │   │   │       ├── 🎨 patientSessionDetail.css
│   │   │   │       └── 🎨 patientSurgicalHistory.css
│   │   │   ├── 📁 filament
│   │   │   │   └── 🎨 app.css
│   │   │   ├── 🎨 form-modal.css
│   │   │   └── 🎨 modal-overlay.css
│   │   └── 🎨 login.css
│   ├── 📁 fonts
│   │   └── 📁 filament
│   │       └── 📁 filament
│   │           └── 📁 inter
│   │               ├── 🎨 index.css
│   │               ├── 📄 inter-cyrillic-ext-wght-normal-ASVAGXXE.woff2
│   │               ├── 📄 inter-cyrillic-ext-wght-normal-IYF56FF6.woff2
│   │               ├── 📄 inter-cyrillic-ext-wght-normal-XKHXBTUO.woff2
│   │               ├── 📄 inter-cyrillic-wght-normal-EWLSKVKN.woff2
│   │               ├── 📄 inter-cyrillic-wght-normal-JEOLYBOO.woff2
│   │               ├── 📄 inter-cyrillic-wght-normal-R5CMSONN.woff2
│   │               ├── 📄 inter-greek-ext-wght-normal-7GGTF7EK.woff2
│   │               ├── 📄 inter-greek-ext-wght-normal-EOVOK2B5.woff2
│   │               ├── 📄 inter-greek-ext-wght-normal-ZEVLMORV.woff2
│   │               ├── 📄 inter-greek-wght-normal-AXVTPQD5.woff2
│   │               ├── 📄 inter-greek-wght-normal-IRE366VL.woff2
│   │               ├── 📄 inter-greek-wght-normal-N43DBLU2.woff2
│   │               ├── 📄 inter-latin-ext-wght-normal-5SRY4DMZ.woff2
│   │               ├── 📄 inter-latin-ext-wght-normal-GZCIV3NH.woff2
│   │               ├── 📄 inter-latin-ext-wght-normal-HA22NDSG.woff2
│   │               ├── 📄 inter-latin-wght-normal-NRMW37G5.woff2
│   │               ├── 📄 inter-latin-wght-normal-O25CN4JL.woff2
│   │               ├── 📄 inter-latin-wght-normal-OPIJAQLS.woff2
│   │               ├── 📄 inter-vietnamese-wght-normal-CE5GGD3W.woff2
│   │               └── 📄 inter-vietnamese-wght-normal-TWG5UU7E.woff2
│   ├── 📁 js
│   │   ├── 📁 components
│   │   ├── 📁 filament
│   │   │   ├── 📁 SubscriptionPlans
│   │   │   │   └── 📄 PlanStatusFilterJS.js
│   │   │   ├── 📁 Therapist
│   │   │   │   ├── 📄 EditTherapistJS.js
│   │   │   │   └── 📄 therapist-create-form.js
│   │   │   ├── 📁 actions
│   │   │   │   └── 📄 actions.js
│   │   │   ├── 📁 admin
│   │   │   │   ├── 📁 Templates
│   │   │   │   │   ├── 📄 AddTemplateJS.js
│   │   │   │   │   └── 📄 TemplateValidationJS.js
│   │   │   │   ├── 📄 admin-exercise-details.js
│   │   │   │   └── 📄 admin-exercises-list.js
│   │   │   ├── 📁 filament
│   │   │   │   ├── 📄 analysis.js
│   │   │   │   ├── 📄 app.js
│   │   │   │   ├── 📄 appointments.js
│   │   │   │   ├── 📄 echo.js
│   │   │   │   ├── 📄 edit-template.js
│   │   │   │   ├── 📄 exercises.js
│   │   │   │   ├── 📄 income.js
│   │   │   │   ├── 📄 notifications.js
│   │   │   │   ├── 📄 patient-cases.js
│   │   │   │   ├── 📄 patients.js
│   │   │   │   ├── 📄 preview-template.js
│   │   │   │   ├── 📄 settings.js
│   │   │   │   ├── 📄 sidebar-footer.js
│   │   │   │   └── 📄 templates.js
│   │   │   ├── 📁 forms
│   │   │   │   └── 📁 components
│   │   │   │       ├── 📄 checkbox-list.js
│   │   │   │       ├── 📄 code-editor.js
│   │   │   │       ├── 📄 color-picker.js
│   │   │   │       ├── 📄 date-time-picker.js
│   │   │   │       ├── 📄 file-upload.js
│   │   │   │       ├── 📄 key-value.js
│   │   │   │       ├── 📄 markdown-editor.js
│   │   │   │       ├── 📄 rich-editor.js
│   │   │   │       ├── 📄 select.js
│   │   │   │       ├── 📄 slider.js
│   │   │   │       ├── 📄 tags-input.js
│   │   │   │       └── 📄 textarea.js
│   │   │   ├── 📁 notifications
│   │   │   │   └── 📄 notifications.js
│   │   │   ├── 📁 schemas
│   │   │   │   ├── 📁 components
│   │   │   │   │   ├── 📄 actions.js
│   │   │   │   │   ├── 📄 tabs.js
│   │   │   │   │   └── 📄 wizard.js
│   │   │   │   └── 📄 schemas.js
│   │   │   ├── 📁 support
│   │   │   │   └── 📄 support.js
│   │   │   ├── 📁 tables
│   │   │   │   ├── 📁 components
│   │   │   │   │   └── 📁 columns
│   │   │   │   │       ├── 📄 checkbox.js
│   │   │   │   │       ├── 📄 select.js
│   │   │   │   │       ├── 📄 text-input.js
│   │   │   │   │       └── 📄 toggle.js
│   │   │   │   └── 📄 tables.js
│   │   │   ├── 📁 widgets
│   │   │   │   └── 📁 components
│   │   │   │       ├── 📁 stats-overview
│   │   │   │       │   └── 📁 stat
│   │   │   │       │       └── 📄 chart.js
│   │   │   │       └── 📄 chart.js
│   │   │   └── 📄 form-modal-validation.js
│   │   └── 📄 login.js
│   ├── ⚙️ .htaccess
│   ├── 🖼️ apple-touch-icon.png
│   ├── 📄 favicon.ico
│   ├── 🖼️ favicon.svg
│   ├── 🐘 index.php
│   └── 📄 robots.txt
├── 📁 resources
│   ├── 📁 css
│   │   ├── 🎨 app.css
│   │   ├── 🎨 theme.css
│   │   └── 📝 theme_doc.md
│   ├── 📁 js
│   │   └── 📄 app.js
│   └── 📁 views
│       ├── 📁 auth
│       │   └── 🐘 login.blade.php
│       ├── 📁 components
│       │   ├── 📁 admin
│       │   │   └── 🐘 page-shell.blade.php
│       │   ├── 📁 layouts
│       │   │   ├── 📁 app
│       │   │   │   ├── 🐘 header.blade.php
│       │   │   │   └── 🐘 sidebar.blade.php
│       │   │   ├── 📁 auth
│       │   │   │   ├── 🐘 card.blade.php
│       │   │   │   ├── 🐘 simple.blade.php
│       │   │   │   └── 🐘 split.blade.php
│       │   │   ├── 🐘 app.blade.php
│       │   │   └── 🐘 auth.blade.php
│       │   ├── 📁 settings
│       │   │   └── 🐘 layout.blade.php
│       │   ├── 📁 ui
│       │   │   ├── 📁 feedback
│       │   │   │   ├── 🐘 empty-state.blade.php
│       │   │   │   ├── 🐘 loader.blade.php
│       │   │   │   └── 🐘 toast.blade.php
│       │   │   ├── 📁 form
│       │   │   │   ├── 🐘 button.blade.php
│       │   │   │   └── 🐘 field.blade.php
│       │   │   ├── 📁 layout
│       │   │   │   ├── 🐘 card.blade.php
│       │   │   │   ├── 🐘 page-header.blade.php
│       │   │   │   └── 🐘 section.blade.php
│       │   │   ├── 📁 overlay
│       │   │   │   ├── 🐘 confirm.blade.php
│       │   │   │   └── 🐘 modal.blade.php
│       │   │   └── 📝 doc.md
│       │   ├── 🐘 action-message.blade.php
│       │   ├── 🐘 app-logo-icon.blade.php
│       │   ├── 🐘 app-logo.blade.php
│       │   ├── 🐘 auth-header.blade.php
│       │   ├── 🐘 auth-session-status.blade.php
│       │   ├── 🐘 confirm-modal.blade.php
│       │   ├── 🐘 desktop-user-menu.blade.php
│       │   ├── 🐘 form-field-error.blade.php
│       │   ├── 🐘 form-modal.blade.php
│       │   ├── 🐘 placeholder-pattern.blade.php
│       │   └── 🐘 therapist-active-toggle.blade.php
│       ├── 📁 errors
│       │   ├── 🐘 401.blade.php
│       │   ├── 🐘 402.blade.php
│       │   ├── 🐘 403.blade.php
│       │   ├── 🐘 404.blade.php
│       │   ├── 🐘 419.blade.php
│       │   ├── 🐘 429.blade.php
│       │   ├── 🐘 500.blade.php
│       │   ├── 🐘 503.blade.php
│       │   └── 🐘 layout.blade.php
│       ├── 📁 exports
│       │   ├── 🐘 case-report.blade.php
│       │   └── 🐘 patient-record.blade.php
│       ├── 📁 filament
│       │   ├── 📁 admin
│       │   │   ├── 📁 SubscriptionPlansPage
│       │   │   ├── 📁 TherapistPage
│       │   │   │   ├── 🐘 AddTherapist.blade.php
│       │   │   │   ├── 🐘 DeleteTherapistConfirm.blade.php
│       │   │   │   ├── 🐘 EditTherapist.blade.php
│       │   │   │   ├── 🐘 therapist-details.blade.php
│       │   │   │   └── 🐘 therapists.blade.php
│       │   │   ├── 📁 pages
│       │   │   │   ├── 📁 partials
│       │   │   │   │   ├── 🐘 add-admin-exercise-modal.blade.php
│       │   │   │   │   ├── 🐘 add-subscription-plan-modal.blade.php
│       │   │   │   │   ├── 🐘 admin-exercise-form-fields.blade.php
│       │   │   │   │   ├── 🐘 create-template-modal.blade.php
│       │   │   │   │   ├── 🐘 delete-exercise-details-confirm.blade.php
│       │   │   │   │   ├── 🐘 delete-subscription-plan-confirm.blade.php
│       │   │   │   │   ├── 🐘 edit-admin-exercise-modal.blade.php
│       │   │   │   │   ├── 🐘 edit-exercise-details-modal.blade.php
│       │   │   │   │   ├── 🐘 edit-subscription-plan-modal.blade.php
│       │   │   │   │   ├── 🐘 exercise-details-session-usage.blade.php
│       │   │   │   │   └── 🐘 subscription-plan-form-fields.blade.php
│       │   │   │   ├── 🐘 billing.blade.php
│       │   │   │   ├── 🐘 dashboard.blade.php
│       │   │   │   ├── 🐘 errors.blade.php
│       │   │   │   ├── 🐘 exercise-details.blade.php
│       │   │   │   ├── 🐘 exercises.blade.php
│       │   │   │   ├── 🐘 logs.blade.php
│       │   │   │   ├── 🐘 notifications.blade.php
│       │   │   │   ├── 🐘 patients.blade.php
│       │   │   │   ├── 🐘 plan-details.blade.php
│       │   │   │   ├── 🐘 settings.blade.php
│       │   │   │   ├── 🐘 storage.blade.php
│       │   │   │   ├── 🐘 subscription-plans.blade.php
│       │   │   │   └── 🐘 templates.blade.php
│       │   │   ├── 🐘 sidebar-brand.blade.php
│       │   │   ├── 🐘 sidebar-footer.blade.php
│       │   │   └── 🐘 styles.blade.php
│       │   ├── 📁 hooks
│       │   ├── 📁 partials
│       │   └── 📁 physio
│       │       ├── 📁 pages
│       │       │   ├── 📁 partials
│       │       │   │   ├── 🐘 add-patient-modal.blade.php
│       │       │   │   ├── 🐘 exercise-delete-confirm-modal.blade.php
│       │       │   │   ├── 🐘 exercise-form-modal.blade.php
│       │       │   │   ├── 🐘 exercises-stats-filters.blade.php
│       │       │   │   └── 🐘 physio-exercise-details-session-usage.blade.php
│       │       │   ├── 🐘 analysis.blade.php
│       │       │   ├── 🐘 appointments.blade.php
│       │       │   ├── 🐘 billing.blade.php
│       │       │   ├── 🐘 dashboard.blade.php
│       │       │   ├── 🐘 exercise-details.blade.php
│       │       │   ├── 🐘 exercises.blade.php
│       │       │   ├── 🐘 income.blade.php
│       │       │   ├── 🐘 notifications.blade.php
│       │       │   ├── 🐘 patients.blade.php
│       │       │   ├── 🐘 settings.blade.php
│       │       │   └── 🐘 templates.blade.php
│       │       ├── 📁 partials
│       │       │   └── 📁 assessments
│       │       │       ├── 🐘 card.blade.php
│       │       │       ├── 🐘 fill-form-modal.blade.php
│       │       │       ├── 🐘 section.blade.php
│       │       │       ├── 🐘 template-picker-modal.blade.php
│       │       │       └── 🐘 view-entry-modal.blade.php
│       │       ├── 📁 patients
│       │       │   ├── 📁 cases
│       │       │   │   ├── 🐘 detail.blade.php
│       │       │   │   └── 🐘 index.blade.php
│       │       │   ├── 📁 folders
│       │       │   │   ├── 🐘 assessments.blade.php
│       │       │   │   ├── 🐘 documents.blade.php
│       │       │   │   ├── 🐘 medical-history.blade.php
│       │       │   │   ├── 🐘 rehabilitation.blade.php
│       │       │   │   └── 🐘 surgical-history.blade.php
│       │       │   ├── 📁 partials
│       │       │   │   └── 🐘 export-modal.blade.php
│       │       │   ├── 📁 sessions
│       │       │   │   └── 🐘 detail.blade.php
│       │       │   ├── 🐘 _responsive-utils.blade.php
│       │       │   ├── 🐘 patient-folder.blade.php
│       │       │   ├── 🐘 patient-templates.blade.php
│       │       │   └── 🐘 profile.blade.php
│       │       ├── 📁 templates
│       │       │   ├── 🐘 edit-template.blade.php
│       │       │   ├── 🐘 preview-template.blade.php
│       │       │   └── 🐘 template-details.blade.php
│       │       ├── 🐘 sidebar-brand.blade.php
│       │       ├── 🐘 sidebar-footer.blade.php
│       │       └── 🐘 styles.blade.php
│       ├── 📁 flux
│       │   ├── 📁 icon
│       │   │   ├── 🐘 book-open-text.blade.php
│       │   │   ├── 🐘 chevrons-up-down.blade.php
│       │   │   ├── 🐘 folder-git-2.blade.php
│       │   │   └── 🐘 layout-grid.blade.php
│       │   └── 📁 navlist
│       │       └── 🐘 group.blade.php
│       ├── 📁 livewire
│       │   ├── 📁 auth
│       │   │   ├── 🐘 confirm-password.blade.php
│       │   │   ├── 🐘 forgot-password.blade.php
│       │   │   ├── 🐘 login.blade.php
│       │   │   ├── 🐘 register.blade.php
│       │   │   ├── 🐘 reset-password.blade.php
│       │   │   ├── 🐘 two-factor-challenge.blade.php
│       │   │   └── 🐘 verify-email.blade.php
│       │   ├── 📁 filament
│       │   └── 📁 settings
│       │       ├── 📁 two-factor
│       │       │   └── 🐘 recovery-codes.blade.php
│       │       ├── 🐘 appearance.blade.php
│       │       ├── 🐘 delete-user-form.blade.php
│       │       ├── 🐘 password.blade.php
│       │       ├── 🐘 profile.blade.php
│       │       └── 🐘 two-factor.blade.php
│       ├── 📁 login
│       │   ├── 🎨 login.css
│       │   └── 📄 login.js
│       ├── 📁 partials
│       │   ├── 🐘 head.blade.php
│       │   └── 🐘 settings-heading.blade.php
│       ├── 🐘 dashboard.blade.php
│       └── 🐘 welcome.blade.php
├── 📁 routes
│   ├── 🐘 console.php
│   ├── 🐘 settings.php
│   └── 🐘 web.php
├── 📁 scripts
├── 📁 storage
│   └── 📁 app
│       ├── 📁 private
│       │   └── ⚙️ .gitignore
│       ├── 📁 public
│       │   └── ⚙️ .gitignore
│       └── ⚙️ .gitignore
├── 📁 tests
│   ├── 📁 Feature
│   │   ├── 📁 Auth
│   │   │   ├── 🐘 AuthenticationTest.php
│   │   │   ├── 🐘 EmailVerificationTest.php
│   │   │   ├── 🐘 PasswordConfirmationTest.php
│   │   │   ├── 🐘 PasswordResetTest.php
│   │   │   └── 🐘 TwoFactorChallengeTest.php
│   │   ├── 📁 Core
│   │   │   └── 📁 ExceptionHandling
│   │   │       └── 🐘 SystemErrorReporterTest.php
│   │   ├── 📁 Domains
│   │   │   └── 📁 Subscriptions
│   │   │       └── 🐘 SubscriptionPlanWorkflowTest.php
│   │   ├── 📁 Filament
│   │   │   ├── 📁 Admin
│   │   │   │   ├── 🐘 ActivityLogsPageTest.php
│   │   │   │   ├── 🐘 AdminExerciseDetailsPageTest.php
│   │   │   │   ├── 🐘 AdminExercisesPageTest.php
│   │   │   │   ├── 🐘 ErrorsPageTest.php
│   │   │   │   ├── 🐘 SubscriptionPlansPageTest.php
│   │   │   │   ├── 🐘 SystemSettingsPageTest.php
│   │   │   │   └── 🐘 TemplatesPageTest.php
│   │   │   └── 📁 Physio
│   │   │       ├── 🐘 AppointmentsPageTest.php
│   │   │       ├── 🐘 ExercisesPageTest.php
│   │   │       ├── 🐘 PatientFilesPageTest.php
│   │   │       ├── 🐘 PatientProfilePageTest.php
│   │   │       └── 🐘 PatientsListPageTest.php
│   │   ├── 🐘 DashboardTest.php
│   │   └── 🐘 ExampleTest.php
│   ├── 📁 Unit
│   │   ├── 📁 Core
│   │   │   └── 📁 Support
│   │   │       └── 🐘 ByteFormatterTest.php
│   │   ├── 📁 Domains
│   │   │   ├── 📁 Appointments
│   │   │   │   ├── 📁 DTO
│   │   │   │   │   └── 🐘 AppointmentDTOTest.php
│   │   │   │   ├── 📁 Enums
│   │   │   │   │   └── 🐘 AppointmentEnumsTest.php
│   │   │   │   ├── 📁 Interface
│   │   │   │   │   └── 🐘 AppointmentInterfaceTest.php
│   │   │   │   ├── 📁 Models
│   │   │   │   │   └── 🐘 AppointmentScheduleModelTest.php
│   │   │   │   └── 📁 Repositories
│   │   │   │       └── 🐘 AppointmentRepositoryTest.php
│   │   │   ├── 📁 Exercises
│   │   │   │   ├── 📁 Actions
│   │   │   │   │   ├── 🐘 CreateExerciseActionTest.php
│   │   │   │   │   └── 🐘 UpdateExerciseActionTest.php
│   │   │   │   ├── 📁 Repositories
│   │   │   │   │   └── 🐘 ExerciseRepositoryTest.php
│   │   │   │   ├── 🐘 DeleteExerciseActionTest.php
│   │   │   │   ├── 🐘 ExerciseBodyAreasTest.php
│   │   │   │   ├── 🐘 ExerciseDifficultyLevelsTest.php
│   │   │   │   └── 🐘 ExerciseTargetMusclesTest.php
│   │   │   ├── 📁 Injuries
│   │   │   │   ├── 📁 Actions
│   │   │   │   │   ├── 🐘 CloseCaseActionTest.php
│   │   │   │   │   ├── 🐘 CreateCaseActionTest.php
│   │   │   │   │   ├── 🐘 DeleteInjuryDocumentActionTest.php
│   │   │   │   │   ├── 🐘 UpdateCaseActionTest.php
│   │   │   │   │   └── 🐘 UploadInjuryDocumentActionTest.php
│   │   │   │   ├── 📁 DTO
│   │   │   │   │   ├── 🐘 CreateCaseDataTest.php
│   │   │   │   │   └── 🐘 UpdateCaseDataTest.php
│   │   │   │   ├── 📁 Encryption
│   │   │   │   │   └── 🐘 InjuryEncryptionTest.php
│   │   │   │   └── 📁 Repositories
│   │   │   │       ├── 🐘 InjuryDocumentRepositoryTest.php
│   │   │   │       └── 🐘 InjuryRepositoryTest.php
│   │   │   ├── 📁 Patients
│   │   │   │   ├── 📁 Actions
│   │   │   │   │   ├── 📁 MedicalHistory
│   │   │   │   │   │   ├── 🐘 CreateMedicalHistoryActionTest.php
│   │   │   │   │   │   ├── 🐘 DeleteMedicalHistoryActionTest.php
│   │   │   │   │   │   └── 🐘 UpdateMedicalHistoryActionTest.php
│   │   │   │   │   ├── 📁 Medication
│   │   │   │   │   │   ├── 🐘 CreateMedicationActionTest.php
│   │   │   │   │   │   ├── 🐘 DeleteMedicationActionTest.php
│   │   │   │   │   │   ├── 🐘 MedicationEndDateTest.php
│   │   │   │   │   │   └── 🐘 UpdateMedicationActionTest.php
│   │   │   │   │   ├── 📁 Patient
│   │   │   │   │   │   ├── 🐘 BloodTypeTest.php
│   │   │   │   │   │   ├── 🐘 CreatePatientActionTest.php
│   │   │   │   │   │   ├── 🐘 DownloadPatientDocumentActionTest.php
│   │   │   │   │   │   ├── 🐘 PatientActiveStatusTest.php
│   │   │   │   │   │   ├── 🐘 PatientEmailEditTest.php
│   │   │   │   │   │   ├── 🐘 UnlinkPatientFromTherapistActionTest.php
│   │   │   │   │   │   ├── 🐘 UpdatePatientDocumentActionTest.php
│   │   │   │   │   │   └── 🐘 UpdatePatientProfileDetailsActionTest.php
│   │   │   │   │   ├── 📁 Rehabilitation
│   │   │   │   │   │   ├── 🐘 CreateRehabilitationActionTest.php
│   │   │   │   │   │   ├── 🐘 DeleteRehabilitationActionTest.php
│   │   │   │   │   │   └── 🐘 UpdateRehabilitationActionTest.php
│   │   │   │   │   └── 📁 SurgicalHistory
│   │   │   │   │       ├── 🐘 CreateSurgicalHistoryActionTest.php
│   │   │   │   │       ├── 🐘 DeleteSurgicalHistoryActionTest.php
│   │   │   │   │       └── 🐘 UpdateSurgicalHistoryActionTest.php
│   │   │   │   ├── 📁 DTO
│   │   │   │   │   ├── 🐘 CreateMedicalHistoryDataTest.php
│   │   │   │   │   ├── 🐘 CreateMedicationDataTest.php
│   │   │   │   │   └── 🐘 CreatePatientDataTest.php
│   │   │   │   ├── 📁 Encryption
│   │   │   │   │   └── 🐘 PatientEncryptionTest.php
│   │   │   │   ├── 📁 Models
│   │   │   │   │   └── 🐘 PatientDocumentTest.php
│   │   │   │   ├── 📁 Repositories
│   │   │   │   │   ├── 🐘 MedicalHistoryRepositoryTest.php
│   │   │   │   │   ├── 🐘 MedicationRepositoryTest.php
│   │   │   │   │   ├── 🐘 PatientListPaginationTest.php
│   │   │   │   │   ├── 🐘 PatientRepositoryTest.php
│   │   │   │   │   ├── 🐘 RehabilitationRepositoryTest.php
│   │   │   │   │   └── 🐘 SurgicalHistoryRepositoryTest.php
│   │   │   │   └── 📁 Services
│   │   │   │       ├── 🐘 PatientDocumentServiceTest.php
│   │   │   │       └── 🐘 PatientLinkExistingUserTest.php
│   │   │   ├── 📁 Sessions
│   │   │   │   ├── 📁 Actions
│   │   │   │   │   ├── 🐘 AddExerciseToSessionActionTest.php
│   │   │   │   │   ├── 🐘 CreateSessionActionTest.php
│   │   │   │   │   ├── 🐘 RemoveExerciseFromSessionActionTest.php
│   │   │   │   │   ├── 🐘 UpdateExerciseInSessionActionTest.php
│   │   │   │   │   └── 🐘 UpdateSessionActionTest.php
│   │   │   │   ├── 📁 DTO
│   │   │   │   │   └── 🐘 CreateSessionDataTest.php
│   │   │   │   └── 📁 Repositories
│   │   │   │       ├── 🐘 SessionExerciseRepositoryTest.php
│   │   │   │       └── 🐘 SessionRepositoryTest.php
│   │   │   ├── 📁 Settings
│   │   │   │   └── 📁 Actions
│   │   │   │       ├── 🐘 UpdateGeneralSettingsActionTest.php
│   │   │   │       └── 🐘 UpdateNotificationSettingsActionTest.php
│   │   │   ├── 📁 Subscriptions
│   │   │   │   ├── 📁 Actions
│   │   │   │   │   ├── 🐘 CreateSubscriptionPlanActionTest.php
│   │   │   │   │   └── 🐘 UpdateSubscriptionPlanActionTest.php
│   │   │   │   ├── 📁 DTO
│   │   │   │   │   ├── 🐘 CreateSubscriptionPlanDTOTest.php
│   │   │   │   │   └── 🐘 UpdateSubscriptionPlanDTOTest.php
│   │   │   │   └── 📁 Enums
│   │   │   │       └── 🐘 BillingCycleTest.php
│   │   │   ├── 📁 Support
│   │   │   │   └── 🐘 helpers.php
│   │   │   ├── 📁 Templates
│   │   │   │   ├── 📁 Actions
│   │   │   │   │   ├── 🐘 CreateCustomTemplateActionTest.php
│   │   │   │   │   ├── 🐘 CreateFormEntryActionTest.php
│   │   │   │   │   └── 🐘 DeleteCustomTemplateActionTest.php
│   │   │   │   ├── 📁 DTO
│   │   │   │   │   ├── 🐘 CreateCustomTemplateDataTest.php
│   │   │   │   │   └── 🐘 CreateFormEntryDataTest.php
│   │   │   │   └── 📁 Repositories
│   │   │   │       ├── 🐘 FormEntryRepositoryTest.php
│   │   │   │       └── 🐘 TemplateRepositoryTest.php
│   │   │   ├── 📁 Therapists
│   │   │   │   ├── 📁 Actions
│   │   │   │   │   ├── 🐘 CheckTherapistDeletableActionTest.php
│   │   │   │   │   ├── 🐘 CreateTherapistActionTest.php
│   │   │   │   │   ├── 🐘 ToggleTherapistStatusActionTest.php
│   │   │   │   │   └── 🐘 UpdateTherapistActionTest.php
│   │   │   │   └── 📁 Repositories
│   │   │   │       └── 🐘 TherapistRepositoryTest.php
│   │   │   └── 📁 Users
│   │   │       └── 🐘 UserPhoneTest.php
│   │   ├── 📁 Infrastructure
│   │   │   └── 🐘 RedisConnectionTest.php
│   │   ├── 📁 Patient
│   │   └── 🐘 ExampleTest.php
│   ├── 🐘 Pest.php
│   └── 🐘 TestCase.php
├── ⚙️ .dockerignore
├── ⚙️ .editorconfig
├── ⚙️ .gitattributes
├── ⚙️ .gitignore
├── 🐳 Dockerfile
├── 📄 artisan
├── ⚙️ composer.json
├── ⚙️ docker-compose.yml
├── ⚙️ package-lock.json
├── ⚙️ package.json
├── ⚙️ phpunit.xml
└── 📄 vite.config.js
```

---
*Generated by FileTree Pro Extension*