<?php

declare(strict_types=1);

/**
 * Frozen category-E allowlist (Phase 9).
 * Format: owner|import|relativeFile
 *
 * Regenerated for pragmatic architecture (concrete Services/Repositories;
 * Interface\* 1:1 wrappers removed in Phases 3–4).
 *
 * @return list<string>
 */
return [
    'Analytics|App\\Domains\\Subscriptions\\Repositories\\PaymentRepository|Analytics/Admin/Services/AdminDashboardService.php',
    'Analytics|App\\Domains\\Therapists\\Repositories\\TherapistRepository|Analytics/Admin/Services/AdminDashboardService.php',
    'Analytics|App\\Domains\\Appointments\\Repositories\\AppointmentRepository|Analytics/Physio/Repositories/AnalyticsRepository.php',
    'Analytics|App\\Domains\\Exercises\\Models\\Exercise|Analytics/Physio/Repositories/AnalyticsRepository.php',
    'Analytics|App\\Domains\\Sessions\\Repositories\\Concerns\\BuildsExerciseSessionUsageQuery|Analytics/Physio/Repositories/AnalyticsRepository.php',
    'Analytics|App\\Domains\\Patients\\Repositories\\PatientCaseMetricsRepository|Analytics/Physio/Repositories/AnalyticsRepository.php',
    'Analytics|App\\Domains\\Subscriptions\\Repositories\\SubscriptionPlanRepository|Analytics/Physio/Support/AnalyticsUpgradeHints.php',
    'Analytics|App\\Domains\\Subscriptions\\Services\\FeatureAccessService|Analytics/Physio/Support/PhysioAnalyticsMetricGate.php',
    // The Analysis page payload shows whether the plan includes exports (moved out of app/Core/Spa).
    'Analytics|App\\Domains\\Subscriptions\\Services\\FeatureAccessService|Analytics/Physio/Presenters/PhysioAnalysisPresenter.php',
    'Appointments|App\\Domains\\Patients\\Repositories\\PhysioPatientListRepository|Appointments/Services/AppointmentService.php',
    'Appointments|App\\Domains\\Patients\\Repositories\\PhysioPatientListRepository|Appointments/Support/AppointmentFieldGuard.php',
    'Appointments|App\\Domains\\Patients\\Repositories\\PatientRepository|Appointments/Actions/ResolveAppointmentPatientSelectionAction.php',
    'Appointments|App\\Domains\\Patients\\Repositories\\PhysioPatientListRepository|Appointments/Actions/ResolveAppointmentPatientSelectionAction.php',
    'Appointments|App\\Domains\\Patients\\Support\\PhoneDisplayFormatter|Appointments/Support/AppointmentsSchedulePrintProps.php',
    'Appointments|App\\Domains\\Subscriptions\\Services\\FeatureAccessService|Appointments/Actions/QueueFixedTimeAppointmentRemindersAction.php',
    'Appointments|App\\Domains\\Subscriptions\\Services\\FeatureAccessService|Appointments/Support/AppointmentReminderEligibility.php',
    'Appointments|App\\Domains\\Therapists\\Services\\TherapistLocationService|Appointments/Services/AppointmentReminderService.php',
    // booking T3: the availability engine reads appointment instants through the clock port (spec 6.3.1).
    // Online booking is a plan lever: the one Booking seam that asks the plan (like the reminder gates in Appointments).
    'Booking|App\\Domains\\Subscriptions\\Services\\FeatureAccessService|Booking/Services/BookingPlanEntitlement.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Services/AvailabilityService.php',
    // booking T6: direct confirm creates the appointment through the normal service (spec 11.1 step 5),
    // reads the practice clock for the hold expiry, and the matcher reads Patient and
    // GuardianPatient (models, scanner excluded, listed here for the record).
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentService|Booking/Services/BookingConfirmationService.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Services/BookingConfirmationService.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Actions/CreateBookingRequestAction.php',
    // booking T7: accept creates the patients row through the normal patient service (spec 11.1 step 4).
    'Booking|App\\Domains\\Patients\\Services\\PatientService|Booking/Services/BookingPatientResolver.php',
    // HUS-90: the account booking code lives with the patient account; booking only compares it, activation only creates it.
    'Booking|App\\Domains\\Patients\\Services\\AccountBookingCodeService|Booking/Services/ReturningPatientMatcher.php',
    'PatientPortal|App\\Domains\\Patients\\Services\\AccountBookingCodeService|PatientPortal/Services/AccountActivationService.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Services/BookingCapacityProbeService.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Services/BookingChangeNotices.php',
    // booking T9: the manage link reads the practice clock and the patient cancel runs the appointment cancel path.
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Services/BookingManageLinkService.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentService|Booking/Actions/CancelAppointmentByPatientAction.php',
    // booking T11: the strike window counts from the appointment end on the practice clock.
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Actions/SyncStrikeForAppointmentAction.php',
    // booking T15: the public page header shows the therapist's photo (Therapists owns it).
    'Booking|App\\Domains\\Therapists\\Services\\TherapistPhotoService|Booking/Presentation/BookingHeaderData.php',
    // booking T15: the Booking tab's monthly line counts the practice's calendar month.
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Services/BookingLinkStatsService.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Services/BookingVisitCounter.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Services/BookingVisitorIdentity.php',
    // booking: the per phone upcoming limit counts from now on the practice clock (spec 7.3).
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Services/BookingPhoneLimits.php',
    // The physio calendar feed lays pending booking requests over the appointments (moved out of app/Core/Spa).
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Presentation/AppointmentCalendarFeed.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentCalendarQueryService|Booking/Presentation/AppointmentCalendarFeed.php',
    // The booking page status reads the practice clock to say "today" / "tomorrow" for the next free slot.
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Presentation/BookingPageStatusData.php',
    // Tenant guard: exports run the same patient → case → session ownership check as the case screens.
    'Exercises|App\\Domains\\Injuries\\Services\\PhysioCaseSessionGuard|Exercises/Actions/ExportExerciseProgramAction.php',
    'Exports|App\\Domains\\Injuries\\Services\\PhysioCaseSessionGuard|Exports/Actions/GeneratePhysioExportAction.php',
    'Exercises|App\\Domains\\PatientPortal\\Repositories\\PatientPortalRepository|Exercises/Services/ExerciseDocumentService.php',
    'Exercises|App\\Domains\\Sessions\\Repositories\\SessionExerciseRepository|Exercises/Actions/ListExerciseSessionUsageAction.php',
    'Exports|App\\Domains\\Analytics\\Physio\\Actions\\ExportPhysioAnalyticsExcelAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Analytics\\Physio\\Actions\\ExportPhysioAnalyticsPdfAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Analytics\\Physio\\Actions\\ExportPhysioUnbookedPatientsExcelAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Analytics\\Admin\\Actions\\ExportAdminAnalyticsAction|Exports/Actions/GenerateAdminExportAction.php',
    'Exports|App\\Domains\\Analytics\\Admin\\Services\\AdminAnalyticsService|Exports/Actions/GenerateAdminExportAction.php',
    'Exports|App\\Domains\\Finance\\Actions\\ExportIncomeStatementAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Finance\\Services\\TransactionService|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Appointments\\Actions\\ExportAppointmentsDayPdfAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Appointments\\Actions\\ExportAppointmentsWeekPdfAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Appointments\\Actions\\ExportAppointmentsMonthPdfAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Exercises\\Actions\\ExportExerciseProgramAction|Exports/Actions/GeneratePhysioExportAction.php',
    // The ICF chart PDF is one more physio export the generator renders, like the case report and exercise program.
    'Exports|App\\Domains\\Injuries\\Actions\\ExportIcfChartAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\PatientPortal\\Actions\\RenderPatientCaseReportAction|Exports/Actions/GeneratePatientExportAction.php',
    'Exports|App\\Domains\\PatientPortal\\Actions\\RenderPatientSessionReportAction|Exports/Actions/GeneratePatientExportAction.php',
    'Exports|App\\Domains\\Patients\\Actions\\ExportCaseReportAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Patients\\Actions\\ExportPatientRecordAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Patients\\Actions\\ExportPatientRecordAction|Exports/Actions/GenerateTherapistExportAction.php',
    'Exports|App\\Domains\\Patients\\Repositories\\AdminPatientRepository|Exports/Actions/GenerateAdminExportAction.php',
    'Exports|App\\Domains\\Patients\\Services\\PatientDocumentService|Exports/Actions/GenerateTherapistExportAction.php',
    'Exports|App\\Domains\\PublicIntake\\Submissions\\Actions\\ExportContactSubmissionsAction|Exports/Actions/GenerateAdminExportAction.php',
    'Exports|App\\Domains\\PublicIntake\\Submissions\\Services\\ContactSubmissionAdminService|Exports/Actions/GenerateAdminExportAction.php',
    'Injuries|App\\Domains\\Patients\\Repositories\\PatientCaseMetricsRepository|Injuries/Services/InjuryService.php',
    'Injuries|App\\Domains\\Patients\\Repositories\\PatientRepository|Injuries/Services/PhysioCaseSessionGuard.php',
    'Injuries|App\\Domains\\Patients\\Repositories\\PatientRepository|Injuries/Services/PhysioSessionOwnershipContext.php',
    'Injuries|App\\Domains\\Sessions\\Repositories\\SessionRepository|Injuries/Services/PhysioCaseSessionGuard.php',
    'Injuries|App\\Domains\\Sessions\\Repositories\\SessionRepository|Injuries/Services/PhysioSessionOwnershipContext.php',
    // The patient files modal groups general (patient) files with each case's files (moved out of app/Core/Spa).
    'Injuries|App\\Domains\\Patients\\Services\\PatientDocumentService|Injuries/Presenters/PatientGlobalDocumentTreePresenter.php',
    'Notifications|App\\Domains\\Subscriptions\\Repositories\\SubscriptionRepository|Notifications/Services/NotificationService.php',
    'PatientPortal|App\\Domains\\Automation\\Actions\\SendPatientActivationMessageAction|PatientPortal/Listeners/SendActivationMessageListener.php',
    'PatientPortal|App\\Domains\\Patients\\Services\\PatientDocumentService|PatientPortal/Services/PatientPortalService.php',
    'Patients|App\\Domains\\Subscriptions\\Services\\FeatureAccessService|Patients/Services/MonthlyNeglectedCasesReportService.php',
    // Track F: the patient record PDF prints form answers the way FormEntryService::displayValue writes them
    // (the Blade view called it at render time; the print props now do).
    'Patients|App\\Domains\\Templates\\Services\\FormEntryService|Patients/Support/PatientRecordPrintProps.php',
    'Subscriptions|App\\Domains\\Analytics\\Admin\\Services\\AdminDashboardService|Subscriptions/Listeners/BustAdminBillingCacheListener.php',
    'Subscriptions|App\\Domains\\Analytics\\Physio\\Repositories\\AnalyticsRepository|Subscriptions/Services/FeatureAccessService.php',
    'Storage|App\\Domains\\Analytics\\Admin\\Services\\AdminDashboardService|Storage/Actions/FinalizeDocumentDeletionAction.php',
    'Storage|App\\Domains\\Analytics\\Admin\\Services\\AdminDashboardService|Storage/Services/StorageService.php',
    'Subscriptions|App\\Domains\\Patients\\Repositories\\PhysioPatientListRepository|Subscriptions/Support/SubscriptionPlanUsageGuard.php',
    'Subscriptions|App\\Domains\\Storage\\Repositories\\FileUsageRepository|Subscriptions/Support/SubscriptionPlanUsageGuard.php',
    'Subscriptions|App\\Domains\\Therapists\\Repositories\\QuotaLimitRepository|Subscriptions/Support/SubscriptionPlanUsageGuard.php',
    'Subscriptions|App\\Domains\\Therapists\\Repositories\\TherapistRepository|Subscriptions/Actions/GrantReferralGiftToTherapistAction.php',
    // Locks the profile while it moves a subscription end date.
    'Subscriptions|App\\Domains\\Therapists\\Repositories\\TherapistRepository|Subscriptions/Services/SubscriptionExpiryService.php',
    'Subscriptions|App\\Domains\\Therapists\\Repositories\\TherapistRepository|Subscriptions/Services/TherapistSelfSubscriptionService.php',
    'Subscriptions|App\\Domains\\Therapists\\Repositories\\TherapistRepository|Subscriptions/Services/TherapistSubscriptionAssignmentService.php',
    'Subscriptions|App\\Domains\\Therapists\\Repositories\\TherapistRepository|Subscriptions/Services/TherapistSubscriptionCancellationService.php',
    'Subscriptions|App\\Domains\\Therapists\\Repositories\\TherapistRepository|Subscriptions/Whish/Services/WhishSubscriptionFulfillmentService.php',
    'Therapists|App\\Domains\\Analytics\\Admin\\Services\\AdminDashboardService|Therapists/Actions/CreateTherapistWithSubscriptionAction.php',
    'Therapists|App\\Domains\\Analytics\\Admin\\Services\\AdminDashboardService|Therapists/Services/TherapistService.php',
    'Therapists|App\\Domains\\Analytics\\Physio\\Services\\AnalyticsService|Therapists/Actions/GetDailyBriefingAction.php',
    'Therapists|App\\Domains\\Appointments\\Repositories\\AppointmentRepository|Therapists/Actions/GetDailyBriefingAction.php',
    'Therapists|App\\Domains\\Finance\\Repositories\\TransactionRepository|Therapists/Actions/GetDailyBriefingAction.php',
    'Therapists|App\\Domains\\Notifications\\Repositories\\NotificationRepository|Therapists/Services/PatientLimitNotificationService.php',
    'Therapists|App\\Domains\\Patients\\Repositories\\PatientCaseMetricsRepository|Therapists/Actions/GetDailyBriefingAction.php',
    'Therapists|App\\Domains\\Patients\\Repositories\\PhysioPatientListRepository|Therapists/Services/TherapistAdminDetailService.php',
    'Therapists|App\\Domains\\Patients\\Repositories\\PhysioPatientListRepository|Therapists/Services/PatientLimitNotificationService.php',
    'Therapists|App\\Domains\\Patients\\Repositories\\PhysioPatientListRepository|Therapists/Services/TherapistQuotaLimitService.php',
    'Therapists|App\\Domains\\Patients\\Repositories\\PhysioPatientListRepository|Therapists/Services/TherapistUsageService.php',
    'Therapists|App\\Domains\\Patients\\Repositories\\PatientCaseMetricsRepository|Therapists/Services/TherapistUsageService.php',
    'Therapists|App\\Domains\\Patients\\Repositories\\PhysioPatientListRepository|Therapists/Support/TherapistProfileUsageGuard.php',
    'Therapists|App\\Domains\\Patients\\Services\\PhysioPatientListService|Therapists/Actions/GetDailyBriefingAction.php',
    'Therapists|App\\Domains\\Storage\\Repositories\\FileUsageRepository|Therapists/Services/TherapistQuotaLimitService.php',
    'Therapists|App\\Domains\\Storage\\Repositories\\FileUsageRepository|Therapists/Services/TherapistUsageService.php',
    'Therapists|App\\Domains\\Subscriptions\\Interface\\Gateways\\ISubscriptionPaymentGateway|Therapists/Actions/CreateTherapistWithSubscriptionAction.php',
    'Therapists|App\\Domains\\Subscriptions\\Interface\\Gateways\\ISubscriptionPaymentGateway|Therapists/Actions/ApplyTherapistSubscriptionChangesAction.php',
    'Therapists|App\\Domains\\Subscriptions\\Repositories\\DiscountSubscriptionPlanRepository|Therapists/Actions/CreateTherapistWithSubscriptionAction.php',
    'Therapists|App\\Domains\\Subscriptions\\Repositories\\SubscriptionRepository|Therapists/Actions/ApplyTherapistSubscriptionChangesAction.php',
    // Online booking A to Z: patient change, patient messages and the requests drawer use the same
    // Appointments services the other Booking entries above already call.
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Listeners/NotifyBookingPatientOfChangeListener.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Services/BookingRequestSheetService.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentLinkCodeService|Booking/Services/BookingPatientMessageBuilder.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentService|Booking/Actions/ChangeAppointmentByPatientAction.php',
    // Booking time proposals and the WhatsApp send guard (2026-12-20 baseline for the from-play staging deploy).
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Actions/ProposeBookingTimeAction.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Actions/SendBookingTimeProposalAction.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Actions/WithdrawTimeProposalAction.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Jobs/SendBookingConfirmedWhatsAppJob.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Jobs/SendBookingPatientMessageJob.php',
    'Booking|App\\Domains\\Appointments\\Services\\AppointmentClock|Booking/Presentation/Screens/ManageScreen.php',
    'Booking|App\\Domains\\Automation\\Interface\\Repositories\\IOutboundMessageRepository|Booking/Services/BookingSendGuard.php',
    'Booking|App\\Domains\\Automation\\Services\\WhatsAppAdminAlertService|Booking/Services/BookingSendGuard.php',
];
