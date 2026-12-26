<?php

declare(strict_types=1);

use App\Domains\Booking\Enums\BookingScreen;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\View;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
| The booking JSON is built by BookingScreenData,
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

    // A JSON client gets the screen in the answer to its post, with the address to show.
    $answer = $this->postJson("/book/{$slug}/details", [
        'full_name' => '',
        'phone' => '71 123 456',
        'country' => 'LB',
        'cf-turnstile-response' => 'tok',
        'website' => '',
    ])->assertOk()->assertJsonPath('screen', 'details')->assertJsonPath('url', "/book/{$slug}/details");
    $props = $answer->json('props');

    expect($props['errors'])->toHaveKey('full_name')
        ->and($props['old'])->toBe(['phone' => '71 123 456', 'full_name' => '']);

    // Shown once: the next visit to the step starts clean.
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

it('carries the chosen slot on the details and code payloads, for the summary bar', function (): void {
    [, $locations, $slug] = publicFlowSetUp(otp: true);
    $locations[0]->update(['name' => 'Hamra Clinic']);
    Queue::fake([SendBookingOtpJob::class]);
    publicFlowPickSlot($slug);

    $details = $this->getJson("/book/{$slug}/details")->assertOk()->json('props');

    expect($details['slot'])->toBe([
        'day' => 'Wed 4 Nov',
        'time' => '10:00 AM',
        'duration' => 60,
        'location' => 'Hamra Clinic',
        'changeUrl' => "/book/{$slug}/time?date=2026-11-04",
    ])->and($details['progress']['key'])->toBe('details');

    publicFlowNewDetails($slug, 'Rami Khoury', '71 123 456');
    $code = $this->getJson("/book/{$slug}/code")->assertOk()->json('props');

    expect($code['slot'])->toBe($details['slot'])
        ->and($code['maskedPhone'])->toBe('+961 71 ••• 456')
        ->and($code['progress']['key'])->toBe('code');
});

it('says how many days ahead the clinic takes bookings on the time payload', function (): void {
    [, , $slug] = publicFlowSetUp(['horizon_days' => 21]);
    test()->get("/book/{$slug}")->assertOk();
    test()->post("/book/{$slug}/type", ['patient_type' => 'new'])->assertRedirect();

    $props = $this->getJson("/book/{$slug}/time")->assertOk()->json('props');

    expect($props['horizonDays'])->toBe(21)
        ->and($props)->toHaveKey('dateShort');
});
