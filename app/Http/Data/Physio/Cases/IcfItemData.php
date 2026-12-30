<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One item of an ICF chart box (App\Domains\Injuries\Support\IcfItems). */
#[MapOutputName(SnakeCaseMapper::class)]
final class IcfItemData extends Data
{
    public function __construct(
        public string $id,
        /** health_condition | body | activities | participation | environmental | personal */
        public string $box,
        public string $text,
        /** 0-4; rated boxes only */
        public ?int $qualifier,
        /** barrier | facilitator; environmental only */
        public ?string $polarity,
        public ?string $code,
        /** The case field it was prefilled from (IcfSourceData key) */
        public ?string $source,
    ) {}

    /**
     * @param  array{id: string, box: string, text: string, qualifier: int|null, polarity: string|null, code: string|null, source: string|null}  $item
     */
    public static function fromItem(array $item): self
    {
        return new self(
            id: $item['id'],
            box: $item['box'],
            text: $item['text'],
            qualifier: $item['qualifier'],
            polarity: $item['polarity'],
            code: $item['code'],
            source: $item['source'],
        );
    }
}
