<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Cases;

use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One older brief opened from the History tab of the brief sheet.
 *
 * @mixin CaseAgentBrief
 */
final class CaseBriefHistoryEntryResource extends JsonResource
{
    /**
     * @param  list<array{heading: string, body: string, lines: list<string>}>  $sections
     */
    public function __construct(CaseAgentBrief $brief, private readonly array $sections)
    {
        parent::__construct($brief);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var CaseAgentBrief $brief */
        $brief = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $brief->id),
            'when' => $brief->created_at?->timezone((string) config('app.timezone'))->format('j M Y H:i') ?? '',
            'can_delete' => $brief->status === CaseAgentBriefStatus::Archived,
            'sections' => $this->sections,
        ];
    }
}
