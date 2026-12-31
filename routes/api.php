<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| JSON API for the React SPA (migration Phase 1.4)
|--------------------------------------------------------------------------
|
| Prefix /api, middleware group `api` (bootstrap/app.php: Sanctum stateful + no-store + last seen).
| Auth is the normal web session (Sanctum stateful, same domain), so the React login session works here.
|
| Conventions:
| - Each panel group uses the same role middleware as its web panel. Physio also enforces the
|   subscription lockout (EnsureUserIsPhysioTherapist answers 403 JSON when locked out).
| - Controllers live in app/Http/Controllers/Api/{Admin,Physio,Patient} (Shared for endpoints used by
|   every panel) and stay thin: authorize → *Rules validation → DTO → existing Action → JsonResource.
| - Validation errors use Laravel's default 422 shape with the field names the React forms use.
| - Record IDs in paths and payloads are EncryptedId strings, never raw database ids.
| - Exports, PDFs and print views stay server-rendered; the SPA only calls their existing routes.
|
*/

use App\Core\Auth\Middleware\EnsureUserIsAdmin;
use App\Core\Auth\Middleware\EnsureUserIsPatient;
use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Http\Controllers\Api\Admin\AdminAiUsageController;
use App\Http\Controllers\Api\Admin\AdminAnalyticsController;
use App\Http\Controllers\Api\Admin\AdminAssessmentDictionaryController;
use App\Http\Controllers\Api\Admin\AdminBillingController;
use App\Http\Controllers\Api\Admin\AdminBlogAuthorController;
use App\Http\Controllers\Api\Admin\AdminBlogCategoryController;
use App\Http\Controllers\Api\Admin\AdminBlogPostController;
use App\Http\Controllers\Api\Admin\AdminBookingBlockedNumbersController;
use App\Http\Controllers\Api\Admin\AdminBroadcastController;
use App\Http\Controllers\Api\Admin\AdminCaseBriefLimitController;
use App\Http\Controllers\Api\Admin\AdminCompanyExpenseController;
use App\Http\Controllers\Api\Admin\AdminContactSubmissionController;
use App\Http\Controllers\Api\Admin\AdminExerciseController;
use App\Http\Controllers\Api\Admin\AdminExerciseLibraryImportController;
use App\Http\Controllers\Api\Admin\AdminLeadController;
use App\Http\Controllers\Api\Admin\AdminPatientController;
use App\Http\Controllers\Api\Admin\AdminPlanDetailsController;
use App\Http\Controllers\Api\Admin\AdminSeedsController;
use App\Http\Controllers\Api\Admin\AdminStorageController;
use App\Http\Controllers\Api\Admin\AdminSubscriptionPlanController;
use App\Http\Controllers\Api\Admin\AdminSystemActivityController;
use App\Http\Controllers\Api\Admin\AdminSystemErrorController;
use App\Http\Controllers\Api\Admin\AdminSystemSettingsController;
use App\Http\Controllers\Api\Admin\AdminTemplateController;
use App\Http\Controllers\Api\Admin\AdminTherapistActivityController;
use App\Http\Controllers\Api\Admin\AdminTherapistController;
use App\Http\Controllers\Api\Admin\AdminTherapistQuotaController;
use App\Http\Controllers\Api\Admin\AdminTherapistSubscriptionController;
use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\Admin\AdminWhatsAppMessagesController;
use App\Http\Controllers\Api\Admin\AdminWhishPayController;
use App\Http\Controllers\Api\Admin\ContactSubmissionUnviewedCountController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\LocaleController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\MeNotificationsController;
use App\Http\Controllers\Api\MePasswordController;
use App\Http\Controllers\Api\Patient\PatientBookingController;
use App\Http\Controllers\Api\Patient\PatientCaseController;
use App\Http\Controllers\Api\Patient\PatientExportsController;
use App\Http\Controllers\Api\Patient\PatientHomeController;
use App\Http\Controllers\Api\Patient\PatientProfileController;
use App\Http\Controllers\Api\Patient\PatientThemeController;
use App\Http\Controllers\Api\Patient\PatientTherapistController;
use App\Http\Controllers\Api\Physio\BriefUsageController;
use App\Http\Controllers\Api\Physio\DailyBriefingController;
use App\Http\Controllers\Api\Physio\GlobalPopupsController;
use App\Http\Controllers\Api\Physio\PanelThemeController;
use App\Http\Controllers\Api\Physio\PhysioAnalysisController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentDetailContextController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentsChainController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentStatusController;
use App\Http\Controllers\Api\Physio\PhysioAssignedTemplateController;
use App\Http\Controllers\Api\Physio\PhysioBookingProposalController;
use App\Http\Controllers\Api\Physio\PhysioBookingSettingsController;
use App\Http\Controllers\Api\Physio\PhysioBookingStrikesController;
use App\Http\Controllers\Api\Physio\PhysioCalendarController;
use App\Http\Controllers\Api\Physio\PhysioCaseBriefHistoryController;
use App\Http\Controllers\Api\Physio\PhysioCaseDetailController;
use App\Http\Controllers\Api\Physio\PhysioCaseDocumentsController;
use App\Http\Controllers\Api\Physio\PhysioCaseIcfController;
use App\Http\Controllers\Api\Physio\PhysioCaseIsncsciController;
use App\Http\Controllers\Api\Physio\PhysioCaseSessionController;
use App\Http\Controllers\Api\Physio\PhysioCaseSuggestionsController;
use App\Http\Controllers\Api\Physio\PhysioCaseTabsController;
use App\Http\Controllers\Api\Physio\PhysioCategorySettingsController;
use App\Http\Controllers\Api\Physio\PhysioDashboardController;
use App\Http\Controllers\Api\Physio\PhysioExerciseController;
use App\Http\Controllers\Api\Physio\PhysioExerciseSettingsController;
use App\Http\Controllers\Api\Physio\PhysioIncomeStatementController;
use App\Http\Controllers\Api\Physio\PhysioLibraryController;
use App\Http\Controllers\Api\Physio\PhysioLocationSettingsController;
use App\Http\Controllers\Api\Physio\PhysioMedicalHistoryController;
use App\Http\Controllers\Api\Physio\PhysioPatientGuardiansController;
use App\Http\Controllers\Api\Physio\PhysioPatientProfileController;
use App\Http\Controllers\Api\Physio\PhysioPatientsController;
use App\Http\Controllers\Api\Physio\PhysioPaymentReceiptController;
use App\Http\Controllers\Api\Physio\PhysioPracticeSettingsController;
use App\Http\Controllers\Api\Physio\PhysioProfileSettingsController;
use App\Http\Controllers\Api\Physio\PhysioRecentPatientsController;
use App\Http\Controllers\Api\Physio\PhysioRemindersController;
use App\Http\Controllers\Api\Physio\PhysioReminderSettingsController;
use App\Http\Controllers\Api\Physio\PhysioReportsAccessController;
use App\Http\Controllers\Api\Physio\PhysioSecuritySettingsController;
use App\Http\Controllers\Api\Physio\PhysioSettingsController;
use App\Http\Controllers\Api\Physio\PhysioSleepPatternController;
use App\Http\Controllers\Api\Physio\PhysioSubjectiveInfoController;
use App\Http\Controllers\Api\Physio\PhysioSubscriptionController;
use App\Http\Controllers\Api\Physio\PhysioTemplateController;
use App\Http\Controllers\Api\Physio\PhysioTemplateEditorController;
use App\Http\Controllers\Api\Physio\PhysioTemplateResponsesController;
use App\Http\Controllers\Api\Shared\ExportDownloadUrlController;
use App\Http\Controllers\Api\Shared\NotificationUnreadCountController;
use App\Http\Controllers\Api\Shared\ShellController;
use App\Http\Middleware\EnsureBookingEnabled;
use App\Http\Middleware\EnsureOnlineBookingNotPaused;
use App\Http\Middleware\EnsureOnlineBookingOnPlan;
use Illuminate\Support\Facades\Route;

