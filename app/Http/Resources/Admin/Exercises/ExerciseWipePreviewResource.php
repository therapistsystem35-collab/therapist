<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Exercises;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * How many exercises a library wipe would delete (session-linked rows are kept).
 */
final class ExerciseWipePreviewResource extends JsonResource
{
    public function __construct(int $count)
    {
        parent::__construct($count);
    }

    /**
     * @return array{count: int}
     */
    public function toArray(Request $request): array
    {
        return ['count' => (int) $this->resource];
    }
}
