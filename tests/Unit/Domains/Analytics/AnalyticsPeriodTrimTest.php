<?php

declare(strict_types=1);

use App\Domains\Analytics\Services\AnalyticsService;
use ReflectionClass;

/**
 * @param  list<string>  $labels
 * @param  array<string, list<int>>  $datasets
 * @return array{labels: list<string>, datasets: array<string, list<int>>, sparse: bool}
 */
function trimPeriodSeriesForTest(array $labels, array $datasets): array
{
    $reflection = new ReflectionClass(AnalyticsService::class);
    $service = $reflection->newInstanceWithoutConstructor();
    $method = $reflection->getMethod('trimPeriodSeries');
    $method->setAccessible(true);

    /** @var array{labels: list<string>, datasets: array<string, list<int>>, sparse: bool} $result */
    $result = $method->invoke($service, $labels, $datasets);

    return $result;
}

it('trims trailing empty buckets and keeps one breathing column', function () {
    $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'];
    $datasets = [
        'opened' => [10, 0, 0, 0, 0, 0],
        'closed' => [8, 0, 0, 0, 0, 0],
    ];

    $result = trimPeriodSeriesForTest($labels, $datasets);

    expect($result['labels'])->toBe(['Jan', 'Feb'])
        ->and($result['datasets']['opened'])->toBe([10, 0])
        ->and($result['datasets']['closed'])->toBe([8, 0])
        ->and($result['sparse'])->toBeTrue();
});

it('marks series as not sparse when four or more labels remain', function () {
    $labels = ['Jun 01', 'Jun 02', 'Jun 03', 'Jun 04', 'Jun 05'];
    $datasets = [
        'booked' => [1, 2, 3, 4, 0],
        'completed' => [1, 1, 2, 3, 0],
    ];

    $result = trimPeriodSeriesForTest($labels, $datasets);

    expect($result['labels'])->toHaveCount(5)
        ->and($result['sparse'])->toBeFalse();
});
