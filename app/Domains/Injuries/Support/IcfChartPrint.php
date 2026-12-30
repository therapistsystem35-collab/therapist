<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Support;

use App\Core\Export\PrintText;
use App\Domains\Injuries\Models\IcfChart;

/**
 * An ICF chart as the print templates take it (resources/js/print/components/IcfDiagram.tsx): the chart, and the
 * qualifier changes between a first and a later chart. Used by the chart's own PDF and by the case report.
 *
 * Two charts' items are matched within a box: by the same text (case and spaces ignored), else by the same
 * prefill source. Only rated items are compared. The page's compare view matches the same way (icfModel.ts).
 */
final class IcfChartPrint
{
    /**
     * @return array{date: string, title: string|null, notes: string|null, items: list<array{box: string, text: string, qualifier: int|null, polarity: string|null, code: string|null}>}
     */
    public static function chart(IcfChart $chart): array
    {
        return [
            'date' => $chart->chart_date->format('M d, Y'),
            'title' => PrintText::text($chart->title),
            'notes' => PrintText::text($chart->notes),
            'items' => array_map(static fn (array $item): array => [
                'box' => $item['box'],
                'text' => $item['text'],
                'qualifier' => $item['qualifier'],
                'polarity' => $item['polarity'],
                'code' => $item['code'],
            ], $chart->cleanItems()),
        ];
    }

    /**
     * Every rated item of `$latest` that `$first` also has, in `$latest`'s order, with both qualifiers.
     *
     * @return list<array{box: string, text: string, from: int|null, fromPolarity: string|null, to: int|null, toPolarity: string|null}>
     */
    public static function changes(IcfChart $first, IcfChart $latest): array
    {
        $pairs = self::match($first->cleanItems(), $latest->cleanItems());

        return array_map(static fn (array $pair): array => [
            'box' => $pair[1]['box'],
            'text' => $pair[1]['text'],
            'from' => $pair[0]['qualifier'],
            'fromPolarity' => $pair[0]['polarity'],
            'to' => $pair[1]['qualifier'],
            'toPolarity' => $pair[1]['polarity'],
        ], $pairs);
    }

    /**
     * Pairs [earlier item, later item] of the rated boxes. An earlier item pairs once.
     *
     * @param  list<array{id: string, box: string, text: string, qualifier: int|null, polarity: string|null, code: string|null, source: string|null}>  $earlier
     * @param  list<array{id: string, box: string, text: string, qualifier: int|null, polarity: string|null, code: string|null, source: string|null}>  $later
     * @return list<array{0: array{id: string, box: string, text: string, qualifier: int|null, polarity: string|null, code: string|null, source: string|null}, 1: array{id: string, box: string, text: string, qualifier: int|null, polarity: string|null, code: string|null, source: string|null}}>
     */
    public static function match(array $earlier, array $later): array
    {
        $used = [];
        $pairs = [];
        foreach ($later as $item) {
            if (! IcfItems::rated($item['box'])) {
                continue;
            }
            $found = self::find($earlier, $used, $item, static fn (array $other): bool => self::sameText($other['text'], $item['text']))
                ?? ($item['source'] !== null ? self::find($earlier, $used, $item, static fn (array $other): bool => $other['source'] === $item['source']) : null);
            if ($found !== null) {
                $used[$found] = true;
                $pairs[] = [$earlier[$found], $item];
            }
        }

        return $pairs;
    }

    /**
     * @param  list<array{id: string, box: string, text: string, qualifier: int|null, polarity: string|null, code: string|null, source: string|null}>  $items
     * @param  array<int, true>  $used
     * @param  array{box: string}  $item
     * @param  callable(array{id: string, box: string, text: string, qualifier: int|null, polarity: string|null, code: string|null, source: string|null}): bool  $same
     */
    private static function find(array $items, array $used, array $item, callable $same): ?int
    {
        foreach ($items as $index => $other) {
            if (! isset($used[$index]) && $other['box'] === $item['box'] && $same($other)) {
                return $index;
            }
        }

        return null;
    }

    private static function sameText(string $a, string $b): bool
    {
        $normal = static fn (string $text): string => mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($text)));

        return $normal($a) === $normal($b);
    }
}
