<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Analytics;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Http\Data\Shared\NamedOptionData;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/analytics: the period summary, the cache line, the plan filter and the sections to load. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AnalyticsMetaData extends Data
{
    /**
     * @param  list<NamedOptionData>  $plans
     * @param  list<string>  $sections
     */
    public function __construct(
        public string $summary,
        public AnalyticsCacheData $cache,
        public array $plans,
        public string $selectedTherapist,
        public array $sections,
    ) {}

    /**
     * @param  list<array{id: int, name: string}>  $plans
     * @param  list<string>  $sections
     */
    public static function forPeriod(AnalyticsPeriod $period, int $cacheSeconds, bool $pastPeriod, array $plans, string $selectedTherapist, array $sections): self
    {
        return new self(
            summary: self::summary($period),
            cache: new AnalyticsCacheData(
                seconds: $cacheSeconds,
                label: $pastPeriod
                    ? 'Past period: figures are kept for a day'
                    : 'Key metrics refresh every '.max(1, (int) round($cacheSeconds / 60)).' minutes, charts every 5 to 15',
            ),
            plans: array_map(static fn (array $plan): NamedOptionData => new NamedOptionData(EncryptedId::encode((int) $plan['id']), (string) $plan['name']), $plans),
            selectedTherapist: $selectedTherapist,
            sections: $sections,
        );
    }

    private static function summary(AnalyticsPeriod $period): string
    {
        $format = static fn (CarbonInterface $date): string => $date->format(DisplayDate::FORMAT);
        $last = $period->effectiveTo()->equalTo($period->to) ? $period->to->copy()->subDay() : $period->now;
        $text = $format($period->from).' to '.$format($last);

        if ($period->compare) {
            $text .= ' compared with '.$format($period->previousFrom).' to '.$format($period->previousTo->copy()->subDay());
        }

        return $text;
    }
}
