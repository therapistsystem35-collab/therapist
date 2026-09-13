<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Domains\Analytics\Admin\Actions\ExportAdminAnalyticsAction;
use App\Domains\Analytics\Admin\DTO\AdminAnalyticsExportData;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\PublicIntake\Submissions\Actions\ExportContactSubmissionsAction;
use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionExportData;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionAdminService;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Exports\AdminPatientsExport;
use App\Domains\Patients\Repositories\AdminPatientRepository;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AdminExportController extends Controller
{
    public function analytics(
        Request $request,
        ExportAdminAnalyticsAction $action,
        AdminAnalyticsService $adminAnalyticsService,
    ): StreamedResponse {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $period = (string) $request->query('period', 'monthly');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');

        $filter = $adminAnalyticsService->buildFilter($period, $dateFrom, $dateTo);

        return $action->execute(new AdminAnalyticsExportData(
            adminUserId: (int) auth()->id(),
            filter: $filter,
            period: $period,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
        ));
    }

    public function patients(
        Request $request,
        AdminPatientRepository $repository,
    ): BinaryFileResponse {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $filters = new AdminPatientFilterData(
            search: $request->filled('search') ? (string) $request->query('search') : null,
            therapistSearch: $request->filled('therapist_search') ? (string) $request->query('therapist_search') : null,
            caseStatusFilter: $request->filled('case_status') ? (string) $request->query('case_status') : null,
            accountStatusFilter: $request->filled('account_status') ? (string) $request->query('account_status') : null,
        );

        return (new AdminPatientsExport($filters, $repository))->download();
    }

    public function contactSubmissions(
        Request $request,
        ExportContactSubmissionsAction $action,
        ContactSubmissionAdminService $contactSubmissionService,
    ): StreamedResponse {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:254'],
            'date_preset' => ['nullable', Rule::in(['all', 'last_7', 'last_30', 'last_90', 'custom'])],
            'date_from' => ['nullable', 'required_if:date_preset,custom', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'required_if:date_preset,custom', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'enquiry_type' => ['nullable', Rule::enum(ContactEnquiryType::class)],
        ]);

        $filter = $contactSubmissionService->buildFilter(
            search: (string) ($validated['search'] ?? ''),
            datePreset: (string) ($validated['date_preset'] ?? 'all'),
            dateFrom: (string) ($validated['date_from'] ?? ''),
            dateTo: (string) ($validated['date_to'] ?? ''),
            enquiryType: (string) ($validated['enquiry_type'] ?? ''),
        );

        return $action->execute(new ContactSubmissionExportData(
            adminUserId: (int) auth()->id(),
            filter: $filter,
        ));
    }
}
