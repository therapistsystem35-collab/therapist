<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\DTO\TherapistLocationData;
use App\Domains\Therapists\Exceptions\CannotDeleteDefaultLocationException;
use App\Domains\Therapists\Exceptions\CannotDeleteLastLocationException;
use App\Domains\Therapists\Exceptions\LocationHasFutureAppointmentsException;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Services\TherapistLocationService;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Http;

function therapistLocationService(): TherapistLocationService
{
    return app(TherapistLocationService::class);
}

function createLocation(
    int $therapistProfileId,
    string $name,
    bool $isDefault = false,
    ?string $address = 'Clinic address',
    ?string $phone = '+96171111222',
): TherapistLocation {
    return TherapistLocation::query()->create([
        'therapist_profile_id' => $therapistProfileId,
        'name' => $name,
        'address' => $address,
        'phone' => $phone,
        'is_default' => $isDefault,
    ]);
}

it('creates a therapist location', function (): void {
    $profile = makeTherapistProfile();

    $location = therapistLocationService()->create(
        (int) $profile->id,
        new TherapistLocationData(
            name: ' Main Clinic ',
            address: ' Beirut ',
            phone: ' +96170001111 ',
            isDefault: false,
            mapsUrl: ' https://maps.google.com/?q=Beirut ',
        ),
    );

    expect($location->name)->toBe('Main Clinic')
        ->and($location->address)->toBe('Beirut')
        ->and($location->phone)->toBe('+96170001111')
        ->and($location->maps_url)->toBe('https://maps.google.com/?q=Beirut')
        ->and($location->is_default)->toBeTrue();
});

it('updates a therapist location', function (): void {
    $profile = makeTherapistProfile();
    $location = createLocation((int) $profile->id, 'Old Clinic', true, 'Old address', '+96170000001');

    $updated = therapistLocationService()->update(
        $location,
        new TherapistLocationData(
            name: ' New Clinic ',
            address: ' New address ',
            phone: ' ',
            isDefault: false,
            mapsUrl: '   ',
        ),
    );

    expect($updated->name)->toBe('New Clinic')
        ->and($updated->address)->toBe('New address')
        ->and($updated->phone)->toBeNull()
        ->and($updated->maps_url)->toBeNull()
        ->and($updated->is_default)->toBeTrue();
});

it('deletes a non-default location with no future appointments', function (): void {
    $profile = makeTherapistProfile();
    $default = createLocation((int) $profile->id, 'Main Clinic', true);
    $secondary = createLocation((int) $profile->id, 'Branch Clinic');

    therapistLocationService()->delete($secondary);

    expect(TherapistLocation::query()->find($secondary->id))->toBeNull()
        ->and(TherapistLocation::query()->findOrFail($default->id)->is_default)->toBeTrue();
});

it('blocks deleting the last remaining location', function (): void {
    $profile = makeTherapistProfile();
    $location = createLocation((int) $profile->id, 'Main Clinic', true);

    expect(fn () => therapistLocationService()->delete($location))
        ->toThrow(CannotDeleteLastLocationException::class);
});

it('blocks deleting a location with future appointments', function (): void {
    $profile = makeTherapistProfile();
    $location = createLocation((int) $profile->id, 'Branch Clinic');
    createLocation((int) $profile->id, 'Main Clinic', true);
    $patient = makePatient((int) $profile->user_id);

    AppointmentSchedule::factory()
        ->scheduled()
        ->clinic()
        ->create([
            'therapist_id' => $profile->user_id,
            'patient_id' => $patient->id,
            'date' => now()->addDay()->toDateString(),
            'location_type' => AppointmentLocationType::Clinic->value,
            'therapist_location_id' => $location->id,
        ]);

    expect(fn () => therapistLocationService()->delete($location))
        ->toThrow(LocationHasFutureAppointmentsException::class);
});

it('blocks deleting the default location until another default is chosen', function (): void {
    $profile = makeTherapistProfile();
    $location = createLocation((int) $profile->id, 'Main Clinic', true);
    createLocation((int) $profile->id, 'Branch Clinic');

    expect(fn () => therapistLocationService()->delete($location))
        ->toThrow(CannotDeleteDefaultLocationException::class);
});

