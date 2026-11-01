<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\ByteFormatter;
use App\Core\Support\EncryptedId;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Storage\Services\StorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use stdClass;

/**
 * Admin storage overview (Filament StoragePage).
 *
 * GET /api/admin/storage
 *
 * Adjust quota stays disabled on this page, so there is no update endpoint.
 */
final class AdminStorageController
{
    public function index(Request $request, StorageService $storage): JsonResponse
    {
        Gate::authorize('viewAny', FileUsage::class);

        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:254'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $stats = $storage->getSystemStats();

        return response()->json([
            'data' => [
                'total_used_label' => ByteFormatter::compact((int) $stats['total_used_bytes']),
                'total_therapists' => (int) $stats['total_therapists'],
                'near_limit_count' => (int) $stats['near_limit_count'],
                'at_limit_count' => (int) $stats['at_limit_count'],
                'therapists' => $storage->listTherapistsWithUsage($search)
                    ->map(fn (stdClass $therapist): array => $this->therapistRow($therapist))
                    ->values()
                    ->all(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function therapistRow(stdClass $therapist): array
    {
        $usedPercent = (float) ($therapist->used_percent ?? 0);
        $name = (string) $therapist->full_name;
        $quotaMb = (int) $therapist->max_storage;

        return [
            'id' => EncryptedId::encode((int) $therapist->id),
            'name' => $name,
            'initial' => $name === '' ? '' : mb_strtoupper(mb_substr($name, 0, 1)),
            'email' => filled($therapist->email) ? (string) $therapist->email : null,
            'file_count' => (int) $therapist->file_count,
            'used_label' => ByteFormatter::compact((int) $therapist->storage_used_bytes),
            'quota_label' => $this->quotaLabel($quotaMb),
            'used_percent' => $usedPercent,
            'used_percent_label' => (string) ($therapist->used_percent ?? '0'),
            'status' => $usedPercent >= 95 ? 'full' : ($usedPercent >= 80 ? 'warning' : 'normal'),
        ];
    }

    private function quotaLabel(int $mb): string
    {
        if ($mb >= 1024) {
            return round($mb / 1024, 1).' GB';
        }

        return $mb.' MB';
    }
}
