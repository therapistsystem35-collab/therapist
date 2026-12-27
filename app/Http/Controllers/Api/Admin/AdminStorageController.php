<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\Storage\Models\FileUsage;
use App\Domains\Storage\Requests\AdminStorageListRules;
use App\Domains\Storage\Services\StorageService;
use App\Http\Data\Admin\System\StorageOverviewData;
use App\Http\Resources\PageMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Admin storage overview.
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

        $validated = $request->validate(AdminStorageListRules::rules());

        $page = $storage->pageTherapistsWithUsage(trim((string) ($validated['search'] ?? '')), (int) ($validated['page'] ?? 1));

        return new JsonResponse([
            'data' => StorageOverviewData::forStats($storage->getSystemStats(), $page['rows']),
            'meta' => PageMeta::make($page['total'], $page['per_page'], $page['page'], $page['has_more']),
        ]);
    }
}