it('sets a new default location and unsets the prior one', function (): void {
    $profile = makeTherapistProfile();
    $first = createLocation((int) $profile->id, 'Main Clinic', true);
    $second = createLocation((int) $profile->id, 'Branch Clinic');

    $updatedDefault = therapistLocationService()->setDefault($second);

    expect($updatedDefault->is_default)->toBeTrue()
        ->and($first->fresh()->is_default)->toBeFalse()
        ->and($second->fresh()->is_default)->toBeTrue();
});

it('returns locations and the default location for a therapist user', function (): void {
    $profile = makeTherapistProfile();
    $user = $profile->user()->firstOrFail();
    $default = createLocation((int) $profile->id, 'Main Clinic', true);
    $secondary = createLocation((int) $profile->id, 'Branch Clinic');

    $locations = therapistLocationService()->locationsForTherapistUser($user);
    $defaultLocation = therapistLocationService()->defaultLocationForTherapistUser($user);

    expect($locations)->toBeInstanceOf(Collection::class)
        ->and($locations->modelKeys())->toEqualCanonicalizing([$default->id, $secondary->id])
        ->and($defaultLocation?->id)->toBe($default->id);
});

it('returns an empty collection and no default for a user without a therapist profile', function (): void {
    $user = User::factory()->create();

    $locations = therapistLocationService()->locationsForTherapistUser($user);
    $defaultLocation = therapistLocationService()->defaultLocationForTherapistUser($user);

    expect($locations)->toBeInstanceOf(Collection::class)
        ->and($locations)->toHaveCount(0)
        ->and($defaultLocation)->toBeNull();
});

it('fills coordinates from a pasted link when none were captured', function (): void {
    Http::preventStrayRequests();
    $profile = makeTherapistProfile();

    $location = therapistLocationService()->create(
        (int) $profile->id,
        new TherapistLocationData(
            name: 'Hamra Clinic',
            address: null,
            phone: null,
            isDefault: false,
            mapsUrl: 'https://www.google.com/maps/@33.8959203,35.4784300,17z',
        ),
    );

    expect($location->maps_url)->toBe('https://www.google.com/maps/@33.8959203,35.4784300,17z')
        ->and((string) $location->latitude)->toBe('33.8959203')
        ->and((string) $location->longitude)->toBe('35.4784300');
});

it('never lets a parsed link overwrite captured coordinates', function (): void {
    Http::preventStrayRequests();
    $profile = makeTherapistProfile();

    $location = therapistLocationService()->create(
        (int) $profile->id,
        new TherapistLocationData(
            name: 'Hamra Clinic',
            address: null,
            phone: null,
            isDefault: false,
            mapsUrl: 'https://maps.google.com/?q=33.9000000,35.5000000',
            latitude: '33.8959203',
            longitude: '35.4784300',
        ),
    );

    expect($location->maps_url)->toBe('https://maps.google.com/?q=33.9000000,35.5000000')
        ->and((string) $location->latitude)->toBe('33.8959203')
        ->and((string) $location->longitude)->toBe('35.4784300');
});

it('keeps an unparseable link and leaves coordinates empty', function (): void {
    Http::preventStrayRequests();
    $profile = makeTherapistProfile();

    $location = therapistLocationService()->create(
        (int) $profile->id,
        new TherapistLocationData(
            name: 'Hamra Clinic',
            address: null,
            phone: null,
            isDefault: false,
            mapsUrl: 'https://maps.google.com/?q=Hamra+Street',
        ),
    );

    expect($location->maps_url)->toBe('https://maps.google.com/?q=Hamra+Street')
        ->and($location->latitude)->toBeNull()
        ->and($location->longitude)->toBeNull();
});

