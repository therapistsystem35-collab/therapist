<?php

declare(strict_types=1);

use App\Domains\Therapists\Actions\UpsertTherapistLocationAction;
use App\Domains\Therapists\DTO\UpsertTherapistLocationData;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

it('creates a new location when locationId is null', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $action = app(UpsertTherapistLocationAction::class);

    $result = $action->execute(new UpsertTherapistLocationData(
        therapistProfileId: (int) $profile->id,
        name: 'Downtown Clinic',
        address: '123 Main St',
        phone: '+96170123456',
        isDefault: true,
        mapsUrl: 'https://maps.google.com/?q=Downtown+Clinic',
        locationId: null,
    ));

    expect($result->wasCreated)->toBeTrue()
        ->and($result->location)->toBeInstanceOf(TherapistLocation::class)
        ->and($result->location->name)->toBe('Downtown Clinic')
        ->and($result->location->address)->toBe('123 Main St')
        ->and($result->location->phone)->toBe('+96170123456')
        ->and($result->location->is_default)->toBeTrue()
        ->and($result->location->maps_url)->toBe('https://maps.google.com/?q=Downtown+Clinic');

    expect(TherapistLocation::query()->where('therapist_profile_id', $profile->id)->count())->toBe(1);
});

it('updates an existing location when locationId is provided', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $location = TherapistLocation::create([
        'therapist_profile_id' => $profile->id,
        'name' => 'Old Name',
        'address' => 'Old Address',
        'phone' => '+96170111111',
        'is_default' => true,
    ]);

    $action = app(UpsertTherapistLocationAction::class);

    $result = $action->execute(new UpsertTherapistLocationData(
        therapistProfileId: (int) $profile->id,
        name: 'New Name',
        address: 'New Address',
        phone: '+96170999999',
        isDefault: true,
        mapsUrl: 'https://maps.google.com/?q=New',
        locationId: (int) $location->id,
    ));

    expect($result->wasCreated)->toBeFalse()
        ->and($result->location->id)->toBe($location->id)
        ->and($result->location->name)->toBe('New Name')
        ->and($result->location->address)->toBe('New Address')
        ->and($result->location->phone)->toBe('+96170999999');

    expect($location->fresh()->name)->toBe('New Name');
});

it('throws ModelNotFoundException when updating a location belonging to another therapist', function (): void {
    $user1 = User::factory()->therapist()->create();
    $profile1 = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user1->id]);

    $user2 = User::factory()->therapist()->create();
    $profile2 = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user2->id]);

    $locationOther = TherapistLocation::create([
        'therapist_profile_id' => $profile2->id,
        'name' => 'Other Clinic',
        'is_default' => true,
    ]);

    $action = app(UpsertTherapistLocationAction::class);

    $action->execute(new UpsertTherapistLocationData(
        therapistProfileId: (int) $profile1->id,
        name: 'Hacked Name',
        locationId: (int) $locationOther->id,
    ));
})->throws(ModelNotFoundException::class);
