<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Therapists\Repositories\TherapistUserSelectRepository;
use App\Http\Resources\Admin\Analytics\AnalyticsMetaResource;
use App\Http\Resources\Admin\Analytics\AnalyticsSectionResource;
use App\Http\Resources\Admin\Analytics\AnalyticsTherapistOptionResource;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

final class AdminAnalyticsController extends Controller
{
    public function __construct(
        private readonly AdminAnalyticsService $analytics,
        private readonly TherapistUserSelectRepository $therapists,
    ) {}

    public function show(Request $request): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $period = $this->period($request);

        return (new AnalyticsMetaResource(
            period: $period,
            cacheSeconds: $this->analytics->cacheTtl('kpi_primary', $period)[0],
            pastPeriod: $this->analytics->isPastPeriod($period),
            plans: $this->analytics->getFilterOptions()['plans'],
            selectedTherapist: $period->therapistId !== null ? ($this->therapists->therapistNameForUserId($period->therapistId) ?? '') : '',
            sections: AdminAnalyticsService::SECTIONS,
        ))->response();
    }

    public function section(Request $request, string $section): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        abort_unless(in_array($section, AdminAnalyticsService::SECTIONS, true), 404);

        return (new AnalyticsSectionResource($this->analytics->section($section, $this->period($request))['view']))->response();
    }

    public function suggestTherapists(Request $request): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $rows = collect($this->therapists->suggestTherapistsForAdminFilter(trim((string) $request->query('q', ''))))
            ->filter(static fn (array $row): bool => (int) ($row['user_id'] ?? 0) > 0)
            ->values();

        return AnalyticsTherapistOptionResource::collection($rows)->response();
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

        try {
            $decoded = Crypt::decryptString($value);
        } catch (DecryptException) {
            $decoded = '';
        }

        if (! ctype_digit($decoded) || (int) $decoded <= 0) {
            throw ValidationException::withMessages([
                $field => $field === 'planId'
                    ? 'Choose a valid current plan.'
                    : 'Choose a valid therapist.',
            ]);
        }

        return (int) $decoded;
    }
}