it('resolves a short link on save and stores the parsed coordinates', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'maps.app.goo.gl/*' => Http::response('', 302, [
            'Location' => 'https://www.google.com/maps/place/Clinic/@33.8959203,35.4784300,17z',
        ]),
    ]);
    $profile = makeTherapistProfile();

    $location = therapistLocationService()->create(
        (int) $profile->id,
        new TherapistLocationData(
            name: 'Hamra Clinic',
            address: null,
            phone: null,
            isDefault: false,
            mapsUrl: 'https://maps.app.goo.gl/HamraListing',
        ),
    );

    // The raw short link is what is stored and sent; only the pin is derived.
    expect($location->maps_url)->toBe('https://maps.app.goo.gl/HamraListing')
        ->and((string) $location->latitude)->toBe('33.8959203')
        ->and((string) $location->longitude)->toBe('35.4784300');
});

it('re-derives a link-derived pin when the link changes', function (): void {
    Http::preventStrayRequests();
    $profile = makeTherapistProfile();
    $location = createLocation((int) $profile->id, 'Hamra Clinic', true);
    $location->forceFill([
        'maps_url' => 'https://maps.google.com/?q=33.8959203,35.4784300',
        'latitude' => '33.8959203',
        'longitude' => '35.4784300',
    ])->save();

    // The draft round-trips the stored pin, exactly as the modal does.
    $updated = therapistLocationService()->update($location->fresh(), new TherapistLocationData(
        name: 'Hamra Clinic',
        address: null,
        phone: null,
        isDefault: true,
        mapsUrl: 'https://maps.google.com/?q=33.9100000,35.5100000',
        latitude: '33.8959203',
        longitude: '35.4784300',
    ));

    expect((string) $updated->latitude)->toBe('33.9100000')
        ->and((string) $updated->longitude)->toBe('35.5100000');
});

it('clears a link-derived pin when the link is removed', function (): void {
    Http::preventStrayRequests();
    $profile = makeTherapistProfile();
    $location = createLocation((int) $profile->id, 'Hamra Clinic', true);
    $location->forceFill([
        'maps_url' => 'https://maps.google.com/?q=33.8959203,35.4784300',
        'latitude' => '33.8959203',
        'longitude' => '35.4784300',
    ])->save();

    $updated = therapistLocationService()->update($location->fresh(), new TherapistLocationData(
        name: 'Hamra Clinic',
        address: null,
        phone: null,
        isDefault: true,
        mapsUrl: null,
        latitude: '33.8959203',
        longitude: '35.4784300',
    ));

    expect($updated->maps_url)->toBeNull()
        ->and($updated->latitude)->toBeNull()
        ->and($updated->longitude)->toBeNull();
});

it('keeps a captured pin when the link changes', function (): void {
    Http::preventStrayRequests();
    $profile = makeTherapistProfile();
    $location = createLocation((int) $profile->id, 'Hamra Clinic', true);
    $location->forceFill([
        'maps_url' => 'https://maps.google.com/?q=33.9000000,35.5000000',
        'latitude' => '33.8959203',
        'longitude' => '35.4784300',
    ])->save();

    $updated = therapistLocationService()->update($location->fresh(), new TherapistLocationData(
        name: 'Hamra Clinic',
        address: null,
        phone: null,
        isDefault: true,
        mapsUrl: 'https://maps.google.com/?q=33.9100000,35.5100000',
        latitude: '33.8959203',
        longitude: '35.4784300',
    ));

    expect((string) $updated->latitude)->toBe('33.8959203')
        ->and((string) $updated->longitude)->toBe('35.4784300');
});

it('keeps a pin captured in the same edit that changes the link', function (): void {
    Http::preventStrayRequests();
    $profile = makeTherapistProfile();
    $location = createLocation((int) $profile->id, 'Hamra Clinic', true);
    $location->forceFill([
        'maps_url' => 'https://maps.google.com/?q=33.8959203,35.4784300',
        'latitude' => '33.8959203',
        'longitude' => '35.4784300',
    ])->save();

    $updated = therapistLocationService()->update($location->fresh(), new TherapistLocationData(
        name: 'Hamra Clinic',
        address: null,
        phone: null,
        isDefault: true,
        mapsUrl: 'https://maps.google.com/?q=33.9100000,35.5100000',
        latitude: '33.8800000',
        longitude: '35.4700000',
    ));

    expect((string) $updated->latitude)->toBe('33.8800000')
        ->and((string) $updated->longitude)->toBe('35.4700000');
});
