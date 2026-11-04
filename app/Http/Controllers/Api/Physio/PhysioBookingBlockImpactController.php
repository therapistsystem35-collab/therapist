<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Actions\CreateBlockAndRejectRequestsAction;
use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\Services\BookingBlockImpactService;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What a block runs into, shown before it is saved (spec 5.4.2), and "Reject all": the block and the
 * rejects of its waiting requests in one transaction. Appointments are never touched by a block.
 */
final class PhysioBookingBlockImpactController
{
    public function preview(Request $request, BookingBlockImpactService $impact): JsonResponse
    {
        $preview = $impact->preview($this->therapist($request), $this->data($request));

        return response()->json(['data' => [
            'appointments' => $preview['appointments'],
            'requests' => array_map(
                static fn (array $row): array => [...$row, 'id' => EncryptedId::encode((int) $row['id'])],
                $preview['requests'],
            ),
        ]]);
    }

    public function storeAndReject(Request $request, CreateBlockAndRejectRequestsAction $action): JsonResponse
    {
        $this->therapist($request);
        $result = $action->execute($this->data($request));

        return response()->json(['rejected' => count($result->rejectedIds)], 201);
    }

    private function therapist(Request $request): User
    {
        abort_unless((bool) config('booking.enabled'), 404);
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPhysioTherapist(), 403);

        return $user;
    }

    private function data(Request $request): CreateBookingBlockData
    {
        $data = $request->validate([
            'kind' => ['required', 'string'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date'],
            'start_time' => ['nullable', 'string'],
            'end_time' => ['nullable', 'string'],
            'location_id' => ['nullable', 'string'],
            'label' => ['nullable', 'string'],
        ]);

        return new CreateBookingBlockData(
            kind: (string) $data['kind'],
            startDate: (string) $data['start_date'],
            endDate: ($data['end_date'] ?? '') === '' ? null : (string) $data['end_date'],
            startTime: ($data['start_time'] ?? '') === '' ? null : (string) $data['start_time'],
            endTime: ($data['end_time'] ?? '') === '' ? null : (string) $data['end_time'],
            locationId: empty($data['location_id']) ? null : EncryptedId::decode((string) $data['location_id']),
            label: ($data['label'] ?? '') === '' ? null : (string) $data['label'],
        );
    }
}
