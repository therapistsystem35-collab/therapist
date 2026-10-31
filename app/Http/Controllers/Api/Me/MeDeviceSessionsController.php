<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Me;

use App\Domains\Therapists\Devices\Actions\RevokeDeviceSessionAction;
use App\Domains\Therapists\Devices\Exceptions\DeviceSessionNotRevocableException;
use App\Domains\Therapists\Devices\Services\DeviceSessionService;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

final class MeDeviceSessionsController extends Controller
{
    public function index(Request $request, DeviceSessionService $devices): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $sessionId = (string) $request->session()->getId();

        $rows = $devices->listForUser((int) $user->id, $sessionId);

        return response()->json([
            'data' => array_map(static fn ($row): array => [
                'id' => $row->id,
                'browser_name' => $row->browserName,
                'os_name' => $row->osName,
                'is_current' => $row->isCurrent,
                'is_revocable' => $row->isRevocable,
            ], $rows),
        ]);
    }

    public function destroy(
        int $device,
        Request $request,
        RevokeDeviceSessionAction $action,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        try {
            $action->execute($user, $device, (string) $request->session()->getId());
        } catch (DeviceSessionNotRevocableException $exception) {
            throw ValidationException::withMessages([
                'device' => [$exception->getMessage()],
            ]);
        }

        return response()->json(null, 204);
    }
}
