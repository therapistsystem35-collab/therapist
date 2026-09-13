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
    'Analytics|App\\Domains\\Patients\\Repositories\\PatientCaseMetricsRepository|Analytics/Physio/Repositories/AnalyticsRepository.php',
    'Appointments|App\\Domains\\Patients\\Repositories\\PatientRepository|Appointments/Actions/ResolveAppointmentPatientSelectionAction.php',
    'Appointments|App\\Domains\\Patients\\Repositories\\PhysioPatientListRepository|Appointments/Actions/ResolveAppointmentPatientSelectionAction.php',
    'Appointments|App\\Domains\\Patients\\Repositories\\PhysioPatientListRepository|Appointments/Services/AppointmentService.php',
    'Appointments|App\\Domains\\Patients\\Repositories\\PhysioPatientListRepository|Appointments/Support/AppointmentFieldGuard.php',
    'Appointments|App\\Domains\\Subscriptions\\Services\\FeatureAccessService|Appointments/Actions/QueueFixedTimeAppointmentRemindersAction.php',
    'Appointments|App\\Domains\\Subscriptions\\Services\\FeatureAccessService|Appointments/Services/AppointmentReminderService.php',
    'Appointments|App\\Domains\\Therapists\\Services\\TherapistLocationService|Appointments/Services/AppointmentReminderService.php',
    'Exercises|App\\Domains\\PatientPortal\\Repositories\\PatientPortalRepository|Exercises/Services/ExerciseDocumentService.php',
    'Exercises|App\\Domains\\Sessions\\Repositories\\SessionExerciseRepository|Exercises/Actions/ListExerciseSessionUsageAction.php',
    'Exports|App\\Domains\\Analytics\\Physio\\Actions\\ExportPhysioAnalyticsExcelAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Analytics\\Physio\\Actions\\ExportPhysioAnalyticsPdfAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Analytics\\Physio\\Actions\\ExportPhysioInactivePatientsExcelAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Appointments\\Actions\\ExportAppointmentsDayPdfAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Appointments\\Actions\\ExportAppointmentsMonthPdfAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Appointments\\Actions\\ExportAppointmentsWeekPdfAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Finance\\Actions\\ExportIncomeStatementAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Finance\\Services\\TransactionService|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Patients\\Actions\\ExportCaseReportAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Patients\\Actions\\ExportPatientRecordAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Patients\\Actions\\ExportPatientRecordAction|Exports/Actions/GenerateTherapistExportAction.php',
    'Exports|App\\Domains\\Patients\\Services\\PatientDocumentService|Exports/Actions/GenerateTherapistExportAction.php',
    'Injuries|App\\Domains\\Patients\\Repositories\\PatientCaseMetricsRepository|Injuries/Services/InjuryService.php',
    'Injuries|App\\Domains\\Patients\\Repositories\\PatientRepository|Injuries/Services/PhysioCaseSessionGuard.php',
    'Injuries|App\\Domains\\Sessions\\Repositories\\SessionRepository|Injuries/Services/PhysioCaseSessionGuard.php',
    'Notifications|App\\Domains\\PatientPortal\\Services\\NotificationVisibleUserResolver|Notifications/Services/NotificationService.php',
    'Notifications|App\\Domains\\Subscriptions\\Repositories\\SubscriptionRepository|Notifications/Services/NotificationService.php',
    'PatientPortal|App\\Domains\\Automation\\Actions\\SendPatientActivationMessageAction|PatientPortal/Listeners/SendActivationMessageListener.php',
    'PatientPortal|App\\Domains\\Patients\\Services\\PatientDocumentService|PatientPortal/Services/PatientPortalService.php',
    'Patients|App\\Domains\\Subscriptions\\Services\\FeatureAccessService|Patients/Services/MonthlyNeglectedCasesReportService.php',
    'Subscriptions|App\\Domains\\Analytics\\Admin\\Services\\AdminAnalyticsService|Subscriptions/Listeners/BustAdminBillingCacheListener.php',
    'Subscriptions|App\\Domains\\Analytics\\Physio\\Repositories\\AnalyticsRepository|Subscriptions/Services/FeatureAccessService.php',
    'Subscriptions|App\\Domains\\Notifications\\Repositories\\NotificationRepository|Subscriptions/Actions/GrantReferralGiftToTherapistAction.php',
    'Subscriptions|App\\Domains\\Notifications\\Repositories\\NotificationRepository|Subscriptions/Addons/Services/AddonExpiryProcessingService.php',
    'Subscriptions|App\\Domains\\Notifications\\Repositories\\NotificationRepository|Subscriptions/Services/SubscriptionExpiryGraceService.php',
    'Subscriptions|App\\Domains\\Patients\\Repositories\\PhysioPatientListRepository|Subscriptions/Support/SubscriptionPlanUsageGuard.php',
    'Subscriptions|App\\Domains\\Storage\\Repositories\\FileUsageRepository|Subscriptions/Support/SubscriptionPlanUsageGuard.php',
    'Subscriptions|App\\Domains\\Therapists\\Repositories\\QuotaLimitRepository|Subscriptions/Support/SubscriptionPlanUsageGuard.php',
    'Subscriptions|App\\Domains\\Therapists\\Repositories\\TherapistRepository|Subscriptions/Actions/GrantReferralGiftToTherapistAction.php',
    'Subscriptions|App\\Domains\\Therapists\\Repositories\\TherapistRepository|Subscriptions/Services/TherapistSelfSubscriptionService.php',
    'Subscriptions|App\\Domains\\Therapists\\Repositories\\TherapistRepository|Subscriptions/Services/TherapistSubscriptionAssignmentService.php',
    'Subscriptions|App\\Domains\\Therapists\\Repositories\\TherapistRepository|Subscriptions/Services/TherapistSubscriptionCancellationService.php',
    'Subscriptions|App\\Domains\\Therapists\\Repositories\\TherapistRepository|Subscriptions/Whish/Services/WhishSubscriptionFulfillmentService.php',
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
];
