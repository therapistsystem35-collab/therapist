<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\IcfPrefillSources;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * GET …/cases/{case}/icf: the case's ICF charts, newest first, the case fields a chart can prefill from, and the
 * answer of a save or delete.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class CaseIcfData extends Data
{
    /**
     * @param  list<IcfChartData>  $charts
     * @param  list<IcfSourceData>  $sources
     */
    public function __construct(
        public bool $closed,
        public array $charts,
        public array $sources,
        /** After a save: the saved chart's id as this answer's list carries it (ids are encrypted afresh in every answer). */
        public ?string $savedId = null,
    ) {}

    public static function forCase(Injury $case, bool $closed, ?int $savedId = null): self
    {
        $saved = null;
        $charts = [];
        foreach ($case->icfCharts()->with('author')->orderByDesc('chart_date')->orderByDesc('id')->get() as $chart) {
            $row = IcfChartData::forChart($chart);
            if ($chart->id === $savedId) {
                $saved = $row->id;
            }
            $charts[] = $row;
        }

        return new self(
            closed: $closed,
            charts: $charts,
            sources: array_map(
                static fn (array $source): IcfSourceData => new IcfSourceData($source['key'], $source['box'], $source['value'], $source['count']),
                IcfPrefillSources::forCase($case),
            ),
            savedId: $saved,
        );
    }
}
