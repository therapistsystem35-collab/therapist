<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingBlockedPhone;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/*
|--------------------------------------------------------------------------
| The Booking settings endpoint answers 200 with the blocklist
|--------------------------------------------------------------------------
|
| A missing booking table (an unrun migration) made this endpoint 500. It reads the blocklist on every load, so
| this keeps that class of bug in CI.
|
*/

function settingsEndpointBlock(User $therapist, string $phone): BookingBlockedPhone
{
    return BookingBlockedPhone::query()->create([
        'therapist_id' => $therapist->id,
        'phone_hash' => app(BookingPhoneService::class)->parse($phone)->hash,
        'phone_hint' => substr((string) preg_replace('/\D/', '', $phone), -3),
        'created_at' => now(),
    ]);
}

it('answers 200 with an empty blocked_numbers list when nothing is blocked', function (): void {
    [$therapist] = acceptSetUp(capacities: [3]);

    $this->actingAs($therapist)->getJson('/api/physio/settings/booking')
        ->assertOk()
        ->assertJsonPath('data.blocked_numbers', []);
});

it('lists one blocked number by its last three digits and never the number', function (): void {
    [$therapist] = acceptSetUp(capacities: [3]);
    settingsEndpointBlock($therapist, '71 123 456');

    $response = $this->actingAs($therapist)->getJson('/api/physio/settings/booking')
        ->assertOk()
        ->assertJsonCount(1, 'data.blocked_numbers')
        ->assertJsonPath('data.blocked_numbers.0.hint', '456');

    expect($response->getContent())->not->toContain('71123456')->not->toContain('71 123 456');
});

/**
 * Two locations with different saved weeks: A open Monday to Friday 09:00 to 17:00, B open Sunday 10:00 to 14:00 only.
 *
 * @return array{0: User, 1: list<TherapistLocation>}
 */
function settingsEndpointTwoLocations(): array
{
    [$therapist, $locations] = acceptSetUp(capacities: [2, 2]);
    BookingWorkingHours::query()->where('therapist_id', $therapist->id)->delete();
    availabilityHours($therapist, $locations[0], [1, 2, 3, 4, 5], '09:00', '17:00');
    availabilityHours($therapist, $locations[1], 0, '10:00', '14:00');

    return [$therapist, $locations];
}

it('keys the hours by the very id the location is listed with, and keeps each saved week', function (): void {
    [$therapist, $locations] = settingsEndpointTwoLocations();

    $data = $this->actingAs($therapist)->getJson('/api/physio/settings/booking')->assertOk()->json('data');

    expect($data['locations'])->toHaveCount(2);

    foreach ($data['locations'] as $listed) {
        expect($data['hours'])->toHaveKey($listed['id']);
    }

    [$a, $b] = array_map(
        fn (array $listed): int => EncryptedId::decode($listed['id']),
        $data['locations'],
    );
    expect([$a, $b])->toEqualCanonicalizing([$locations[0]->id, $locations[1]->id]);

    $idOf = fn (int $locationId): string => collect($data['locations'])
        ->first(fn (array $listed): bool => EncryptedId::decode($listed['id']) === $locationId)['id'];

    $weekA = $data['hours'][$idOf($locations[0]->id)];
    expect(array_map('strval', array_keys($weekA)))->toEqualCanonicalizing(['1', '2', '3', '4', '5']);
    foreach ($weekA as $ranges) {
        expect($ranges)->toBe([['start' => '09:00', 'end' => '17:00']]);
    }

    $weekB = $data['hours'][$idOf($locations[1]->id)];
    expect($weekB[0])->toBe([['start' => '10:00', 'end' => '14:00']]);
    expect($weekB[6] ?? [])->toBe([]);
});

it('lists a time off block of one location with that location id string', function (): void {
    [$therapist, $locations] = settingsEndpointTwoLocations();
    BookingBlock::factory()->forLocation($locations[0]->id)->create(['therapist_id' => $therapist->id]);

    $data = $this->actingAs($therapist)->getJson('/api/physio/settings/booking')->assertOk()->json('data');

    expect($data['blocks'])->toHaveCount(1);
    $listed = collect($data['locations'])->first(fn (array $row): bool => EncryptedId::decode($row['id']) === $locations[0]->id);
    expect($data['blocks'][0]['location_id'])->toBe($listed['id']);
});

it('saves the settings it just returned without changing the working hours', function (): void {
    [$therapist] = settingsEndpointTwoLocations();
    $rows = fn (): array => BookingWorkingHours::query()
        ->where('therapist_id', $therapist->id)
        ->orderBy('therapist_location_id')->orderBy('weekday')
        ->get(['therapist_location_id', 'weekday', 'start_time', 'end_time'])
        ->toArray();
    $before = $rows();
    expect($before)->toHaveCount(6);

    $data = $this->actingAs($therapist)->getJson('/api/physio/settings/booking')->assertOk()->json('data');

    $this->putJson('/api/physio/settings/booking', [
        'form' => $data['form'],
        'locations' => $data['locations'],
        'hours' => $data['hours'],
    ])->assertOk();

    expect($rows())->toBe($before);
});

it('refuses to enable booking with every offered location closed and saves nothing', function (): void {
    [$therapist] = settingsEndpointTwoLocations();
    $rows = fn (): array => BookingWorkingHours::query()->where('therapist_id', $therapist->id)
        ->orderBy('therapist_location_id')->orderBy('weekday')
        ->get(['therapist_location_id', 'weekday', 'start_time', 'end_time'])->toArray();
    $before = $rows();

    $data = $this->actingAs($therapist)->getJson('/api/physio/settings/booking')->assertOk()->json('data');

    $this->putJson('/api/physio/settings/booking', [
        'form' => [...$data['form'], 'enabled' => true],
        'locations' => $data['locations'],
        'hours' => array_map(fn (): array => [], $data['hours']),
    ])->assertStatus(422)->assertJsonValidationErrors('enabled');

    expect($rows())->toBe($before);
});
