<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Shared;

use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Notifications\Support\ExportReadyDownloadGate;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/{panel}/notifications/{notification}/export-download — the download URL of an `export_ready`
 * inbox notification, for the realtime auto-download (today: App\Livewire\ExportAutoDownload).
 *
 * The id arrives in the Echo inbox payload (NotificationInboxUpdated), so it is the raw notification id;
 * it is only ever resolved inside the signed-in user's own inbox (findForUser), never across users.
 */
final class ExportDownloadUrlController
{
    public function __invoke(Request $request, int $notification, NotificationService $notifications): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $record = $notification > 0 ? $notifications->findForUser($notification, (int) $user->id) : null;

        return response()->json([
            'data' => ['url' => $record === null ? null : ExportReadyDownloadGate::actionUrl($record)],
        ]);
    }
}
