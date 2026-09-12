<?php

declare(strict_types=1);

/**
 * Frozen category-E allowlist (Phase 9).
 * Format: owner|import|relativeFile
 *
 * New illegal cross-domain Service/Action/Repository imports fail the architecture test.
 * To remove debt: delete the coupling and remove the matching line here in the same PR.
 * To add an accepted exception: document in the decoupling plan §6 / §6.1, then add the line.
 *
 * @return list<string>
 */
return [
    'AdminAnalytics|App\\Domains\\Subscriptions\\Interface\\Repositories\\IPaymentRepository|AdminAnalytics/Services/AdminDashboardService.php',
    'AdminAnalytics|App\\Domains\\Therapists\\Interface\\Repositories\\ITherapistRepository|AdminAnalytics/Services/AdminDashboardService.php',
    'Analytics|App\\Domains\\Appointments\\Interface\\Repositories\\IAppointmentRepository|Analytics/Repositories/AnalyticsRepository.php',
    'Analytics|App\\Domains\\Patients\\Interface\\Repositories\\IPatientRepository|Analytics/Repositories/AnalyticsRepository.php',
    'Appointments|App\\Domains\\Patients\\Interface\\Repositories\\IPatientRepository|Appointments/Actions/ResolveAppointmentPatientSelectionAction.php',
    'Appointments|App\\Domains\\Patients\\Interface\\Repositories\\IPatientRepository|Appointments/Services/AppointmentService.php',
    'Appointments|App\\Domains\\Patients\\Interface\\Repositories\\IPatientRepository|Appointments/Support/AppointmentFieldGuard.php',
    'Appointments|App\\Domains\\Subscriptions\\Interface\\Services\\IFeatureAccessService|Appointments/Services/AppointmentReminderService.php',
    'Appointments|App\\Domains\\Therapists\\Interface\\Services\\ITherapistLocationService|Appointments/Services/AppointmentReminderService.php',
    'Exercises|App\\Domains\\PatientPortal\\Interface\\Repositories\\IPatientPortalRepository|Exercises/Services/ExerciseDocumentService.php',
    'Exercises|App\\Domains\\Sessions\\Interface\\Repositories\\ISessionExerciseRepository|Exercises/Actions/ListExerciseSessionUsageAction.php',
    'Exports|App\\Domains\\Analytics\\Actions\\ExportPhysioAnalyticsExcelAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Analytics\\Actions\\ExportPhysioAnalyticsPdfAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Analytics\\Actions\\ExportPhysioInactivePatientsExcelAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Appointments\\Actions\\ExportAppointmentsDayPdfAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Appointments\\Actions\\ExportAppointmentsMonthPdfAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Appointments\\Actions\\ExportAppointmentsWeekPdfAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Finance\\Actions\\ExportIncomeStatementAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Finance\\Interface\\Services\\ITransactionService|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Patients\\Actions\\ExportCaseReportAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Patients\\Actions\\ExportPatientRecordAction|Exports/Actions/GeneratePhysioExportAction.php',
    'Exports|App\\Domains\\Patients\\Actions\\ExportPatientRecordAction|Exports/Actions/GenerateTherapistExportAction.php',
    'Exports|App\\Domains\\Patients\\Interface\\Services\\IPatientDocumentService|Exports/Actions/GenerateTherapistExportAction.php',
    'Injuries|App\\Domains\\Patients\\Interface\\Repositories\\IPatientRepository|Injuries/Services/PhysioCaseSessionGuard.php',
    'Injuries|App\\Domains\\Patients\\Repositories\\PatientRepository|Injuries/Services/InjuryService.php',
    'Injuries|App\\Domains\\Sessions\\Interface\\Repositories\\ISessionRepository|Injuries/Services/PhysioCaseSessionGuard.php',
    'Notifications|App\\Domains\\PatientPortal\\Interface\\Services\\INotificationVisibleUserResolver|Notifications/Services/NotificationService.php',
    'Notifications|App\\Domains\\Subscriptions\\Interface\\Repositories\\ISubscriptionRepository|Notifications/Services/NotificationService.php',
    'PatientPortal|App\\Domains\\Automation\\Actions\\SendPatientActivationMessageAction|PatientPortal/Listeners/SendActivationMessageListener.php',
    'Patients|App\\Domains\\Subscriptions\\Interface\\Services\\IFeatureAccessService|Patients/Services/MonthlyNeglectedCasesReportService.php',
    'Subscriptions|App\\Domains\\AdminAnalytics\\Services\\AdminAnalyticsService|Subscriptions/Listeners/BustAdminBillingCacheListener.php',
    'Subscriptions|App\\Domains\\Analytics\\Repositories\\AnalyticsRepository|Subscriptions/Services/FeatureAccessService.php',
    'Subscriptions|App\\Domains\\Notifications\\Interface\\Repositories\\INotificationRepository|Subscriptions/Actions/GrantReferralGiftToTherapistAction.php',
    'Subscriptions|App\\Domains\\Notifications\\Interface\\Repositories\\INotificationRepository|Subscriptions/Addons/Services/AddonExpiryProcessingService.php',
    'Subscriptions|App\\Domains\\Notifications\\Interface\\Repositories\\INotificationRepository|Subscriptions/Services/SubscriptionExpiryGraceService.php',
    'Subscriptions|App\\Domains\\Patients\\Interface\\Repositories\\IPatientRepository|Subscriptions/Support/SubscriptionPlanUsageGuard.php',
    'Subscriptions|App\\Domains\\Therapists\\Interface\\Repositories\\IQuotaLimitRepository|Subscriptions/Support/SubscriptionPlanUsageGuard.php',
    'Subscriptions|App\\Domains\\Therapists\\Interface\\Repositories\\ITherapistRepository|Subscriptions/Actions/GrantReferralGiftToTherapistAction.php',
    'Subscriptions|App\\Domains\\Therapists\\Interface\\Repositories\\ITherapistRepository|Subscriptions/Services/TherapistSelfSubscriptionService.php',
    'Subscriptions|App\\Domains\\Therapists\\Interface\\Repositories\\ITherapistRepository|Subscriptions/Services/TherapistSubscriptionAssignmentService.php',
    'Subscriptions|App\\Domains\\Therapists\\Interface\\Repositories\\ITherapistRepository|Subscriptions/Services/TherapistSubscriptionCancellationService.php',
    'Subscriptions|App\\Domains\\Therapists\\Interface\\Repositories\\ITherapistRepository|Subscriptions/Whish/Services/WhishSubscriptionFulfillmentService.php',
    'Therapists|App\\Domains\\Analytics\\Interface\\Services\\IAnalyticsService|Therapists/Actions/GetDailyBriefingAction.php',
    'Therapists|App\\Domains\\Appointments\\Interface\\Repositories\\IAppointmentRepository|Therapists/Actions/GetDailyBriefingAction.php',
    'Therapists|App\\Domains\\Finance\\Interface\\Repositories\\ITransactionRepository|Therapists/Actions/GetDailyBriefingAction.php',
    'Therapists|App\\Domains\\Notifications\\Interface\\Repositories\\INotificationRepository|Therapists/Services/PatientLimitNotificationService.php',
    'Therapists|App\\Domains\\Patients\\Interface\\Repositories\\IPatientRepository|Therapists/Actions/GetDailyBriefingAction.php',
    'Therapists|App\\Domains\\Patients\\Interface\\Repositories\\IPatientRepository|Therapists/Queries/LoadTherapistAdminDetailQuery.php',
    'Therapists|App\\Domains\\Patients\\Interface\\Repositories\\IPatientRepository|Therapists/Services/PatientLimitNotificationService.php',
    'Therapists|App\\Domains\\Patients\\Interface\\Repositories\\IPatientRepository|Therapists/Services/TherapistQuotaLimitService.php',
    'Therapists|App\\Domains\\Patients\\Interface\\Repositories\\IPatientRepository|Therapists/Services/TherapistUsageService.php',
    'Therapists|App\\Domains\\Patients\\Interface\\Repositories\\IPatientRepository|Therapists/Support/TherapistProfileUsageGuard.php',
    'Therapists|App\\Domains\\Patients\\Interface\\Services\\IPhysioPatientListService|Therapists/Actions/GetDailyBriefingAction.php',
    'Therapists|App\\Domains\\Subscriptions\\Interface\\Gateways\\ISubscriptionPaymentGateway|Therapists/Actions/CreateTherapistWithSubscriptionAction.php',
    'Therapists|App\\Domains\\Subscriptions\\Interface\\Gateways\\ISubscriptionPaymentGateway|Therapists/Services/TherapistService.php',
    'Therapists|App\\Domains\\Subscriptions\\Interface\\Repositories\\IDiscountSubscriptionPlanRepository|Therapists/Actions/CreateTherapistWithSubscriptionAction.php',
    'Therapists|App\\Domains\\Subscriptions\\Interface\\Repositories\\ISubscriptionRepository|Therapists/Services/TherapistService.php',
];
