<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Analysis;

use App\Domains\Analytics\Physio\Presenters\PhysioAnalysisPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The physio analysis page as PhysioAnalysisPresenter::show builds it: the period, plan access and
 * upgrade hints, the first-paint dashboard bag and the chart series.
 *
 * @see PhysioAnalysisPresenter::show()
 */
final class PhysioAnalysisResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $analysis
     */
    public function __construct(array $analysis)
    {
        parent::__construct($analysis);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> */
        return $this->resource;
    }
}
