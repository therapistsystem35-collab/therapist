<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Support\AnalyticsSeriesMath;

it('takes the middle value, or the mean of the two middle values', function (): void {
    expect(AnalyticsSeriesMath::medianOf([3.0, 1.0, 2.0]))->toBe(2.0)
        ->and(AnalyticsSeriesMath::medianOf([4.0, 1.0, 3.0, 2.0]))->toBe(2.5);
});

it('finds the median value from a value => frequency map', function (): void {
    expect(AnalyticsSeriesMath::medianFromCounts([0 => 2, 3 => 1, 7 => 4]))->toBe(7)
        ->and(AnalyticsSeriesMath::medianFromCounts([5 => 1, 1 => 1]))->toBe(1)
        ->and(AnalyticsSeriesMath::medianFromCounts([2 => 0]))->toBeNull();
});

it('labels hours on a 12 hour clock', function (): void {
    expect(AnalyticsSeriesMath::formatHourLabel(9))->toBe('9am')
        ->and(AnalyticsSeriesMath::formatHourLabel(12))->toBe('12pm')
        ->and(AnalyticsSeriesMath::formatHourLabel(17))->toBe('5pm');
});

it('marks a peak only when one bucket alone holds the highest count', function (): void {
    expect(AnalyticsSeriesMath::uniquePeakMeta([1, 5, 2]))->toBe(['peak_index' => 1, 'peak_value' => 5])
        ->and(AnalyticsSeriesMath::uniquePeakMeta([5, 1, 5]))->toBe(['peak_index' => -1, 'peak_value' => 5])
        ->and(AnalyticsSeriesMath::uniquePeakMeta([0, 0]))->toBe(['peak_index' => -1, 'peak_value' => 0])
        ->and(AnalyticsSeriesMath::uniquePeakMeta([]))->toBe(['peak_index' => -1, 'peak_value' => 0]);
});

it('expands short weekday labels', function (): void {
    expect(AnalyticsSeriesMath::expandWeekdayLabel('Wed'))->toBe('Wednesday')
        ->and(AnalyticsSeriesMath::expandWeekdayLabel('x'))->toBe('');
});

it('signs the count trend and treats no change as positive', function (): void {
    expect(AnalyticsSeriesMath::countTrendDelta(7, 4))->toBe(['label' => '+3', 'positive' => true])
        ->and(AnalyticsSeriesMath::countTrendDelta(2, 5))->toBe(['label' => '-3', 'positive' => false])
        ->and(AnalyticsSeriesMath::countTrendDelta(4, 4))->toBe(['label' => '0', 'positive' => true]);
});

it('rounds a percentage and returns null for an empty whole', function (): void {
    expect(AnalyticsSeriesMath::percentOrNull(1, 3))->toBe(33)
        ->and(AnalyticsSeriesMath::percentOrNull(2, 3))->toBe(67)
        ->and(AnalyticsSeriesMath::percentOrNull(1, 0))->toBeNull();
});

it('maps a no-show rate to its heat level', function (): void {
    expect(AnalyticsSeriesMath::noShowLevel(null))->toBe(0)
        ->and(AnalyticsSeriesMath::noShowLevel(0))->toBe(1)
        ->and(AnalyticsSeriesMath::noShowLevel(14))->toBe(2)
        ->and(AnalyticsSeriesMath::noShowLevel(15))->toBe(3)
        ->and(AnalyticsSeriesMath::noShowLevel(29))->toBe(3)
        ->and(AnalyticsSeriesMath::noShowLevel(30))->toBe(4);
});
