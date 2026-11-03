<?php

declare(strict_types=1);

use App\Domains\Booking\Enums\BookingScreen;
use Illuminate\Support\Facades\View;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
| Track A (8-react-only-frontend-plan.md): the booking JSON is built by BookingScreenData,
| never by rendering a view. BookingSnapshotTest pins the exact payloads.
*/

it('answers a JSON client without rendering any view', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [1, 1]);

    View::shouldReceive('make')->never();
    View::shouldReceive('share')->zeroOrMoreTimes();

    $this->getJson("/book/{$slug}")
        ->assertOk()
        ->assertJsonPath('screen', 'landing');
    $this->getJson('/book/does-not-exist')
        ->assertNotFound()
        ->assertJsonPath('screen', 'inactive');
});

it('has one screen for every recorded booking snapshot', function (): void {
    $recorded = array_map(
        static fn (string $file): string => json_decode((string) file_get_contents($file), true)['json']['screen'],
        array_filter(
            glob(__DIR__.'/Snapshots/*.en.json') ?: [],
            static fn (string $file): bool => ! str_ends_with($file, '/copy.en.json'),
        ),
    );

    $missing = array_diff(array_unique($recorded), array_column(BookingScreen::cases(), 'value'));

    expect($missing)->toBe([]);
});
