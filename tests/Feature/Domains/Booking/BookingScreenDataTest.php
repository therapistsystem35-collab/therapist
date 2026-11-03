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

it('sends back the field errors and the typed answers after a failed step', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $this->postJson("/book/{$slug}/details", [
        'full_name' => '',
        'phone' => '71 123 456',
        'country' => 'LB',
        'cf-turnstile-response' => 'tok',
        'website' => '',
    ])->assertJsonPath('redirect', "/book/{$slug}/details");

    $props = $this->getJson("/book/{$slug}/details")->assertOk()->json('props');

    expect($props['errors'])->toHaveKey('full_name')
        ->and($props['old'])->toBe(['phone' => '71 123 456', 'full_name' => '']);

    $again = $this->getJson("/book/{$slug}/details")->json('props');

    expect($again)->not->toHaveKey('errors')
        ->and($again)->not->toHaveKey('old');
});

it('adds the clinic links and the summary time as the patient reads it', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $therapist->update(['phone' => '+96171123456']);

    $landing = $this->getJson("/book/{$slug}")->assertOk()->json('props');

    expect($landing['clinicLinks'])->toBe(['call' => 'tel:+96171123456', 'whatsApp' => 'https://wa.me/96171123456']);

    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug);

    $summary = $this->getJson("/book/{$slug}/review")->assertOk()->json('props.summary');

    expect($summary['time'])->toBe('10:00')
        ->and($summary['timeLabel'])->toBe('10:00 AM');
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
