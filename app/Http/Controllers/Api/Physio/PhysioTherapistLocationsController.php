<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Support\AppointmentBookingComposer;
use App\Domains\Appointments\Support\AppointmentReminderEligibility;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Services\TherapistLocationService;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioTherapistLocationsController extends Controller
{
    public function __invoke(
        Request $request,
        TherapistLocationService $locations,
        AppointmentReminderEligibility $reminderEligibility,
    ): JsonResponse {
        Gate::authorize('viewAny', TherapistLocation::class);

        /** @var User $user */
        $user = $request->user();
        $rows = $locations->locationsForTherapistUser($user)
            ->sortByDesc('is_default')
            ->values();

        $userId = (int) $user->id;

        return response()->json([
            'data' => $rows->map(static fn ($location): array => [
                'id' => EncryptedId::encode((int) $location->id),
                'name' => (string) $location->name,
                'is_default' => (bool) $location->is_default,
            ])->all(),
            'meta' => [
                'clinic_location_required' => AppointmentBookingComposer::clinicLocationSelectionRequired(
                    $userId,
                    $reminderEligibility->sendsReminders($userId),
                ),
                'default_location_id' => ($default = AppointmentBookingComposer::defaultLocationId($rows)) !== ''
                    ? EncryptedId::encode((int) $default)
                    : null,
            ],
        ]);
    }
}
