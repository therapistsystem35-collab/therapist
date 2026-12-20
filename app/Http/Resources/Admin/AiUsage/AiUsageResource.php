<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\AiUsage;

use App\Core\Support\EncryptedId;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The admin AI usage page: summary, charts, one page of requests (ids encrypted), the cache note
 * and the applied filters. `$period`, `$label` and `$status` are the raw query values.
 */
final class AiUsageResource extends JsonResource
{
    private const array PERIODS = ['weekly', 'monthly', 'yearly'];

    /**
     * @param  array<string, mixed>  $summary  AiUsageAdminService::getSummary()
     * @param  array<string, mixed>  $dailyTokens  AiUsageAdminService::getDailyChart()
     * @param  array<string, mixed>  $labelSplit  AiUsageAdminService::getLabelChart()
     * @param  LengthAwarePaginator<int, array<string, mixed>>  $requests
     */
    public function __construct(
        private readonly array $summary,
        private readonly array $dailyTokens,
        private readonly array $labelSplit,
        private readonly LengthAwarePaginator $requests,
        private readonly bool $hasAnyRequests,
        private readonly int $cacheSeconds,
        private readonly string $period,
        private readonly string $dateFrom,
        private readonly string $dateTo,
        private readonly string $label,
        private readonly string $status,
    ) {
        parent::__construct($requests);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $period = in_array($this->period, self::PERIODS, true) ? $this->period : 'monthly';
        $minutes = (int) round($this->cacheSeconds / 60);

        return [
            'summary' => $this->summary,
            'charts' => [
                'daily_tokens' => $this->dailyTokens,
                'label_split' => $this->labelSplit,
            ],
            'requests' => collect($this->requests->items())
                ->map(static function (array $row): array {
                    $id = (int) ($row['id'] ?? 0);
                    unset($row['id']);
                    $row['id'] = $id > 0 ? EncryptedId::encode($id) : '';

                    return $row;
                })
                ->values()
                ->all(),
            'has_any_requests' => $this->hasAnyRequests,
            'cache' => [
                'seconds' => $this->cacheSeconds,
                'label' => $minutes >= 1
                    ? 'Metrics cached for '.$minutes.' minute'.($minutes === 1 ? '' : 's')
                    : 'Metrics cached for '.$this->cacheSeconds.' seconds',
            ],
            'filters' => [
                'period' => $period,
                'date_from' => $this->dateFrom,
                'date_to' => $this->dateTo,
                'label' => in_array($this->label, ['all', 'request_1', 'request_2'], true) ? $this->label : 'all',
                'status' => in_array($this->status, ['all', 'success', 'failed'], true) ? $this->status : 'all',
                'has_active_filters' => $this->dateFrom !== ''
                    || $this->dateTo !== ''
                    || ! in_array($this->label, ['', 'all'], true)
                    || ! in_array($this->status, ['', 'all'], true)
                    || $period !== 'monthly',
            ],
            'period_label' => $this->dateFrom === '' || $this->dateTo === ''
                ? $period
                : $this->dateFrom.' to '.$this->dateTo,
        ];
    }
}
