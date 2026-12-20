<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Cases;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A short-lived download link for one stored file (case document or patient document).
 *
 * @property string $resource
 */
final class DocumentUrlResource extends JsonResource
{
    public function __construct(string $url)
    {
        parent::__construct($url);
    }

    /**
     * @return array{url: string}
     */
    public function toArray(Request $request): array
    {
        return ['url' => $this->resource];
    }
}