/*
 * Shell endpoints every panel has (Phase 1.6): sidebar/header data, unread badge, export auto-download.
 * `panel` default tells ShellController which panel's navigation to read.
 */
$shellRoutes = static function (string $panel): void {
    Route::get('/shell', ShellController::class)->defaults('panel', $panel)->name('shell');
    Route::post('/notifications/{notification}/export-download', ExportDownloadUrlController::class)
        ->whereNumber('notification')
        ->name('notifications.export-download');
};

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () use ($shellRoutes): void {
    Route::get('/me', MeController::class)->name('api.me');
    Route::put('/me/password', MePasswordController::class)->name('api.me.password');
    Route::put('/locale', LocaleController::class)->name('api.locale');
    Route::get('/me/notifications', [MeNotificationsController::class, 'index'])->name('api.me.notifications.index');
    Route::post('/me/notifications/read', [MeNotificationsController::class, 'read'])->name('api.me.notifications.read');
    Route::post('/me/notifications/read-all', [MeNotificationsController::class, 'readAll'])->name('api.me.notifications.read-all');
    Route::delete('/me/notifications', [MeNotificationsController::class, 'destroy'])->name('api.me.notifications.destroy');
    Route::get('/me/notifications/{notification}', [MeNotificationsController::class, 'show'])->name('api.me.notifications.show');

    Route::prefix('admin')
        ->name('api.admin.')
        ->middleware(EnsureUserIsAdmin::class)
        ->group(function () use ($shellRoutes): void {
            Route::get('/notifications/unread-count', NotificationUnreadCountController::class)
                ->name('notifications.unread-count');

            $shellRoutes('admin');
            Route::get('/contact-submissions/unviewed-count', ContactSubmissionUnviewedCountController::class)
                ->name('contact-submissions.unviewed-count');
            Route::get('/dashboard', [DashboardController::class, 'show'])->name('dashboard');
            Route::post('/dashboard/online-accounts', [DashboardController::class, 'onlineAccounts'])
                ->name('dashboard.online-accounts');
            Route::get('/admins', [AdminUserController::class, 'index'])->name('admins.index');
            Route::post('/admins', [AdminUserController::class, 'store'])->name('admins.store');
            Route::put('/admins/{admin}', [AdminUserController::class, 'update'])->name('admins.update');
            Route::get('/notifications/broadcast', [AdminBroadcastController::class, 'meta'])->name('notifications.broadcast.meta');
            Route::get('/notifications/broadcast/users', [AdminBroadcastController::class, 'users'])->name('notifications.broadcast.users');
            Route::post('/notifications/broadcast/preview', [AdminBroadcastController::class, 'preview'])->name('notifications.broadcast.preview');
            Route::post('/notifications/broadcast', [AdminBroadcastController::class, 'store'])->name('notifications.broadcast.store');
            Route::get('/therapists/options', [AdminTherapistController::class, 'options'])->name('therapists.options');
            Route::get('/therapists', [AdminTherapistController::class, 'index'])->name('therapists.index');
            Route::post('/therapists', [AdminTherapistController::class, 'store'])->name('therapists.store');
            Route::get('/therapists/{therapist}', [AdminTherapistController::class, 'show'])->name('therapists.show');
            Route::put('/therapists/{therapist}', [AdminTherapistController::class, 'update'])->name('therapists.update');
            Route::patch('/therapists/{therapist}/active', [AdminTherapistController::class, 'active'])->name('therapists.active');
            Route::patch('/therapists/{therapist}/patient-identity-permission', [AdminTherapistController::class, 'patientIdentityPermission'])->name('therapists.patient-identity-permission');
            Route::delete('/therapists/{therapist}', [AdminTherapistController::class, 'destroy'])->name('therapists.destroy');
            Route::post('/therapists/{therapist}/activation', [AdminTherapistController::class, 'resend'])->name('therapists.activation');
            Route::post('/therapists/{therapist}/export', [AdminTherapistController::class, 'export'])->name('therapists.export.store');
            Route::get('/therapists/{therapist}/subscriptions', [AdminTherapistSubscriptionController::class, 'index'])->name('therapists.subscriptions.index');
            Route::post('/therapists/{therapist}/subscriptions', [AdminTherapistSubscriptionController::class, 'store'])->name('therapists.subscriptions.store');
            Route::post('/therapists/{therapist}/subscription-days', [AdminTherapistSubscriptionController::class, 'days'])->name('therapists.subscription-days');
            Route::post('/therapists/{therapist}/referral-gift', [AdminTherapistSubscriptionController::class, 'referral'])->name('therapists.referral-gift');
            Route::get('/therapists/{therapist}/quota', [AdminTherapistQuotaController::class, 'index'])->name('therapists.quota.index');
            Route::post('/therapists/{therapist}/quota', [AdminTherapistQuotaController::class, 'store'])->name('therapists.quota.store');
            Route::delete('/therapists/{therapist}/quota/{limit}', [AdminTherapistQuotaController::class, 'destroy'])->name('therapists.quota.destroy');
            Route::get('/therapists/{therapist}/activity', [AdminTherapistActivityController::class, 'show'])->name('therapists.activity');
            Route::get('/patients/therapists', [AdminPatientController::class, 'therapists'])->name('patients.therapists');
            Route::post('/patients/search', [AdminPatientController::class, 'search'])->name('patients.search');
            Route::get('/patients', [AdminPatientController::class, 'index'])->name('patients.index');
            Route::post('/patients', [AdminPatientController::class, 'store'])->name('patients.store');
            Route::get('/patients/{patient}/deletion', [AdminPatientController::class, 'deletion'])->name('patients.deletion');
            Route::post('/patients/{patient}/unlink', [AdminPatientController::class, 'unlink'])->name('patients.unlink');
            Route::post('/patients/{patient}/activation', [AdminPatientController::class, 'activation'])->name('patients.activation');
            Route::post('/patients/{patient}/booking-code', [AdminPatientController::class, 'regenerateBookingCode'])->name('patients.booking-code.regenerate');
            Route::patch('/patients/{patient}/active', [AdminPatientController::class, 'active'])->name('patients.active');
            Route::put('/patients/{patient}/guardians/{guardian}', [AdminPatientController::class, 'updateGuardian'])->name('patients.guardians.update');
            Route::delete('/patients/{patient}/guardians/{guardian}', [AdminPatientController::class, 'destroyGuardian'])->name('patients.guardians.destroy');
            Route::get('/patients/{patient}', [AdminPatientController::class, 'show'])->name('patients.show');
            Route::put('/patients/{patient}', [AdminPatientController::class, 'update'])->name('patients.update');
            Route::delete('/patients/{patient}', [AdminPatientController::class, 'destroy'])->name('patients.destroy');
            Route::get('/assessment-dictionary/categories', [AdminAssessmentDictionaryController::class, 'categories'])->name('assessment-dictionary.categories.index');
            Route::post('/assessment-dictionary/categories', [AdminAssessmentDictionaryController::class, 'storeCategory'])->name('assessment-dictionary.categories.store');
            Route::post('/assessment-dictionary/categories/reorder', [AdminAssessmentDictionaryController::class, 'reorderCategories'])->name('assessment-dictionary.categories.reorder');
            Route::get('/assessment-dictionary/categories/{category}/files', [AdminAssessmentDictionaryController::class, 'categoryFiles'])->name('assessment-dictionary.categories.files');
            Route::put('/assessment-dictionary/categories/{category}', [AdminAssessmentDictionaryController::class, 'updateCategory'])->name('assessment-dictionary.categories.update');
            Route::delete('/assessment-dictionary/categories/{category}', [AdminAssessmentDictionaryController::class, 'destroyCategory'])->name('assessment-dictionary.categories.destroy');
            Route::get('/assessment-dictionary/files', [AdminAssessmentDictionaryController::class, 'files'])->name('assessment-dictionary.files.index');
            Route::post('/assessment-dictionary/files', [AdminAssessmentDictionaryController::class, 'storeFile'])->name('assessment-dictionary.files.store');
            Route::get('/assessment-dictionary/files/{file}/url', [AdminAssessmentDictionaryController::class, 'fileUrl'])->name('assessment-dictionary.files.url');
            // POST as well as PUT: a replacement document goes up as multipart, which PHP parses on POST only.
            Route::match(['put', 'post'], '/assessment-dictionary/files/{file}', [AdminAssessmentDictionaryController::class, 'updateFile'])->name('assessment-dictionary.files.update');
            Route::delete('/assessment-dictionary/files/{file}', [AdminAssessmentDictionaryController::class, 'destroyFile'])->name('assessment-dictionary.files.destroy');
            Route::get('/exercises/options', [AdminExerciseController::class, 'options'])->name('exercises.options');
            Route::get('/exercises', [AdminExerciseController::class, 'index'])->name('exercises.index');
            Route::post('/exercises', [AdminExerciseController::class, 'store'])->name('exercises.store');
            Route::get('/exercise-library-import', [AdminExerciseLibraryImportController::class, 'show'])->name('exercises.import.show');
            Route::post('/exercise-library-import', [AdminExerciseLibraryImportController::class, 'import'])->name('exercises.import.store');
            Route::post('/exercise-library-import/backfill', [AdminExerciseLibraryImportController::class, 'backfill'])->name('exercises.import.backfill');
            Route::get('/exercise-library-import/wipe-preview', [AdminExerciseLibraryImportController::class, 'wipePreview'])->name('exercises.import.wipe-preview');
            Route::post('/exercise-library-import/wipe', [AdminExerciseLibraryImportController::class, 'wipe'])->name('exercises.import.wipe');
            Route::delete('/exercise-library-import/exercises', [AdminExerciseLibraryImportController::class, 'destroy'])->name('exercises.import.destroy');
            Route::get('/exercises/{exercise}/usage', [AdminExerciseController::class, 'usage'])->name('exercises.usage');
            Route::post('/exercises/{exercise}/documents', [AdminExerciseController::class, 'storeDocument'])->name('exercises.documents.store');
            Route::delete('/exercises/{exercise}/documents/{document}', [AdminExerciseController::class, 'destroyDocument'])->name('exercises.documents.destroy');
            Route::get('/exercises/{exercise}', [AdminExerciseController::class, 'show'])->name('exercises.show');
            Route::put('/exercises/{exercise}', [AdminExerciseController::class, 'update'])->name('exercises.update');
            Route::delete('/exercises/{exercise}', [AdminExerciseController::class, 'destroy'])->name('exercises.destroy');
            Route::get('/templates', [AdminTemplateController::class, 'index'])->name('templates.index');
            Route::get('/templates/options', [AdminTemplateController::class, 'options'])->name('templates.options');
            Route::post('/templates', [AdminTemplateController::class, 'store'])->name('templates.store');
            Route::put('/templates/{template}', [AdminTemplateController::class, 'update'])->name('templates.update');
            Route::get('/subscription-plans/preview', [AdminSubscriptionPlanController::class, 'preview'])->name('subscription-plans.preview');
            Route::get('/subscription-plans', [AdminSubscriptionPlanController::class, 'index'])->name('subscription-plans.index');
            Route::post('/subscription-plans', [AdminSubscriptionPlanController::class, 'store'])->name('subscription-plans.store');
            Route::put('/subscription-plans/addons/{addon}', [AdminSubscriptionPlanController::class, 'updateAddon'])->name('subscription-plans.addons.update');
            Route::get('/subscription-plans/{plan}/details', [AdminPlanDetailsController::class, 'show'])->name('subscription-plans.details');
            Route::delete('/subscription-plans/{plan}', [AdminPlanDetailsController::class, 'destroy'])->name('subscription-plans.destroy');
            Route::post('/subscription-plans/{plan}/discounts', [AdminPlanDetailsController::class, 'storeDiscount'])->name('subscription-plans.discounts.store');
            Route::patch('/subscription-plans/{plan}/discounts/{discount}', [AdminPlanDetailsController::class, 'updateDiscount'])->name('subscription-plans.discounts.update');
            Route::put('/subscription-plans/{plan}', [AdminSubscriptionPlanController::class, 'update'])->name('subscription-plans.update');
            Route::get('/billing', [AdminBillingController::class, 'index'])->name('billing.index');
            Route::put('/billing/payments/{payment}', [AdminBillingController::class, 'updateAmount'])->name('billing.payments.update');
            Route::get('/whish-pay', [AdminWhishPayController::class, 'show'])->name('whish-pay.show');
            Route::post('/whish-pay/test-checkout', [AdminWhishPayController::class, 'testCheckout'])->name('whish-pay.test-checkout');
            Route::post('/whish-pay/intents/{externalId}/refresh', [AdminWhishPayController::class, 'refresh'])
                ->where('externalId', '[A-Za-z0-9_\-]{1,64}')
                ->name('whish-pay.refresh');
            Route::post('/whish-pay/intents/{externalId}/apply', [AdminWhishPayController::class, 'apply'])
                ->where('externalId', '[A-Za-z0-9_\-]{1,64}')
                ->name('whish-pay.apply');
            Route::get('/company-expenses', [AdminCompanyExpenseController::class, 'index'])->name('company-expenses.index');
            Route::post('/company-expenses', [AdminCompanyExpenseController::class, 'store'])->name('company-expenses.store');
            Route::put('/company-expenses/{expense}', [AdminCompanyExpenseController::class, 'update'])->name('company-expenses.update');
            Route::delete('/company-expenses/{expense}', [AdminCompanyExpenseController::class, 'destroy'])->name('company-expenses.destroy');
            Route::post('/company-expenses/categories', [AdminCompanyExpenseController::class, 'storeCategory'])->name('company-expenses.categories.store');
            Route::put('/company-expenses/categories/{category}', [AdminCompanyExpenseController::class, 'updateCategory'])->name('company-expenses.categories.update');
            Route::post('/company-expenses/categories/{category}/deactivate', [AdminCompanyExpenseController::class, 'deactivateCategory'])->name('company-expenses.categories.deactivate');
            Route::get('/analytics', [AdminAnalyticsController::class, 'show'])->name('analytics.show');
            Route::get('/analytics/therapists', [AdminAnalyticsController::class, 'suggestTherapists'])->name('analytics.therapists');
            Route::get('/analytics/sections/{section}', [AdminAnalyticsController::class, 'section'])
                ->whereIn('section', AdminAnalyticsService::SECTIONS)
                ->name('analytics.section');
            Route::get('/ai-usage', [AdminAiUsageController::class, 'index'])->name('ai-usage.index');
            Route::get('/ai-brief-limits', [AdminCaseBriefLimitController::class, 'index'])->name('ai-brief-limits.index');
            Route::post('/ai-brief-limits', [AdminCaseBriefLimitController::class, 'store'])->name('ai-brief-limits.store');
            Route::put('/ai-brief-limits/{limit}', [AdminCaseBriefLimitController::class, 'update'])->name('ai-brief-limits.update');
            Route::post('/ai-brief-limits/{limit}/toggle', [AdminCaseBriefLimitController::class, 'toggle'])->name('ai-brief-limits.toggle');
            Route::get('/leads', [AdminLeadController::class, 'index'])->name('leads.index');
            Route::post('/leads', [AdminLeadController::class, 'store'])->name('leads.store');
            Route::post('/leads/bulk-update', [AdminLeadController::class, 'bulkUpdate'])->name('leads.bulk-update');
            Route::post('/leads/bulk-delete', [AdminLeadController::class, 'bulkDestroy'])->name('leads.bulk-delete');
            Route::post('/leads/export', [AdminLeadController::class, 'export'])->name('leads.export');
            Route::post('/leads/import/preview', [AdminLeadController::class, 'importPreview'])->name('leads.import.preview');
            Route::post('/leads/import/confirm', [AdminLeadController::class, 'importConfirm'])->name('leads.import.confirm');
            Route::put('/leads/{lead}', [AdminLeadController::class, 'update'])->name('leads.update');
            Route::patch('/leads/{lead}/status', [AdminLeadController::class, 'status'])->name('leads.status');
            Route::patch('/leads/{lead}/follow-up', [AdminLeadController::class, 'followUp'])->name('leads.follow-up');
            Route::delete('/leads/{lead}', [AdminLeadController::class, 'destroy'])->name('leads.destroy');
            Route::get('/contact-submissions', [AdminContactSubmissionController::class, 'index'])->name('contact-submissions.index');
            Route::get('/contact-submissions/{submission}', [AdminContactSubmissionController::class, 'show'])->name('contact-submissions.show');
            Route::delete('/contact-submissions/{submission}', [AdminContactSubmissionController::class, 'destroy'])->name('contact-submissions.destroy');
            Route::get('/storage', [AdminStorageController::class, 'index'])->name('storage.index');
            Route::get('/system-activity', [AdminSystemActivityController::class, 'index'])->name('system-activity.index');
            Route::get('/blocked-numbers', [AdminBookingBlockedNumbersController::class, 'index'])->name('blocked-numbers.index');
            Route::post('/blocked-numbers', [AdminBookingBlockedNumbersController::class, 'store'])->name('blocked-numbers.store');
            Route::delete('/blocked-numbers/{number}', [AdminBookingBlockedNumbersController::class, 'destroy'])->name('blocked-numbers.destroy');
            Route::get('/whatsapp-messages', [AdminWhatsAppMessagesController::class, 'index'])->name('whatsapp-messages.index');
            Route::get('/whatsapp-messages/{message}', [AdminWhatsAppMessagesController::class, 'show'])->name('whatsapp-messages.show');
            Route::get('/system-errors', [AdminSystemErrorController::class, 'index'])->name('system-errors.index');
            Route::post('/system-errors/clear', [AdminSystemErrorController::class, 'clear'])->name('system-errors.clear');
            Route::delete('/system-errors/{error}', [AdminSystemErrorController::class, 'destroy'])->name('system-errors.destroy');
            Route::get('/settings', [AdminSystemSettingsController::class, 'show'])->name('settings.show');
            Route::put('/settings/general', [AdminSystemSettingsController::class, 'updateGeneral'])->name('settings.general');
            Route::put('/settings/notifications', [AdminSystemSettingsController::class, 'updateNotifications'])->name('settings.notifications');
            Route::put('/settings/profile', [AdminSystemSettingsController::class, 'updateProfile'])->name('settings.profile');
            Route::put('/settings/activation-limits', [AdminSystemSettingsController::class, 'updateActivationLimits'])->name('settings.activation-limits');
            Route::put('/settings/theme', [AdminSystemSettingsController::class, 'updateTheme'])->name('settings.theme');
            Route::put('/settings/password', [AdminSystemSettingsController::class, 'updatePassword'])->name('settings.password');
            Route::post('/settings/database-backup', [AdminSystemSettingsController::class, 'downloadDatabaseBackup'])->middleware('throttle:5,15,database-backup')->name('settings.database-backup');
            Route::get('/seeds', [AdminSeedsController::class, 'index'])->name('seeds.index');
            Route::post('/seeds', [AdminSeedsController::class, 'store'])->name('seeds.store');
            Route::get('/blog-categories', [AdminBlogCategoryController::class, 'index'])->name('blog-categories.index');
            Route::post('/blog-categories/reorder', [AdminBlogCategoryController::class, 'reorder'])->name('blog-categories.reorder');
            Route::post('/blog-categories', [AdminBlogCategoryController::class, 'store'])->name('blog-categories.store');
            Route::get('/blog-categories/{category}', [AdminBlogCategoryController::class, 'show'])->name('blog-categories.show');
            Route::put('/blog-categories/{category}', [AdminBlogCategoryController::class, 'update'])->name('blog-categories.update');
            Route::patch('/blog-categories/{category}/active', [AdminBlogCategoryController::class, 'updateActive'])->name('blog-categories.active');
            Route::delete('/blog-categories/{category}', [AdminBlogCategoryController::class, 'destroy'])->name('blog-categories.destroy');
            Route::get('/blog-posts', [AdminBlogPostController::class, 'index'])->name('blog-posts.index');
            Route::post('/blog-posts/import', [AdminBlogPostController::class, 'import'])->name('blog-posts.import');
            Route::post('/blog-posts', [AdminBlogPostController::class, 'store'])->name('blog-posts.store');
            Route::get('/blog-posts/{post}', [AdminBlogPostController::class, 'show'])->name('blog-posts.show');
            Route::match(['put', 'post'], '/blog-posts/{post}', [AdminBlogPostController::class, 'update'])->name('blog-posts.update');
            Route::post('/blog-posts/{post}/unpublish', [AdminBlogPostController::class, 'unpublish'])->name('blog-posts.unpublish');
            Route::delete('/blog-posts/{post}', [AdminBlogPostController::class, 'destroy'])->name('blog-posts.destroy');
            Route::post('/blog-posts/{post}/restore', [AdminBlogPostController::class, 'restore'])->name('blog-posts.restore');
            Route::get('/blog-authors', [AdminBlogAuthorController::class, 'index'])->name('blog-authors.index');
            Route::post('/blog-authors', [AdminBlogAuthorController::class, 'store'])->name('blog-authors.store');
            Route::get('/blog-authors/{author}', [AdminBlogAuthorController::class, 'show'])->name('blog-authors.show');
            Route::match(['put', 'post'], '/blog-authors/{author}', [AdminBlogAuthorController::class, 'update'])->name('blog-authors.update');
            Route::patch('/blog-authors/{author}/active', [AdminBlogAuthorController::class, 'updateActive'])->name('blog-authors.active');
            Route::delete('/blog-authors/{author}', [AdminBlogAuthorController::class, 'destroy'])->name('blog-authors.destroy');
        });

    Route::prefix('physio')
        ->name('api.physio.')
        ->middleware(EnsureUserIsPhysioTherapist::class)
        ->group(function () use ($shellRoutes): void {
            Route::get('/notifications/unread-count', NotificationUnreadCountController::class)
                ->name('notifications.unread-count');

            $shellRoutes('physio');
            Route::put('/panel-theme', PanelThemeController::class)->name('panel-theme');
            Route::get('/case-tabs', [PhysioCaseTabsController::class, 'show'])->name('case-tabs.show');
            Route::put('/case-tabs', [PhysioCaseTabsController::class, 'update'])->name('case-tabs.update');
            Route::get('/brief-usage', BriefUsageController::class)->name('brief-usage');
            Route::get('/popups', [GlobalPopupsController::class, 'show'])->name('popups');
            Route::post('/popups/referral-gift/dismiss', [GlobalPopupsController::class, 'dismissReferralGift'])
                ->name('popups.referral-gift.dismiss');
            Route::post('/popups/expiry-notice/dismiss', [GlobalPopupsController::class, 'dismissExpiryNotice'])
                ->name('popups.expiry-notice.dismiss');
            Route::post('/daily-briefing', DailyBriefingController::class)->name('daily-briefing');
            Route::get('/subscription', [PhysioSubscriptionController::class, 'show'])->name('subscription.show');
            Route::get('/subscription/history', [PhysioSubscriptionController::class, 'history'])->name('subscription.history');
            Route::get('/subscription/payments/{payment}/receipt', PhysioPaymentReceiptController::class)->name('subscription.receipt');
            Route::post('/subscription', [PhysioSubscriptionController::class, 'store'])->middleware('throttle:10,1,subscription-checkout')->name('subscription.store');
            Route::post('/subscription/cancel', [PhysioSubscriptionController::class, 'cancel'])->name('subscription.cancel');
            Route::get('/settings', [PhysioSettingsController::class, 'show'])->name('settings.show');
            Route::put('/settings/profile', [PhysioProfileSettingsController::class, 'update'])->name('settings.profile');
            Route::post('/settings/photo', [PhysioProfileSettingsController::class, 'updatePhoto'])->name('settings.photo');
            Route::delete('/settings/photo', [PhysioProfileSettingsController::class, 'destroyPhoto'])->name('settings.photo.delete');
            Route::put('/settings/currency', [PhysioPracticeSettingsController::class, 'updateCurrency'])->name('settings.currency');
            Route::put('/settings/timezone', [PhysioPracticeSettingsController::class, 'updateTimezone'])->name('settings.timezone');
            Route::put('/settings/password', [PhysioSecuritySettingsController::class, 'updatePassword'])->name('settings.password');
            Route::post('/settings/devices/{device}/revoke', [PhysioSecuritySettingsController::class, 'revokeDevice'])->name('settings.devices.revoke');
            Route::post('/settings/locations', [PhysioLocationSettingsController::class, 'store'])->name('settings.locations.store');
            Route::put('/settings/locations/{location}', [PhysioLocationSettingsController::class, 'update'])->name('settings.locations.update');
            Route::delete('/settings/locations/{location}', [PhysioLocationSettingsController::class, 'destroy'])->name('settings.locations.destroy');
            Route::post('/settings/locations/{location}/default', [PhysioLocationSettingsController::class, 'makeDefault'])->name('settings.locations.default');
            Route::post('/settings/locations/pin', [PhysioLocationSettingsController::class, 'pin'])->name('settings.locations.pin');
            Route::put('/settings/library', [PhysioExerciseSettingsController::class, 'updateLibrary'])->name('settings.library');
            Route::get('/settings/categories', [PhysioCategorySettingsController::class, 'index'])->name('settings.categories');
            Route::post('/settings/categories', [PhysioCategorySettingsController::class, 'store'])->name('settings.categories.store');
            Route::put('/settings/categories/{category}', [PhysioCategorySettingsController::class, 'update'])->name('settings.categories.update');
            Route::delete('/settings/categories/{category}', [PhysioCategorySettingsController::class, 'destroy'])->name('settings.categories.destroy');
            Route::put('/settings/reminders', [PhysioReminderSettingsController::class, 'update'])->name('settings.reminders');
            Route::middleware([EnsureBookingEnabled::class, EnsureOnlineBookingNotPaused::class, EnsureOnlineBookingOnPlan::class])->group(function (): void {
                Route::get('/settings/booking', [PhysioBookingSettingsController::class, 'show'])->name('settings.booking');
                Route::put('/settings/booking', [PhysioBookingSettingsController::class, 'update'])->name('settings.booking.update');
                Route::post('/settings/booking/blocks', [PhysioBookingSettingsController::class, 'storeBlock'])->name('settings.booking.blocks.store');
                Route::post('/settings/booking/blocks/preview', [PhysioBookingSettingsController::class, 'previewBlock'])->name('settings.booking.blocks.preview');
                Route::post('/settings/booking/blocks/reject-all', [PhysioBookingSettingsController::class, 'storeBlockAndReject'])->name('settings.booking.blocks.reject-all');
                Route::delete('/settings/booking/blocks/{block}', [PhysioBookingSettingsController::class, 'destroyBlock'])->name('settings.booking.blocks.destroy');
                Route::get('/settings/booking/qr', [PhysioBookingSettingsController::class, 'qr'])->name('settings.booking.qr');
            });
            Route::get('/library', [PhysioLibraryController::class, 'index'])->name('library.index');
            Route::get('/library/files', [PhysioLibraryController::class, 'files'])->name('library.files');
            Route::get('/library/files/{file}/url', [PhysioLibraryController::class, 'url'])->name('library.files.url');
            Route::get('/exercises', [PhysioExerciseController::class, 'index'])->name('exercises.index');
            Route::post('/exercises', [PhysioExerciseController::class, 'store'])->name('exercises.store');
            Route::post('/exercises/active', [PhysioExerciseController::class, 'activeMany'])->name('exercises.active-many');
            Route::post('/exercises/active/preview', [PhysioExerciseController::class, 'previewActive'])->name('exercises.active-preview');
            Route::post('/exercises/active/filter', [PhysioExerciseController::class, 'activeForFilter'])->name('exercises.active-filter');
            Route::get('/exercises/{exercise}', [PhysioExerciseController::class, 'show'])->name('exercises.show');
            Route::put('/exercises/{exercise}', [PhysioExerciseController::class, 'update'])->name('exercises.update');
            Route::delete('/exercises/{exercise}', [PhysioExerciseController::class, 'destroy'])->name('exercises.destroy');
            Route::post('/exercises/{exercise}/pin', [PhysioExerciseController::class, 'pin'])->name('exercises.pin');
            Route::post('/exercises/{exercise}/active', [PhysioExerciseController::class, 'active'])->name('exercises.active');
            Route::post('/exercises/{exercise}/documents', [PhysioExerciseController::class, 'storeDocument'])->name('exercises.documents.store');
            Route::delete('/exercises/{exercise}/documents/{document}', [PhysioExerciseController::class, 'destroyDocument'])->name('exercises.documents.destroy');
            Route::get('/exercises/{exercise}/usage', [PhysioExerciseController::class, 'usage'])->name('exercises.usage');
            Route::get('/templates', [PhysioTemplateController::class, 'index'])->name('templates.index');
            Route::get('/templates/editor', [PhysioTemplateEditorController::class, 'show'])->name('templates.editor.show');
            Route::get('/templates/{template}/responses', [PhysioTemplateResponsesController::class, 'overview'])->name('templates.responses.overview');
            Route::get('/templates/{template}/responses/{entry}', [PhysioTemplateResponsesController::class, 'show'])->name('templates.responses.show');
            Route::post('/templates/editor', [PhysioTemplateEditorController::class, 'store'])->name('templates.editor.store');
            Route::post('/templates/editor/preview', [PhysioTemplateEditorController::class, 'preview'])->name('templates.editor.preview');
            Route::post('/templates/{template}/action', [PhysioTemplateController::class, 'action'])->name('templates.action');
            Route::get('/patients', [PhysioPatientsController::class, 'index'])->name('patients.index');
            Route::get('/recent-patients', [PhysioRecentPatientsController::class, 'index'])->name('recent-patients.index');
            Route::post('/patients/search', [PhysioPatientsController::class, 'searchPatients'])->name('patients.search');
            Route::post('/patients/pins', [PhysioPatientsController::class, 'reorderPins'])->name('patients.pins');
            Route::post('/patients', [PhysioPatientsController::class, 'store'])->name('patients.store');
            Route::post('/patients/link', [PhysioPatientsController::class, 'link'])->name('patients.link');
            Route::post('/patients/{patient}/pin', [PhysioPatientsController::class, 'togglePin'])->name('patients.pin');
            Route::get('/patients/{patient}/profile', [PhysioPatientProfileController::class, 'show'])->name('patients.profile.show');
            Route::get('/patients/{patient}/guardians', [PhysioPatientGuardiansController::class, 'index'])->name('patients.guardians.index');
            Route::post('/patients/{patient}/guardians', [PhysioPatientGuardiansController::class, 'store'])->name('patients.guardians.store');
            Route::put('/patients/{patient}/guardians/{guardian}', [PhysioPatientGuardiansController::class, 'update'])->name('patients.guardians.update');
            Route::delete('/patients/{patient}/guardians/{guardian}', [PhysioPatientGuardiansController::class, 'destroy'])->name('patients.guardians.destroy');
            Route::put('/patients/{patient}/practice-setting', [PhysioPatientProfileController::class, 'updatePracticeSetting'])->name('patients.practice-setting');
            Route::put('/patients/{patient}/reminders', [PhysioPatientProfileController::class, 'updateReminders'])->name('patients.reminders');
            Route::post('/patients/{patient}/unlink', [PhysioPatientProfileController::class, 'destroy'])->name('patients.unlink');
            Route::post('/patients/{patient}/activation', [PhysioPatientProfileController::class, 'sendActivation'])->name('patients.activation');
            Route::post('/patients/{patient}/cases', [PhysioPatientProfileController::class, 'storeCase'])->name('patients.cases.store');
            Route::put('/patients/{patient}/cases/{case}', [PhysioPatientProfileController::class, 'updateCase'])->name('patients.cases.update');
            Route::get('/patients/{patient}/documents', [PhysioPatientProfileController::class, 'documents'])->name('patients.documents.index');
            Route::post('/patients/{patient}/documents', [PhysioPatientProfileController::class, 'storeDocument'])->name('patients.documents.store');
            Route::get('/patients/{patient}/documents/{kind}/{document}/url', [PhysioPatientProfileController::class, 'documentUrl'])->name('patients.documents.url');
            Route::delete('/patients/{patient}/documents/{kind}/{document}', [PhysioPatientProfileController::class, 'destroyDocument'])->name('patients.documents.destroy');
            Route::get('/patients/{patient}/subjective', [PhysioSubjectiveInfoController::class, 'show'])->name('patients.subjective.show');
            Route::put('/patients/{patient}/subjective/overview', [PhysioSubjectiveInfoController::class, 'updateOverview'])->name('patients.subjective.overview');
            Route::put('/patients/{patient}/subjective/clinical', [PhysioSubjectiveInfoController::class, 'updateClinical'])->name('patients.subjective.clinical');
            Route::get('/patients/{patient}/medical-history', [PhysioMedicalHistoryController::class, 'show'])->name('patients.medical-history.show');
            Route::post('/patients/{patient}/medical-history/chronic', [PhysioMedicalHistoryController::class, 'storeChronic'])->name('patients.medical-history.chronic.store');
            Route::put('/patients/{patient}/medical-history/chronic/{entry}', [PhysioMedicalHistoryController::class, 'updateChronic'])->name('patients.medical-history.chronic.update');
            Route::delete('/patients/{patient}/medical-history/chronic/{entry}', [PhysioMedicalHistoryController::class, 'destroyChronic'])->name('patients.medical-history.chronic.destroy');
            Route::post('/patients/{patient}/medical-history/allergy', [PhysioMedicalHistoryController::class, 'storeAllergy'])->name('patients.medical-history.allergy.store');
            Route::put('/patients/{patient}/medical-history/allergy/{entry}', [PhysioMedicalHistoryController::class, 'updateAllergy'])->name('patients.medical-history.allergy.update');
            Route::delete('/patients/{patient}/medical-history/allergy/{entry}', [PhysioMedicalHistoryController::class, 'destroyAllergy'])->name('patients.medical-history.allergy.destroy');
            Route::post('/patients/{patient}/medical-history/rehab', [PhysioMedicalHistoryController::class, 'storeRehab'])->name('patients.medical-history.rehab.store');
            Route::put('/patients/{patient}/medical-history/rehab/{entry}', [PhysioMedicalHistoryController::class, 'updateRehab'])->name('patients.medical-history.rehab.update');
            Route::delete('/patients/{patient}/medical-history/rehab/{entry}', [PhysioMedicalHistoryController::class, 'destroyRehab'])->name('patients.medical-history.rehab.destroy');
            Route::post('/patients/{patient}/medical-history/surgical', [PhysioMedicalHistoryController::class, 'storeSurgical'])->name('patients.medical-history.surgical.store');
            Route::put('/patients/{patient}/medical-history/surgical/{entry}', [PhysioMedicalHistoryController::class, 'updateSurgical'])->name('patients.medical-history.surgical.update');
            Route::delete('/patients/{patient}/medical-history/surgical/{entry}', [PhysioMedicalHistoryController::class, 'destroySurgical'])->name('patients.medical-history.surgical.destroy');
            Route::post('/patients/{patient}/medical-history/medications', [PhysioMedicalHistoryController::class, 'storeMedication'])->name('patients.medical-history.medications.store');
            Route::put('/patients/{patient}/medical-history/medications/{entry}', [PhysioMedicalHistoryController::class, 'updateMedication'])->name('patients.medical-history.medications.update');
            Route::delete('/patients/{patient}/medical-history/medications/{entry}', [PhysioMedicalHistoryController::class, 'destroyMedication'])->name('patients.medical-history.medications.destroy');
            Route::post('/patients/{patient}/medical-history/documents', [PhysioMedicalHistoryController::class, 'storeDocument'])->name('patients.medical-history.documents.store');
            Route::put('/patients/{patient}/medical-history/documents/{document}', [PhysioMedicalHistoryController::class, 'updateDocument'])->name('patients.medical-history.documents.update');
            Route::delete('/patients/{patient}/medical-history/documents/{document}', [PhysioMedicalHistoryController::class, 'destroyDocument'])->name('patients.medical-history.documents.destroy');
            Route::get('/patients/{patient}/medical-history/documents/{document}/url', [PhysioMedicalHistoryController::class, 'documentUrl'])->name('patients.medical-history.documents.url');
            Route::get('/patients/{patient}/cases/{case}', [PhysioCaseDetailController::class, 'show'])->name('patients.cases.show');
            Route::get('/patients/{patient}/cases/{case}/progress', [PhysioCaseDetailController::class, 'progress'])->name('patients.cases.progress');
            Route::put('/patients/{patient}/cases/{case}/info', [PhysioCaseDetailController::class, 'updateInfo'])->name('patients.cases.info');
            Route::put('/patients/{patient}/cases/{case}/notes', [PhysioCaseDetailController::class, 'updateNotes'])->name('patients.cases.notes');
            Route::put('/patients/{patient}/cases/{case}/referral', [PhysioCaseDetailController::class, 'updateReferral'])->name('patients.cases.referral');
            Route::put('/patients/{patient}/cases/{case}/activities', [PhysioCaseDetailController::class, 'updateActivities'])->name('patients.cases.activities');
            Route::put('/patients/{patient}/cases/{case}/discharge', [PhysioCaseDetailController::class, 'updateDischarge'])->name('patients.cases.discharge');
            Route::post('/patients/{patient}/cases/{case}/close', [PhysioCaseDetailController::class, 'close'])->name('patients.cases.close');
            Route::post('/patients/{patient}/cases/{case}/reopen', [PhysioCaseDetailController::class, 'reopen'])->name('patients.cases.reopen');
            Route::delete('/patients/{patient}/cases/{case}', [PhysioCaseDetailController::class, 'destroy'])->name('patients.cases.destroy');
            Route::put('/patients/{patient}/cases/{case}/pain-map', [PhysioCaseDetailController::class, 'savePainMap'])->name('patients.cases.pain-map');
            Route::post('/patients/{patient}/cases/{case}/templates', [PhysioCaseDetailController::class, 'assignTemplate'])->name('patients.cases.templates');
            Route::get('/patients/{patient}/cases/{case}/templates/{entry}', [PhysioAssignedTemplateController::class, 'showForCase'])->name('patients.cases.templates.show');
            Route::put('/patients/{patient}/cases/{case}/templates/{entry}', [PhysioAssignedTemplateController::class, 'fillForCase'])->name('patients.cases.templates.fill');
            Route::delete('/patients/{patient}/cases/{case}/templates/{entry}', [PhysioAssignedTemplateController::class, 'destroyForCase'])->name('patients.cases.templates.destroy');
            Route::get('/patients/{patient}/cases/{case}/brief', [PhysioCaseDetailController::class, 'brief'])->name('patients.cases.brief');
            Route::get('/patients/{patient}/cases/{case}/brief/diff', [PhysioCaseBriefHistoryController::class, 'diff'])->name('patients.cases.brief.diff');
            Route::get('/patients/{patient}/cases/{case}/brief/history/{brief}', [PhysioCaseBriefHistoryController::class, 'show'])->name('patients.cases.brief.history.show');
            Route::delete('/patients/{patient}/cases/{case}/brief/history/{brief}', [PhysioCaseBriefHistoryController::class, 'destroy'])->name('patients.cases.brief.history.destroy');
            Route::post('/patients/{patient}/cases/{case}/brief', [PhysioCaseDetailController::class, 'startBrief'])->name('patients.cases.brief.start');
            Route::post('/patients/{patient}/cases/{case}/sessions', [PhysioCaseSessionController::class, 'store'])->name('patients.cases.sessions.store');
            Route::get('/patients/{patient}/cases/{case}/sessions/{session}', [PhysioCaseSessionController::class, 'show'])->name('patients.cases.sessions.show');
            Route::put('/patients/{patient}/cases/{case}/sessions/{session}', [PhysioCaseSessionController::class, 'update'])->name('patients.cases.sessions.update');
            Route::delete('/patients/{patient}/cases/{case}/sessions/{session}', [PhysioCaseSessionController::class, 'destroy'])->name('patients.cases.sessions.destroy');
            Route::put('/patients/{patient}/cases/{case}/sessions/{session}/treatment', [PhysioCaseSessionController::class, 'saveTreatment'])->name('patients.cases.sessions.treatment');
            Route::put('/patients/{patient}/cases/{case}/sessions/{session}/notes', [PhysioCaseSessionController::class, 'saveNotes'])->name('patients.cases.sessions.notes');
            Route::post('/patients/{patient}/cases/{case}/sessions/{session}/exercises', [PhysioCaseSessionController::class, 'storeExercise'])->name('patients.cases.sessions.exercises');
            Route::put('/patients/{patient}/cases/{case}/sessions/{session}/exercises/{exercise}', [PhysioCaseSessionController::class, 'updateExercise'])->name('patients.cases.sessions.exercises.update');
            Route::delete('/patients/{patient}/cases/{case}/sessions/{session}/exercises/{exercise}', [PhysioCaseSessionController::class, 'destroyExercise'])->name('patients.cases.sessions.exercises.destroy');
            Route::post('/patients/{patient}/cases/{case}/sessions/{session}/payment', [PhysioCaseSessionController::class, 'storePayment'])->name('patients.cases.sessions.payment');
            Route::post('/patients/{patient}/cases/{case}/sessions/{session}/templates', [PhysioCaseSessionController::class, 'assignTemplate'])->name('patients.cases.sessions.templates');
            Route::get('/patients/{patient}/cases/{case}/sessions/{session}/templates/{entry}', [PhysioAssignedTemplateController::class, 'showForSession'])->name('patients.cases.sessions.templates.show');
            Route::put('/patients/{patient}/cases/{case}/sessions/{session}/templates/{entry}', [PhysioAssignedTemplateController::class, 'fillForSession'])->name('patients.cases.sessions.templates.fill');
            Route::delete('/patients/{patient}/cases/{case}/sessions/{session}/templates/{entry}', [PhysioAssignedTemplateController::class, 'destroyForSession'])->name('patients.cases.sessions.templates.destroy');
            Route::get('/patients/{patient}/cases/{case}/documents', [PhysioCaseDocumentsController::class, 'show'])->name('patients.cases.documents.show');
            Route::post('/patients/{patient}/cases/{case}/documents', [PhysioCaseDocumentsController::class, 'store'])->name('patients.cases.documents.store');
            Route::delete('/patients/{patient}/cases/{case}/documents/{document}', [PhysioCaseDocumentsController::class, 'destroy'])->name('patients.cases.documents.destroy');
            Route::get('/patients/{patient}/cases/{case}/documents/{document}/url', [PhysioCaseDocumentsController::class, 'download'])->name('patients.cases.documents.download');
            Route::get('/patients/{patient}/cases/{case}/isncsci', [PhysioCaseIsncsciController::class, 'show'])->name('patients.cases.isncsci.show');
            Route::post('/patients/{patient}/cases/{case}/isncsci', [PhysioCaseIsncsciController::class, 'store'])->name('patients.cases.isncsci.store');
            Route::put('/patients/{patient}/cases/{case}/isncsci/{exam}', [PhysioCaseIsncsciController::class, 'update'])->name('patients.cases.isncsci.update');
            Route::delete('/patients/{patient}/cases/{case}/isncsci/{exam}', [PhysioCaseIsncsciController::class, 'destroy'])->name('patients.cases.isncsci.destroy');
            Route::get('/patients/{patient}/cases/{case}/icf', [PhysioCaseIcfController::class, 'show'])->name('patients.cases.icf.show');
            Route::post('/patients/{patient}/cases/{case}/icf', [PhysioCaseIcfController::class, 'store'])->name('patients.cases.icf.store');
            Route::put('/patients/{patient}/cases/{case}/icf/{chart}', [PhysioCaseIcfController::class, 'update'])->name('patients.cases.icf.update');
            Route::delete('/patients/{patient}/cases/{case}/icf/{chart}', [PhysioCaseIcfController::class, 'destroy'])->name('patients.cases.icf.destroy');
            Route::get('/patients/{patient}/appointments', [PhysioAppointmentsChainController::class, 'show'])->name('patients.appointments.show');
            Route::post('/patients/{patient}/appointments', [PhysioAppointmentsChainController::class, 'store'])->name('patients.appointments.store');
            Route::delete('/patients/{patient}/appointments/{appointment}', [PhysioAppointmentsChainController::class, 'destroy'])->name('patients.appointments.destroy');
            Route::get('/calendar', [PhysioCalendarController::class, 'show'])->name('calendar.show');
            Route::get('/calendar/patients', [PhysioCalendarController::class, 'searchPatients'])->name('calendar.patients');
            Route::post('/calendar/appointments', [PhysioCalendarController::class, 'store'])->name('calendar.appointments.store');
            Route::put('/calendar/appointments/{appointment}', [PhysioCalendarController::class, 'update'])->name('calendar.appointments.update');
            Route::post('/calendar/appointments/{appointment}/move', [PhysioCalendarController::class, 'move'])->name('calendar.appointments.move');
            Route::get('/calendar/appointments/{appointment}/context', PhysioAppointmentDetailContextController::class)->name('calendar.appointments.context');
            Route::post('/calendar/appointments/{appointment}/status', PhysioAppointmentStatusController::class)->name('calendar.appointments.status');
            Route::delete('/calendar/appointments/{appointment}', [PhysioCalendarController::class, 'destroy'])->name('calendar.appointments.destroy');
            Route::post('/calendar/view', [PhysioCalendarController::class, 'rememberView'])->name('calendar.view');
            Route::middleware(EnsureBookingEnabled::class)->group(function (): void {
                Route::get('/booking-requests', [PhysioCalendarController::class, 'requests'])->name('booking-requests.index');
                Route::post('/booking-requests/reject', [PhysioCalendarController::class, 'rejectRequests'])->name('booking-requests.reject');
                Route::post('/booking-requests/{bookingRequest}/told', [PhysioCalendarController::class, 'patientTold'])->name('booking-requests.told');
                Route::post('/booking-requests/{bookingRequest}/accept', [PhysioCalendarController::class, 'acceptRequest'])->name('booking-requests.accept');
                Route::post('/booking-requests/{bookingRequest}/details', [PhysioCalendarController::class, 'editRequestDetails'])->name('booking-requests.details');
                Route::get('/booking-requests/{bookingRequest}/times', [PhysioBookingProposalController::class, 'times'])->name('booking-requests.times');
                Route::post('/booking-requests/{bookingRequest}/propose', [PhysioBookingProposalController::class, 'propose'])->name('booking-requests.propose');
                Route::post('/booking-requests/{bookingRequest}/withdraw-proposal', [PhysioBookingProposalController::class, 'withdraw'])->name('booking-requests.withdraw-proposal');
                Route::post('/booking-requests/{bookingRequest}/send-proposal-now', [PhysioBookingProposalController::class, 'sendNow'])->name('booking-requests.send-proposal-now');
                Route::post('/booking-requests/{bookingRequest}/reset-strikes', [PhysioBookingStrikesController::class, 'resetForRequest'])->name('booking-requests.reset-strikes');
            });
            Route::get('/case-suggestions', PhysioCaseSuggestionsController::class)->name('case-suggestions');
            Route::get('/patients/{patient}/booking-strikes', [PhysioBookingStrikesController::class, 'show'])->name('patients.booking-strikes.show');
            Route::post('/patients/{patient}/booking-strikes/reset', [PhysioBookingStrikesController::class, 'resetForPatient'])
                ->middleware(EnsureBookingEnabled::class)
                ->name('patients.booking-strikes.reset');
            Route::post('/patients/{patient}/reports-access/resend', [PhysioReportsAccessController::class, 'resend'])->name('patients.reports-access.resend');
            Route::put('/patients/{patient}/sleep-pattern', [PhysioSleepPatternController::class, 'update'])->name('patients.sleep-pattern');
            Route::get('/dashboard', [PhysioDashboardController::class, 'show'])->name('dashboard.show');
            Route::get('/income-statement', [PhysioIncomeStatementController::class, 'show'])->name('income-statement.show');
            Route::post('/income-statement/transactions', [PhysioIncomeStatementController::class, 'store'])->name('income-statement.transactions.store');
            Route::put('/income-statement/transactions/{transaction}', [PhysioIncomeStatementController::class, 'update'])->name('income-statement.transactions.update');
            Route::delete('/income-statement/transactions/{transaction}', [PhysioIncomeStatementController::class, 'destroy'])->name('income-statement.transactions.destroy');
            Route::put('/income-statement/currency', [PhysioIncomeStatementController::class, 'updateCurrency'])->name('income-statement.currency');
            Route::post('/ui-prefs/period', [PhysioIncomeStatementController::class, 'rememberPeriod'])->name('ui-prefs.period');
            Route::get('/analysis', [PhysioAnalysisController::class, 'show'])->name('analysis.show');
            Route::get('/reminders', [PhysioRemindersController::class, 'index'])->name('reminders.index');
        });

    Route::prefix('patient')
        ->name('api.patient.')
        ->middleware(EnsureUserIsPatient::class)
        ->group(function () use ($shellRoutes): void {
            Route::get('/notifications/unread-count', NotificationUnreadCountController::class)
                ->name('notifications.unread-count');

            $shellRoutes('patient');
            Route::get('/home', [PatientHomeController::class, 'show'])->name('home.show');
            Route::get('/relationships/{patient}', [PatientTherapistController::class, 'show'])->name('relationships.show');
            Route::post('/relationships/{patient}/approve', [PatientHomeController::class, 'approve'])->name('relationships.approve');
            Route::post('/relationships/{patient}/decline', [PatientHomeController::class, 'decline'])->name('relationships.decline');
            Route::post('/relationships/{patient}/dismiss-notice', [PatientHomeController::class, 'dismissNotice'])->name('relationships.dismiss-notice');
            Route::get('/profile', [PatientProfileController::class, 'show'])->name('profile.show');
            Route::put('/profile/{patient}/reminders', [PatientProfileController::class, 'reminders'])->name('profile.reminders');
            Route::post('/profile/{patient}/transfer-access', [PatientProfileController::class, 'transfer'])->name('profile.transfer');
            Route::put('/profile/{patient}', [PatientProfileController::class, 'update'])->name('profile.update');
            Route::put('/theme', PatientThemeController::class)->name('theme');
            Route::get('/cases/{injury}', [PatientCaseController::class, 'show'])->name('cases.show');
            Route::get('/cases/{injury}/sessions/{session}/exercises', [PatientCaseController::class, 'exercises'])->name('cases.exercises');
            Route::post('/cases/{injury}/documents/{document}/url', [PatientCaseController::class, 'documentUrl'])->name('cases.documents.url');
            Route::post('/exports/case/{injury}', [PatientExportsController::class, 'caseReport'])->name('exports.case');
            Route::post('/exports/session/{session}', [PatientExportsController::class, 'sessionReport'])->name('exports.session');
            Route::middleware(EnsureBookingEnabled::class)->group(function (): void {
                Route::get('/booking/options', [PatientBookingController::class, 'options'])->name('booking.options');
                Route::get('/booking/days', [PatientBookingController::class, 'days'])->name('booking.days');
                Route::get('/booking/slots', [PatientBookingController::class, 'slots'])->name('booking.slots');
                Route::get('/booking/mine', [PatientBookingController::class, 'mine'])->name('booking.mine');
                Route::post('/booking', [PatientBookingController::class, 'store'])->name('booking.store');
                Route::post('/booking/requests/{bookingRequest}/cancel', [PatientBookingController::class, 'cancelRequest'])->name('booking.requests.cancel');
                Route::post('/booking/requests/{bookingRequest}/cancel-appointment', [PatientBookingController::class, 'cancelAppointment'])->name('booking.requests.cancel-appointment');
                Route::post('/booking/requests/{bookingRequest}/change', [PatientBookingController::class, 'changeAppointment'])->name('booking.requests.change');
            });
        });
});
