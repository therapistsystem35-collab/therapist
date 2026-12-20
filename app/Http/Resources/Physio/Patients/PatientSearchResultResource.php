<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Patients;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The add-patient search as PatientSearchService::search answers it: `state` (results, toomany or
 * notfound) and the matching accounts.
 */
final class PatientSearchResultResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $result
     */
    public function __construct(array $result)
    {
        parent::__construct($result);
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
