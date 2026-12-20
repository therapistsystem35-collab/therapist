<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Cases;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The "What changed" tab: the case today against the snapshot the current brief was drafted from.
 * `groups` is always a JSON object (group label => changed rows).
 */
final class CaseBriefDiffResource extends JsonResource
{
    /**
     * @param  array<string, list<array{path: string, kind: string, before: string|null, after: string|null}>>  $groups
     */
    public function __construct(private readonly bool $hasSnapshot, private readonly array $groups)
    {
        parent::__construct(null);
    }

    public static function empty(): self
    {
        return new self(false, []);
    }

    /**
     * @return array{has_snapshot: bool, groups: object}
     */
    public function toArray(Request $request): array
    {
        return [
            'has_snapshot' => $this->hasSnapshot,
            'groups' => (object) $this->groups,
        ];
    }
}
