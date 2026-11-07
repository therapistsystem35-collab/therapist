<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Analytics;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/admin/analytics: the period summary, the cache note, the plan filter options, the selected
 * therapist's name and the section keys the page loads next.
 */
final class AnalyticsMetaResource extends JsonResource
{
    /**
     * @param  list<array{id: int|string, name: string}>  $plans  AdminAnalyticsService::getFilterOptions()['plans']
     * @param  list<string>  $sections
     */
    public function __construct(
        private readonly AnalyticsPeriod $period,
        private readonly int $cacheSeconds,
        private readonly bool $pastPeriod,
        private readonly array $plans,
        private readonly string $selectedTherapist,
        private readonly array $sections,
    ) {
        parent::__construct($period);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'summary' => $this->summary(),
            'cache' => [
                'seconds' => $this->cacheSeconds,
                'label' => $this->pastPeriod
                    ? 'Past period: figures are kept for a day'
                    : 'Key metrics refresh every '.max(1, (int) round($this->cacheSeconds / 60)).' minutes, charts every 5 to 15',
            ],
            'plans' => array_map(static fn (array $plan): array => [
                'id' => EncryptedId::encode((int) $plan['id']),
                'name' => (string) $plan['name'],
            ], $this->plans),
            'selected_therapist' => $this->selectedTherapist,
            'sections' => $this->sections,
        ];
    }

    private function summary(): string
    {
        $period = $this->period;
        $format = static fn (CarbonInterface $date): string => $date->format(DisplayDate::FORMAT);
        $last = $period->effectiveTo()->equalTo($period->to) ? $period->to->copy()->subDay() : $period->now;
        $text = $format($period->from).' to '.$format($last);

        if ($period->compare) {
            $text .= ' compared with '.$format($period->previousFrom).' to '.$format($period->previousTo->copy()->subDay());
        }

        return $text;
    }
}
