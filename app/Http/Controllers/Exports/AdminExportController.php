<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Domains\AdminAnalytics\Actions\ExportAdminAnalyticsAction;
use App\Domains\AdminAnalytics\DTO\AdminAnalyticsExportData;
use App\Domains\AdminAnalytics\Interface\Services\IAdminAnalyticsService;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Exports\AdminPatientsExport;
use App\Domains\Patients\Interface\Repositories\IAdminPatientRepository;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AdminExportController extends Controller
{
    public function analytics(
        Request $request,
        ExportAdminAnalyticsAction $action,
        IAdminAnalyticsService $adminAnalyticsService,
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
        IAdminPatientRepository $repository,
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
}
