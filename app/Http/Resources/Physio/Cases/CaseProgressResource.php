<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Cases;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The Progress tab of the physio case page (CaseProgressService::build): pain series, ROM and strength forms.
 */
final class CaseProgressResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(array $payload)
    {
        parent::__construct($payload);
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
