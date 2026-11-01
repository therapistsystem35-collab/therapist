<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Support\EncryptedId;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Therapists\Repositories\TherapistUserSelectRepository;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Carbon\CarbonInterface;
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
        $options = $this->analytics->getFilterOptions();
        $seconds = $this->analytics->cacheTtl('kpi_primary', $period)[0];

        return response()->json([
            'data' => [
                'summary' => $this->summarize($period),
                'cache' => [
                    'seconds' => $seconds,
                    'label' => $this->analytics->isPastPeriod($period)
                        ? 'Past period: figures are kept for a day'
                        : 'Key metrics refresh every '.max(1, (int) round($seconds / 60)).' minutes, charts every 5 to 15',
                ],
                'plans' => array_map(static fn (array $plan): array => [
                    'id' => EncryptedId::encode((int) $plan['id']),
                    'name' => (string) $plan['name'],
                ], $options['plans']),
                'selected_therapist' => $this->therapistLabel($period->therapistId),
                'sections' => AdminAnalyticsService::SECTIONS,
            ],
        ]);
    }

    public function section(Request $request, string $section): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        abort_unless(in_array($section, AdminAnalyticsService::SECTIONS, true), 404);

        $view = $this->analytics->section($section, $this->period($request))['view'];

        return response()->json([
            'data' => $this->present($view),
        ]);
    }

    public function suggestTherapists(Request $request): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $rows = collect($this->therapists->suggestTherapistsForAdminFilter(trim((string) $request->query('q', ''))))
            ->map(static function (array $row): ?array {
                $id = (int) ($row['user_id'] ?? 0);

                if ($id <= 0) {
                    return null;
                }

                return [
                    'id' => EncryptedId::encode($id),
                    'name' => (string) ($row['name'] ?? '—'),
                ];
            })
            ->filter()
            ->values()
            ->all();

        return response()->json(['data' => $rows]);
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
            throw ValidationException::withMessages([
                $field => $field === 'planId'
                    ? 'Choose a valid current plan.'
                    : 'Choose a valid therapist.',
            ]);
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

    private function therapistLabel(?int $id): string
    {
        if ($id === null) {
            return '';
        }

        $user = User::query()
            ->whereKey($id)
            ->where('role', UserRole::Therapist->value)
            ->first(['id', 'first_name', 'middle_name', 'last_name']);

        if ($user === null) {
            return '';
        }

        $name = trim($user->fullName());

        return $name !== '' ? $name : 'Therapist #'.$id;
    }

    private function summarize(AnalyticsPeriod $period): string
    {
        $format = static fn (CarbonInterface $date): string => $date->format('M j, Y');
        $last = $period->effectiveTo()->equalTo($period->to) ? $period->to->copy()->subDay() : $period->now;
        $text = $format($period->from).' to '.$format($last);

        if ($period->compare) {
            $text .= ' compared with '.$format($period->previousFrom).' to '.$format($period->previousTo->copy()->subDay());
        }

        return $text;
    }

    private function present(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (isset($value['profile_id']) && is_numeric($value['profile_id'])) {
            $value['therapist_id'] = EncryptedId::encode((int) $value['profile_id']);
            unset($value['profile_id']);
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->present($item);
            }
        }

        return $value;
    }
}
