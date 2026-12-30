<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Support;

/**
 * The items of an ICF chart. An item sits in one of the six WHO boxes and carries:
 * - `text`: what the therapist wrote (required);
 * - `qualifier`: 0 (no problem) to 4 (complete problem), or none yet. Only the body, activities, participation and
 *   environmental boxes are rated; the health condition and personal factors never are;
 * - `polarity`: environmental items only, `barrier` or `facilitator` (shown as −n / +n);
 * - `code`: an optional ICF code (b280, d450, e120…);
 * - `source`: the case field it was prefilled from (IcfPrefillSources::BOX_OF), a label only.
 */
final class IcfItems
{
    public const BOXES = ['health_condition', 'body', 'activities', 'participation', 'environmental', 'personal'];

    /** The boxes whose items take a 0-4 qualifier. */
    public const RATED_BOXES = ['body', 'activities', 'participation', 'environmental'];

    public const POLARITIES = ['barrier', 'facilitator'];

    public const MAX_ITEMS = 200;

    public const MAX_TEXT = 500;

    public const MAX_CODE = 16;

    public const MAX_ID = 64;

    public static function rated(string $box): bool
    {
        return in_array($box, self::RATED_BOXES, true);
    }

    /**
     * Why an item is not allowed, or null. Checks what the field rules cannot: a qualifier or polarity on a box that
     * takes none.
     *
     * @param  array<array-key, mixed>  $item
     */
    public static function invalidReason(array $item): ?string
    {
        $box = $item['box'] ?? null;
        if (! is_string($box) || ! in_array($box, self::BOXES, true)) {
            return null; // the field rules report it
        }
        if (($item['qualifier'] ?? null) !== null && ! self::rated($box)) {
            return 'This box takes no qualifier.';
        }
        if (($item['polarity'] ?? null) !== null && $box !== 'environmental') {
            return 'Only environmental factors are barriers or facilitators.';
        }

        return null;
    }

    /**
     * Stored or validated items as the chart keeps them: known boxes only, trimmed text (an empty one is dropped),
     * a qualifier and polarity only where the box takes them, an unknown source dropped. Order is kept.
     *
     * @return list<array{id: string, box: string, text: string, qualifier: int|null, polarity: string|null, code: string|null, source: string|null}>
     */
    public static function normalize(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $clean = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $box = $item['box'] ?? null;
            $text = is_string($item['text'] ?? null) ? trim($item['text']) : '';
            if (! is_string($box) || ! in_array($box, self::BOXES, true) || $text === '') {
                continue;
            }

            $qualifier = $item['qualifier'] ?? null;
            $qualifier = self::rated($box) && is_numeric($qualifier) && (int) $qualifier >= 0 && (int) $qualifier <= 4 ? (int) $qualifier : null;
            $polarity = $item['polarity'] ?? null;
            $polarity = $box === 'environmental' && in_array($polarity, self::POLARITIES, true) ? $polarity : null;
            $code = is_string($item['code'] ?? null) ? trim($item['code']) : '';
            $source = $item['source'] ?? null;
            $id = is_string($item['id'] ?? null) && $item['id'] !== '' ? $item['id'] : 'item-'.(count($clean) + 1);

            $clean[] = [
                'id' => $id,
                'box' => $box,
                'text' => $text,
                'qualifier' => $qualifier,
                'polarity' => $polarity,
                'code' => $code !== '' ? $code : null,
                'source' => IcfPrefillSources::known($source) ? $source : null,
            ];
        }

        return $clean;
    }
}
