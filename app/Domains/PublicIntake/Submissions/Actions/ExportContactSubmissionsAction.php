<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Export\ExportBinary;
use App\Core\Export\SpreadsheetFormulaGuard;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionExportData;
use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionAdminService;

final class ExportContactSubmissionsAction
{
    public function __construct(
        private readonly ContactSubmissionAdminService $contactSubmissionService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function generate(ContactSubmissionExportData $data, int $rowLimit): ExportBinary
    {
        $submissions = $this->contactSubmissionService->listAll($data->filter, $rowLimit);
        $rows = [[
            'Name',
            'Email',
            'Phone',
            'Enquiry Type',
            'Subject',
            'Message',
            'IP Address',
            'User Agent',
            'Submitted At',
        ]];

        foreach ($submissions as $submission) {
            $rows[] = SpreadsheetFormulaGuard::sanitizeRows([[
                (string) $submission['name'],
                (string) $submission['email'],
                app(PhoneDisplayFormatter::class)->format((string) $submission['phone'], ''),
                (string) $submission['enquiry_type'],
                (string) $submission['subject'],
                (string) $submission['message'],
                (string) $submission['ip_address'],
                (string) $submission['user_agent'],
                (string) $submission['submitted_at'],
            ]], range(0, 8))[0];
        }

        $this->auditLogService->log(
            AuditAction::AdminContactSubmissionsExported,
            null,
            $data->adminUserId,
            [],
            [
                'search_applied' => $data->filter->search !== null,
                'date_from' => $data->filter->dateFrom?->toDateString(),
                'date_to' => $data->filter->dateTo?->toDateString(),
                'enquiry_type' => $data->filter->enquiryType?->value,
                'result_count' => $submissions->count(),
                'format' => 'csv',
            ],
            'contact_submissions',
            null,
        );

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Unable to create temporary CSV buffer.');
        }

        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }

        rewind($handle);
        $contents = stream_get_contents($handle) ?: '';
        fclose($handle);

        return new ExportBinary(
            contents: $contents,
            fileName: 'theralink-contact-submissions-'.now()->format('Y-m-d').'.csv',
            mimeType: 'text/csv; charset=UTF-8',
        );
    }
}
