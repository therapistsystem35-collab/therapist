<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET …/brief/history/{brief}: one earlier brief, as cards. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BriefHistoryEntryData extends Data
{
    /**
     * @param  list<array{heading: string, body: string, lines: list<string>}>  $sections
     */
    public function __construct(
        public string $id,
        public string $when,
        public bool $canDelete,
        public array $sections,
    ) {}

    /**
     * @param  list<array{heading: string, body: string, lines: list<string>}>  $sections
     */
    public static function forBrief(CaseAgentBrief $brief, array $sections): self
    {
        return new self(
            id: EncryptedId::encode((int) $brief->id),
            when: $brief->created_at?->format('j M Y H:i') ?? '',
            canDelete: $brief->status === CaseAgentBriefStatus::Archived,
            sections: $sections,
        );
    }
}
