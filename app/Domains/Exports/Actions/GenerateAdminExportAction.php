<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Core\Export\ExportBinary;
use App\Domains\Analytics\Admin\Actions\ExportAdminAnalyticsAction;
use App\Domains\Analytics\Admin\DTO\AdminAnalyticsExportData;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Exports\Enums\AdminExportType;
use App\Domains\Exports\Models\AdminExportRequest;
use App\Domains\Exports\Support\AdminExportLimits;
use App\Domains\Exports\Support\SharedExportLifecycle;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Exports\AdminPatientsExport;
use App\Domains\Patients\Repositories\AdminPatientRepository;
use App\Domains\PublicIntake\Submissions\Actions\ExportContactSubmissionsAction;
use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionExportData;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionAdminService;
use App\Domains\Storage\Support\R2PathBuilder;

/**
 * Generates a single admin export file and uploads it to R2.
 * Assumes the caller (the queued job) handles failure status/notification.
 */
final class GenerateAdminExportAction
{
    public function __construct(
        private readonly ExportAdminAnalyticsAction $analyticsAction,
        private readonly AdminAnalyticsService $adminAnalyticsService,
        private readonly AdminPatientRepository $adminPatientRepository,
        private readonly ExportContactSubmissionsAction $contactSubmissionsAction,
        private readonly ContactSubmissionAdminService $contactSubmissionService,
        private readonly SharedExportLifecycle $exportLifecycle,
    ) {}

    public function execute(AdminExportRequest $request): void
    {
        $this->exportLifecycle->markGenerating($request);

        $payload = $request->payload ?? [];
        $adminUserId = (int) $request->admin_id;

        $binary = match ($request->export_type) {
            AdminExportType::AnalyticsCsv => $this->generateAnalytics($adminUserId, $payload),
            AdminExportType::PatientsXlsx => $this->generatePatients($payload),
            AdminExportType::ContactSubmissionsCsv => $this->generateContactSubmissions($adminUserId, $payload),
        };

        $timestamp = now()->format('Ymd_His');
        $r2Path = R2PathBuilder::adminExportPath(
            $adminUserId,
            $request->export_type->value,
            $timestamp,
            $request->export_type->extension(),
        );

        $this->exportLifecycle->completeWithContents($request, $r2Path, $binary->contents, [
            'file_name' => $binary->fileName,
            'mime_type' => $binary->mimeType,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function generateAnalytics(int $adminUserId, array $payload): ExportBinary
    {
        $period = (string) ($payload['period'] ?? '30_days');
        $dateFrom = (string) ($payload['date_from'] ?? '');
        $dateTo = (string) ($payload['date_to'] ?? '');
        $compare = (bool) ($payload['compare'] ?? true);
        $planId = isset($payload['plan_id']) ? (int) $payload['plan_id'] : null;
        $therapistId = isset($payload['therapist_id']) ? (int) $payload['therapist_id'] : null;

        $filter = $this->adminAnalyticsService->buildFilter($period, $dateFrom, $dateTo, $compare, $planId, $therapistId);

        return $this->analyticsAction->generate(new AdminAnalyticsExportData(
            adminUserId: $adminUserId,
            filter: $filter,
            period: $period,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            compare: $compare,
            planId: $planId,
            therapistId: $therapistId,
        ));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function generatePatients(array $payload): ExportBinary
    {
        $filters = new AdminPatientFilterData(
            search: $this->nullableString($payload['search'] ?? null),
            therapistSearch: $this->nullableString($payload['therapist_search'] ?? null),
            caseStatusFilter: $this->nullableString($payload['case_status'] ?? null),
            accountStatusFilter: $this->nullableString($payload['account_status'] ?? null),
        );

        return (new AdminPatientsExport(
            $filters,
            $this->adminPatientRepository,
            AdminExportLimits::MAX_ROWS,
        ))->generate();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function generateContactSubmissions(int $adminUserId, array $payload): ExportBinary
    {
        $enquiryType = (string) ($payload['enquiry_type'] ?? '');

        $filter = $this->contactSubmissionService->buildFilter(
            search: (string) ($payload['search'] ?? ''),
            datePreset: (string) ($payload['date_preset'] ?? 'all'),
            dateFrom: (string) ($payload['date_from'] ?? ''),
            dateTo: (string) ($payload['date_to'] ?? ''),
            enquiryType: $enquiryType !== '' && ContactEnquiryType::tryFrom($enquiryType) !== null
                ? $enquiryType
                : '',
        );

        return $this->contactSubmissionsAction->generate(
            new ContactSubmissionExportData(
                adminUserId: $adminUserId,
                filter: $filter,
            ),
            AdminExportLimits::MAX_ROWS,
        );
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return $value;
    }
}
