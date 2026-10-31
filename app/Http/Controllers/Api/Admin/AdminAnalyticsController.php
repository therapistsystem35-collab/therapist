<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Analytics\Support\AnalyticsPeriodResolver;
use App\Core\Support\EncryptedId;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Exports\Actions\RequestAdminExportAction;
use App\Domains\Exports\DTO\RequestAdminExportData;
use App\Domains\Exports\Enums\AdminExportType;
use App\Domains\Exports\Exceptions\AdminExportAlreadyInProgressException;
use App\Domains\Exports\Models\AdminExportRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class AdminAnalyticsController extends Controller
{
    public function options(AdminAnalyticsService $analytics): JsonResponse
    {
        Gate::authorize('viewAny', AdminExportRequest::class);

        return response()->json([
            'data' => $analytics->getFilterOptions(),
            'meta' => [
                'sections' => AdminAnalyticsService::SECTIONS,
                'presets' => AnalyticsPeriodResolver::TRAILING_PRESETS,
            ],
        ]);
    }

    public function section(Request $request, string $section, AdminAnalyticsService $analytics): JsonResponse
    {
        Gate::authorize('viewAny', AdminExportRequest::class);
        abort_unless(in_array($section, AdminAnalyticsService::SECTIONS, true), 404);

        $validated = $request->validate([
            'period' => ['sometimes', 'string', Rule::in([...AnalyticsPeriodResolver::TRAILING_PRESETS, 'custom'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'plan_id' => ['nullable', 'integer'],
            'therapist_id' => ['nullable', 'integer'],
        ]);

        $period = $analytics->buildFilter(
            preset: (string) ($validated['period'] ?? '30_days'),
            dateFrom: (string) ($validated['date_from'] ?? ''),
            dateTo: (string) ($validated['date_to'] ?? ''),
            planId: isset($validated['plan_id']) ? (int) $validated['plan_id'] : null,
            therapistId: isset($validated['therapist_id']) ? (int) $validated['therapist_id'] : null,
        );

        $payload = $analytics->section($section, $period);

        return response()->json([
            'data' => $payload['view'],
            'meta' => [
                'section' => $section,
                'period' => $period->preset,
                'from' => $period->from->toDateString(),
                'to' => $period->to->toDateString(),
            ],
        ]);
    }

    public function export(Request $request, RequestAdminExportAction $requestExport): JsonResponse
    {
        Gate::authorize('create', AdminExportRequest::class);

        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in([
                AdminExportType::AnalyticsCsv->value,
                AdminExportType::PatientsXlsx->value,
            ])],
            'period' => ['sometimes', 'string'],
            'date_from' => ['nullable', 'string'],
            'date_to' => ['nullable', 'string'],
            'search' => ['nullable', 'string'],
        ]);

        $type = AdminExportType::from((string) $validated['type']);
        $adminId = (int) $request->user()?->getAuthIdentifier();

        try {
            $export = $requestExport->execute(new RequestAdminExportData(
                exportType: $type,
                adminId: $adminId,
                requestedBy: $adminId,
                payload: match ($type) {
                    AdminExportType::AnalyticsCsv => [
                        'period' => (string) ($validated['period'] ?? '30_days'),
                        'date_from' => (string) ($validated['date_from'] ?? ''),
                        'date_to' => (string) ($validated['date_to'] ?? ''),
                        'compare' => true,
                        'plan_id' => null,
                        'therapist_id' => null,
                    ],
                    AdminExportType::PatientsXlsx => [
                        'search' => (string) ($validated['search'] ?? ''),
                        'therapist_search' => '',
                        'case_status' => '',
                        'account_status' => '',
                    ],
                    default => [],
                },
            ));
        } catch (AdminExportAlreadyInProgressException $exception) {
            return response()->json([
                'status' => 'already_in_progress',
                'title' => 'Export already in progress',
                'body' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'status' => 'queued',
            'title' => $type->label().' queued',
            'body' => "We'll notify you when the download is ready.",
            'data' => [
                'id' => EncryptedId::encode((int) $export->id),
                'type' => $type->value,
            ],
        ], 202);
    }
}
