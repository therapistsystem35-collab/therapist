<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Actions\CreateTherapistLocationAction;
use App\Domains\Therapists\Actions\DeleteTherapistLocationAction;
use App\Domains\Therapists\Actions\SetDefaultTherapistLocationAction;
use App\Domains\Therapists\Actions\UpdateTherapistLocationAction;
use App\Domains\Therapists\DTO\TherapistLocationData;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Services\TherapistLocationService;
use App\Domains\Users\Models\User;
use App\Http\Requests\Api\StorePhysioLocationRequest;
use App\Http\Requests\Api\UpdatePhysioLocationRequest;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioSettingsLocationsController extends Controller
{
    public function index(Request $request, TherapistLocationService $locations): JsonResponse
    {
        Gate::authorize('viewAny', TherapistLocation::class);

        /** @var User $user */
        $user = $request->user();
        $rows = $locations->locationsForTherapistUser($user)
            ->sortByDesc('is_default')
            ->values();

        return response()->json([
            'data' => $rows->map(fn (TherapistLocation $location): array => $this->payload($location))->all(),
        ]);
    }

    public function store(
        StorePhysioLocationRequest $request,
        CreateTherapistLocationAction $action,
    ): JsonResponse {
        Gate::authorize('create', TherapistLocation::class);

        /** @var User $user */
        $user = $request->user();
        $profile = $user->therapistProfile;
        abort_if($profile === null, 404, 'Therapist profile not found.');

        $validated = $request->validated();
        $location = $action->execute((int) $profile->id, new TherapistLocationData(
            name: (string) $validated['name'],
            address: isset($validated['address']) ? (string) $validated['address'] : null,
            phone: isset($validated['phone']) ? (string) $validated['phone'] : null,
            isDefault: (bool) ($validated['is_default'] ?? false),
        ));

        return response()->json(['data' => $this->payload($location)], 201);
    }

    public function update(
        UpdatePhysioLocationRequest $request,
        string $location,
        UpdateTherapistLocationAction $action,
    ): JsonResponse {
        $model = $this->resolveLocation($location);
        Gate::authorize('update', $model);

        $validated = $request->validated();
        $updated = $action->execute($model, new TherapistLocationData(
            name: (string) $validated['name'],
            address: isset($validated['address']) ? (string) $validated['address'] : null,
            phone: isset($validated['phone']) ? (string) $validated['phone'] : null,
            isDefault: (bool) ($validated['is_default'] ?? $model->is_default),
        ));

        return response()->json(['data' => $this->payload($updated)]);
    }

    public function destroy(string $location, DeleteTherapistLocationAction $action): JsonResponse
    {
        $model = $this->resolveLocation($location);
        Gate::authorize('delete', $model);
        $action->execute($model);

        return response()->json(null, 204);
    }

    public function setDefault(string $location, SetDefaultTherapistLocationAction $action): JsonResponse
    {
        $model = $this->resolveLocation($location);
        Gate::authorize('update', $model);
        $updated = $action->execute($model);

        return response()->json(['data' => $this->payload($updated)]);
    }

    private function resolveLocation(string $encrypted): TherapistLocation
    {
        return TherapistLocation::query()->findOrFail(SpaEncryptedId::decodeOrAbort($encrypted));
    }

    /**
     * @return array{id: string, name: string, address: string|null, phone: string|null, is_default: bool}
     */
    private function payload(TherapistLocation $location): array
    {
        return [
            'id' => EncryptedId::encode((int) $location->id),
            'name' => (string) $location->name,
            'address' => $location->address !== null ? (string) $location->address : null,
            'phone' => $location->phone !== null ? (string) $location->phone : null,
            'is_default' => (bool) $location->is_default,
        ];
    }
}
