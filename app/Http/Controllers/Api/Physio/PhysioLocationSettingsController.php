<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\DTO\UpsertTherapistLocationData;
use App\Domains\Therapists\Exceptions\CannotDeleteDefaultLocationException;
use App\Domains\Therapists\Exceptions\CannotDeleteLastLocationException;
use App\Domains\Therapists\Exceptions\LocationHasFutureAppointmentsException;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Requests\TherapistLocationRules;
use App\Domains\Therapists\Services\TherapistLocationService;
use App\Domains\Therapists\Support\GoogleMapsUrlParser;
use App\Domains\Users\Models\User;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Settings\LocationPinData;
use App\Http\Data\Physio\Settings\SettingsLocationData;
use App\Http\Data\Physio\Settings\SettingsLocationsData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Clinic locations of the physio settings (Practice tab). Every write answers the refreshed list.
 * Another therapist's location is a 404; a location that can't be removed is a 422 on `location`.
 */
final class PhysioLocationSettingsController
{
    public function __construct(private readonly TherapistLocationService $locations) {}

    public function store(Request $request): JsonResponse
    {
        return $this->save($request, null)->setStatusCode(201);
    }

    public function update(Request $request, string $location): JsonResponse
    {
        return $this->save($request, EncryptedId::decode($location));
    }

    public function destroy(string $location): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $row = $this->owned($user, EncryptedId::decode($location));
        Gate::authorize('delete', $row);

        try {
            $this->locations->delete($row);
        } catch (CannotDeleteLastLocationException|CannotDeleteDefaultLocationException|LocationHasFutureAppointmentsException $e) {
            throw ValidationException::withMessages(['location' => $e->getMessage()]);
        }

        return $this->list($user);
    }

    public function makeDefault(string $location): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $row = $this->owned($user, EncryptedId::decode($location));
        Gate::authorize('update', $row);
        $this->locations->setDefault($row);

        return $this->list($user);
    }

    /** Reads a pin from a Google Maps link; an empty, too long or rate-limited link reads as no pin. */
    public function pin(Request $request, GoogleMapsUrlParser $parser): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $url = trim((string) $request->input('maps_url', ''));

        if ($url === '' || mb_strlen($url) > TherapistLocationRules::MAPS_URL_MAX_LENGTH
            || ! RateLimiter::attempt('physio-location-maps-pin:'.$user->id, 30, fn (): bool => true, 60)) {
            return new JsonResponse(['data' => LocationPinData::forParsed(null)]);
        }

        return new JsonResponse(['data' => LocationPinData::forParsed($parser->parse($url))]);
    }

    private function save(Request $request, ?int $locationId): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $profile = $user->therapistProfile;
        abort_if($profile === null, 403);

        if ($locationId !== null) {
            Gate::authorize('update', $this->owned($user, $locationId));
        } else {
            Gate::authorize('create', TherapistLocation::class);
        }

        $data = $request->validate(TherapistLocationRules::rules());

        $this->locations->upsert(new UpsertTherapistLocationData(
            therapistProfileId: (int) $profile->id,
            name: (string) $data['name'],
            address: ($data['address'] ?? '') !== '' ? (string) $data['address'] : null,
            phone: ($data['phone'] ?? '') !== '' ? (string) $data['phone'] : null,
            isDefault: (bool) ($data['is_default'] ?? false),
            mapsUrl: ($data['maps_url'] ?? '') !== '' ? (string) $data['maps_url'] : null,
            locationId: $locationId,
            latitude: ($data['latitude'] ?? '') !== '' ? (string) $data['latitude'] : null,
            longitude: ($data['longitude'] ?? '') !== '' ? (string) $data['longitude'] : null,
        ));

        return $this->list($user);
    }

    private function list(User $user): JsonResponse
    {
        return new JsonResponse(['data' => new SettingsLocationsData(SettingsLocationData::forLocations($this->locations->locationsForTherapistUser($user)))]);
    }

    /** The location `$locationId` of this therapist; 404 for anyone else's. */
    private function owned(User $user, int $locationId): TherapistLocation
    {
        $location = $this->locations->find($locationId);
        $profileId = $user->therapistProfile?->id;
        abort_if($location === null || $profileId === null || (int) $location->therapist_profile_id !== (int) $profileId, 404);

        return $location;
    }
}
