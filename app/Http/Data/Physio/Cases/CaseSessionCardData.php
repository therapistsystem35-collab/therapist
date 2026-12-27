<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Sessions\Models\WorkoutSession;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A session card on the case page. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CaseSessionCardData extends Data
{
    public function __construct(
        public string $id,
        /** Y-m-d */
        public ?string $date,
        public string $dateLabel,
        public ?int $duration,
        public ?int $painBefore,
        public ?int $painAfter,
        /** The session's number within the case. */
        public ?int $caseOrdinal,
    ) {}

    public static function forSession(WorkoutSession $session): self
    {
        $ordinal = $session->getAttribute('case_ordinal');

        return new self(
            id: EncryptedId::encode((int) $session->id),
            date: $session->session_date->format('Y-m-d'),
            dateLabel: $session->session_date->format(DisplayDate::PADDED),
            duration: $session->duration_minutes,
            painBefore: $session->pain_level_before,
            painAfter: $session->pain_level_after,
            caseOrdinal: $ordinal !== null ? (int) $ordinal : null,
        );
    }
}
