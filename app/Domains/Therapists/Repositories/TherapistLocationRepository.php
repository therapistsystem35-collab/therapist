<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Repositories;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Interface\Repositories\ITherapistLocationRepository;
use App\Domains\Therapists\Models\TherapistLocation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class TherapistLocationRepository implements ITherapistLocationRepository
{
    public function allForProfile(int $therapistProfileId): Collection
    {
        return TherapistLocation::query()
            ->where('therapist_profile_id', $therapistProfileId)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();
    }

    public function find(int $id): ?TherapistLocation
    {
        return TherapistLocation::query()->find($id);
    }

    public function create(int $therapistProfileId, array $data): TherapistLocation
    {
        return TherapistLocation::query()->create([
            'therapist_profile_id' => $therapistProfileId,
            ...$data,
        ]);
    }

    public function update(TherapistLocation $location, array $data): TherapistLocation
    {
        $location->update($data);

        return $location->fresh();
    }

    public function delete(TherapistLocation $location): void
    {
        $location->delete();
    }

    public function setDefault(TherapistLocation $location): void
    {
        DB::transaction(function () use ($location): void {
            TherapistLocation::query()
                ->where('therapist_profile_id', $location->therapist_profile_id)
                ->lockForUpdate()
                ->get();

            TherapistLocation::query()
                ->where('therapist_profile_id', $location->therapist_profile_id)
                ->whereKeyNot($location->id)
                ->where('is_default', true)
                ->update(['is_default' => false]);

            $location->forceFill(['is_default' => true])->save();
        });
    }

    public function hasFutureAppointments(TherapistLocation $location): bool
    {
        return AppointmentSchedule::query()
            ->where('therapist_location_id', $location->id)
            ->whereDate('date', '>=', today()->toDateString())
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->exists();
    }
}
