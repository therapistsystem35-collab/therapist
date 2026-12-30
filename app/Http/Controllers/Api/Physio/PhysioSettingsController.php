<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Booking\Services\BookingPlanEntitlement;
use App\Domains\Exercises\Services\ExerciseVisibilityService;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Therapists\Devices\Services\DeviceSessionService;
use App\Domains\Therapists\Services\TherapistLocationService;
use App\Domains\Therapists\Services\TherapistPhotoService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Settings\PhysioSettingsData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The physio settings page (/api/physio/settings): tabs and the Profile, Practice, Reminders,
 * Exercises and Security data. Each tab's writes live in its own Physio*SettingsController.
 */
final class PhysioSettingsController
{
    public function show(
        Request $request,
        TherapistPhotoService $photos,
        StorageService $storage,
        TherapistLocationService $locations,
        DeviceSessionService $devices,
        ExerciseVisibilityService $library,
        FeatureAccessService $features,
        BookingOpenState $openState,
        BookingPlanEntitlement $bookingPlan,
    ): JsonResponse {
        $user = PhysioRecords::therapist(requireActive: true);
        $profile = $user->therapistProfile;

        return new JsonResponse(['data' => PhysioSettingsData::forUser(
            user: $user,
            section: $request->query('section'),
            photoUrl: $profile === null ? null : $photos->urlFor((int) $user->id, 128),
            storage: $profile === null ? null : $storage->getStats((int) $profile->id),
            locations: $locations->locationsForTherapistUser($user),
            devices: $devices->listForUser((int) $user->id, $request->hasSession() ? (string) $request->session()->getId() : ''),
            libraryEnabled: $library->isDefaultLibraryEnabled((int) $user->id),
            remindersEnabled: $features->hasAutomation((int) $user->id),
            bookingEnabled: (bool) config('booking.enabled') && $user->isPhysioTherapist() && $bookingPlan->allows((int) $user->id),
            bookingPaused: $openState->platformPaused(),
        )]);
    }
}
