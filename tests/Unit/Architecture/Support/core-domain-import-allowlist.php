<?php

declare(strict_types=1);

/*
| Core → Domain Service/Action/Repository imports that already exist.
| CoreDomainImportTest fails on any import not listed here: Core is infrastructure and should
| not grow new calls into domain logic. To remove debt, delete the import and its line.
| To accept a new one, add the line under its group with the reason.
*/

return [
    // Case brief context: reads the case records it summarises (kept in Core: audit rows and queued jobs store its class names).
    'Core\\AgenticAi|App\\Domains\\Injuries\\Services\\InjuryService|AgenticAi/Services/CaseAgentCaseAccess.php',
    'Core\\AgenticAi|App\\Domains\\Patients\\Services\\MedicalHistoryService|AgenticAi/Services/CaseAgentContextAssembler.php',
    'Core\\AgenticAi|App\\Domains\\Patients\\Services\\MedicationService|AgenticAi/Services/CaseAgentContextAssembler.php',
    'Core\\AgenticAi|App\\Domains\\Patients\\Services\\PatientService|AgenticAi/Services/CaseAgentCaseAccess.php',
    'Core\\AgenticAi|App\\Domains\\Patients\\Services\\RehabilitationService|AgenticAi/Services/CaseAgentContextAssembler.php',
    'Core\\AgenticAi|App\\Domains\\Patients\\Services\\SurgicalHistoryService|AgenticAi/Services/CaseAgentContextAssembler.php',
    'Core\\AgenticAi|App\\Domains\\Sessions\\Services\\SessionService|AgenticAi/Services/CaseAgentContextAssembler.php',
    'Core\\AgenticAi|App\\Domains\\Templates\\Services\\FormEntryService|AgenticAi/Services/CaseAgentContextAssembler.php',

    // Admin home: one read-only composition of the admin dashboard figures.
    'Core\\Analytics|App\\Domains\\Analytics\\Admin\\Services\\AdminDashboardService|Analytics/Services/AdminDashboardHome.php',
    'Core\\Analytics|App\\Domains\\Patients\\Services\\AdminPatientService|Analytics/Services/AdminDashboardHome.php',
    'Core\\Analytics|App\\Domains\\Subscriptions\\Services\\AdminBillingService|Analytics/Services/AdminDashboardHome.php',
    'Core\\Analytics|App\\Domains\\Therapists\\Services\\TherapistService|Analytics/Services/AdminDashboardHome.php',

    // Login and request middleware: post-login routing, maintenance gate and last-seen capture.
    'Core\\Auth|App\\Domains\\Analytics\\Admin\\Actions\\RecordUserActivityHourAction|Auth/Middleware/RecordUserLastSeen.php',
    'Core\\Auth|App\\Domains\\Analytics\\Admin\\Actions\\RecordUserDailyActivityAction|Auth/Middleware/RecordUserLastSeen.php',
    'Core\\Auth|App\\Domains\\PatientPortal\\Services\\PatientPortalService|Auth/Responses/LoginResponse.php',
    'Core\\Auth|App\\Domains\\Patients\\Actions\\RevokeGuardianAccessAction|Auth/Responses/LoginResponse.php',
    'Core\\Auth|App\\Domains\\Patients\\Services\\AccountBookingCodeService|Auth/Responses/LoginResponse.php',
    'Core\\Auth|App\\Domains\\Settings\\Services\\MaintenanceModeService|Auth/Middleware/BlockDuringMaintenance.php',
    'Core\\Auth|App\\Domains\\Settings\\Services\\MaintenanceModeService|Auth/Responses/LoginResponse.php',

    // SPA shell and payloads: badges, avatars and the appointment clock shown in every panel.
    'Core\\Spa|App\\Domains\\Appointments\\Services\\AppointmentClock|Spa/AppointmentDetailPayload.php',
    'Core\\Spa|App\\Domains\\PublicIntake\\Submissions\\Services\\ContactSubmissionAdminService|Spa/SpaShellBuilder.php',
    'Core\\Spa|App\\Domains\\Settings\\Services\\MaintenanceModeService|Spa/SpaShellBuilder.php',
    'Core\\Spa|App\\Domains\\Therapists\\Services\\TherapistPhotoService|Spa/TheraLinkUiAvatarsProvider.php',
];
