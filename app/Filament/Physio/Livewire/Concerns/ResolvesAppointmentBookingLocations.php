<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire\Concerns;

use App\Domains\Appointments\Support\AppointmentBookingComposer;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Therapists\Services\TherapistLocationService;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

/**
 * Shared location defaults + clinic-selection gate for appointment booking hosts.
 *
 * Pure clock/location math stays on {@see AppointmentBookingComposer}.
 * Hosts keep their own time-field property names and save/authorize paths.
 */
trait ResolvesAppointmentBookingLocations
{
    public function requiresClinicLocationSelection(): bool
    {
        $userId = auth()->id();

        if ($userId === null) {
            return AppointmentBookingComposer::clinicLocationSelectionRequired(null, false);
        }

        $hasAutomation = isset($this->featureAccessService)
            && $this->featureAccessService instanceof FeatureAccessService
            ? $this->featureAccessService->hasAutomation((int) $userId)
            : app(FeatureAccessService::class)->hasAutomation((int) $userId);

        return AppointmentBookingComposer::clinicLocationSelectionRequired((int) $userId, $hasAutomation);
    }

    /**
     * The authenticated therapist's clinic locations, scoped through
     * therapistProfile.locations — never all therapist_locations rows.
     */
    #[Computed]
    public function therapistLocations(): Collection
    {
        return app(TherapistLocationService::class)
            ->locationsForTherapistUser(auth()->user())
            ->sortByDesc('is_default')
            ->values();
    }

    public function defaultTherapistLocationId(): string
    {
        return AppointmentBookingComposer::defaultLocationId($this->therapistLocations);
    }
}
