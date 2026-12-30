<?php

declare(strict_types=1);

use App\Domains\Injuries\Support\IcfItems;

it('keeps known boxes and trimmed text, in order', function (): void {
    $items = IcfItems::normalize([
        ['id' => 'a', 'box' => 'activities', 'text' => '  Climbing stairs ', 'qualifier' => 4, 'polarity' => null, 'code' => ' d4551 ', 'source' => 'activities_personal'],
        ['id' => 'b', 'box' => 'nowhere', 'text' => 'Lost'],
        ['id' => 'c', 'box' => 'body', 'text' => '   '],
        'not an item',
        ['id' => 'd', 'box' => 'environmental', 'text' => 'Walker', 'qualifier' => '3', 'polarity' => 'facilitator', 'code' => '', 'source' => 'made_up'],
    ]);

    expect($items)->toBe([
        ['id' => 'a', 'box' => 'activities', 'text' => 'Climbing stairs', 'qualifier' => 4, 'polarity' => null, 'code' => 'd4551', 'source' => 'activities_personal'],
        ['id' => 'd', 'box' => 'environmental', 'text' => 'Walker', 'qualifier' => 3, 'polarity' => 'facilitator', 'code' => null, 'source' => null],
    ]);
});

it('drops a qualifier or polarity the box does not take', function (): void {
    $items = IcfItems::normalize([
        ['id' => 'a', 'box' => 'health_condition', 'text' => 'Right TKR', 'qualifier' => 2, 'polarity' => 'barrier'],
        ['id' => 'b', 'box' => 'personal', 'text' => 'Motivated', 'qualifier' => 1],
        ['id' => 'c', 'box' => 'body', 'text' => 'Knee pain', 'qualifier' => 2, 'polarity' => 'facilitator'],
        ['id' => 'd', 'box' => 'participation', 'text' => 'Work', 'qualifier' => 7],
    ]);

    expect(array_map(static fn (array $item): array => [$item['qualifier'], $item['polarity']], $items))->toBe([
        [null, null],
        [null, null],
        [2, null],
        [null, null],
    ]);
});

it('gives an item without an id one', function (): void {
    expect(IcfItems::normalize([['box' => 'body', 'text' => 'Pain']])[0]['id'])->toBe('item-1')
        ->and(IcfItems::normalize('not a list'))->toBe([]);
});

it('explains a qualifier or polarity in the wrong box', function (array $item, ?string $reason): void {
    expect(IcfItems::invalidReason($item))->toBe($reason);
})->with([
    'rated body' => [['box' => 'body', 'qualifier' => 2], null],
    'environmental barrier' => [['box' => 'environmental', 'qualifier' => 3, 'polarity' => 'barrier'], null],
    'qualified condition' => [['box' => 'health_condition', 'qualifier' => 1], 'This box takes no qualifier.'],
    'qualified personal factor' => [['box' => 'personal', 'qualifier' => 0], 'This box takes no qualifier.'],
    'activity facilitator' => [['box' => 'activities', 'polarity' => 'facilitator'], 'Only environmental factors are barriers or facilitators.'],
    'unknown box' => [['box' => 'elsewhere', 'qualifier' => 9], null],
]);
