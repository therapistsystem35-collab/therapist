<?php

declare(strict_types=1);

namespace App\Http\Data\Shared\AssessmentDictionary;

use App\Domains\AssessmentDictionary\Support\AssessmentFileType;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** What the server accepts for a dictionary upload, so the form can check before sending. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AssessmentUploadLimitsData extends Data
{
    /**
     * @param  list<string>  $extensions
     */
    public function __construct(
        public array $extensions,
        public int $maxBytes,
    ) {}

    public static function current(): self
    {
        return new self(AssessmentFileType::extensions(), AssessmentFileType::MAX_KILOBYTES * 1024);
    }
}
