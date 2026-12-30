<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\IcfChart;
use App\Domains\Injuries\Support\IcfChartPrint;
use Illuminate\Support\Carbon;

function icfPrintChart(array $items, string $date = '2026-12-01', ?string $title = null, ?string $notes = null): IcfChart
{
    $chart = new IcfChart;
    $chart->forceFill(['chart_date' => Carbon::parse($date), 'title' => $title, 'notes' => $notes, 'items' => $items]);

    return $chart;
}

function icfPrintItem(string $box, string $text, ?int $qualifier = null, ?string $polarity = null, ?string $source = null, ?string $code = null): array
{
    return ['id' => uniqid('', true), 'box' => $box, 'text' => $text, 'qualifier' => $qualifier, 'polarity' => $polarity, 'code' => $code, 'source' => $source];
}

it('prints a chart with its formatted date and clean items', function (): void {
    $chart = icfPrintChart([
        icfPrintItem('activities', ' Walking ', 3, null, null, 'd450'),
        icfPrintItem('personal', '   '),
    ], '2026-07-20', 'Week 3', ' ');

    expect(IcfChartPrint::chart($chart))->toBe([
        'date' => 'Jul 20, 2026',
        'title' => 'Week 3',
        'notes' => null,
        'items' => [['box' => 'activities', 'text' => 'Walking', 'qualifier' => 3, 'polarity' => null, 'code' => 'd450']],
    ]);
});

it('pairs rated items by text, then by source, each earlier item once', function (): void {
    $first = icfPrintChart([
        icfPrintItem('activities', 'Climbing  Stairs', 4),
        icfPrintItem('participation', 'Work as a teacher', 4, null, 'profession'),
        icfPrintItem('environmental', 'Walker', 2, 'facilitator'),
        icfPrintItem('health_condition', 'Right TKR'),
        icfPrintItem('body', 'Knee pain', 3),
    ]);
    $latest = icfPrintChart([
        icfPrintItem('health_condition', 'Right TKR'),
        icfPrintItem('activities', 'climbing stairs', 1),
        icfPrintItem('participation', 'Back at school part-time', 2, null, 'profession'),
        icfPrintItem('environmental', 'Walker', 3, 'facilitator'),
        icfPrintItem('body', 'Knee pain', 3),
        icfPrintItem('body', 'Knee pain', 1),
        icfPrintItem('activities', 'Running', 4),
        icfPrintItem('activities', 'Knee pain', 2),
    ]);

    expect(IcfChartPrint::changes($first, $latest))->toBe([
        ['box' => 'activities', 'text' => 'climbing stairs', 'from' => 4, 'fromPolarity' => null, 'to' => 1, 'toPolarity' => null],
        ['box' => 'participation', 'text' => 'Back at school part-time', 'from' => 4, 'fromPolarity' => null, 'to' => 2, 'toPolarity' => null],
        ['box' => 'environmental', 'text' => 'Walker', 'from' => 2, 'fromPolarity' => 'facilitator', 'to' => 3, 'toPolarity' => 'facilitator'],
        ['box' => 'body', 'text' => 'Knee pain', 'from' => 3, 'fromPolarity' => null, 'to' => 3, 'toPolarity' => null],
    ]);
});
