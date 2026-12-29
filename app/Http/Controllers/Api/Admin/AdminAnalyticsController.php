<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Support\EncryptedId;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Therapists\Repositories\TherapistUserSelectRepository;
use App\Http\Controllers\Api\Admin\Support\AdminRecords;
use App\Http\Data\Admin\Analytics\AnalyticsMetaData;
use App\Http\Data\Shared\NamedOptionData;
use App\Http\Resources\Admin\Analytics\AnalyticsSectionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

final class AdminAnalyticsController extends Controller
{
    public function __construct(
        private readonly AdminAnalyticsService $analytics,
        private readonly TherapistUserSelectRepository $therapists,
    ) {}

    public function show(Request $request): JsonResponse
    {
        AdminRecords::admin();

        $period = $this->period($request);

        return new JsonResponse(['data' => AnalyticsMetaData::forPeriod(
            period: $period,
            cacheSeconds: $this->analytics->cacheTtl('kpi_primary', $period)[0],
            pastPeriod: $this->analytics->isPastPeriod($period),
            plans: $this->analytics->getFilterOptions()['plans'],
            selectedTherapist: $period->therapistId !== null ? ($this->therapists->therapistNameForUserId($period->therapistId) ?? '') : '',
            sections: AdminAnalyticsService::SECTIONS,
        )]);
    }

    public function section(Request $request, string $section): JsonResponse
    {
        AdminRecords::admin();
        abort_unless(in_array($section, AdminAnalyticsService::SECTIONS, true), 404);

        return (new AnalyticsSectionResource($this->analytics->section($section, $this->period($request))['view']))->response();
    }

    public function suggestTherapists(Request $request): JsonResponse
    {
        AdminRecords::admin();

        $rows = collect($this->therapists->suggestTherapistsForAdminFilter(trim((string) $request->query('q', ''))))
            ->filter(static fn (array $row): bool => (int) ($row['user_id'] ?? 0) > 0)
            ->values();

        return new JsonResponse(['data' => $rows->map(static fn (array $row): NamedOptionData => new NamedOptionData(EncryptedId::encode((int) $row['user_id']), (string) ($row['name'] ?? '—')))->all()]);
    }

    private function period(Request $request): AnalyticsPeriod
    {
        return $this->analytics->buildFilter(
            (string) $request->query('period', '30_days'),
            (string) $request->query('date_from', ''),
            (string) $request->query('date_to', ''),
            $request->boolean('compare', true),
            $this->optionalId($request->query('plan'), 'planId'),
            $this->optionalId($request->query('therapist'), 'therapistId'),
        );
    }

    private function optionalId(mixed $value, string $field): ?int
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return EncryptedId::tryDecode($value) ?? throw ValidationException::withMessages([
            $field => $field === 'planId'
                ? 'Choose a valid current plan.'
                : 'Choose a valid therapist.',
        ]);
    }
}
