<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Audit\Requests\SystemActivityListRules;
use App\Core\Audit\Services\SystemActivityAdminService;
use App\Core\Support\EncodedCursor;
use App\Core\Support\EncryptedId;
use App\Http\Data\Admin\System\ActivityOptionsData;
use App\Http\Data\Admin\System\ActivityRowData;
use App\Http\Resources\CursorPageMeta;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;

/**
 * Admin system activity.
 *
 * GET /api/admin/system-activity
 *
 * Audit log ids and actor user ids are EncryptedId strings. Cursor tokens stay opaque; `fell_back` is
 * set when a stale cursor was dropped and the first page answered.
 */
final class AdminSystemActivityController
{
    /** @var list<int> */
    private const array PER_PAGE_OPTIONS = [100, 200, 500];

    public function index(Request $request, SystemActivityAdminService $activity): JsonResponse
    {
        $validated = $request->validate(SystemActivityListRules::rules());

        $panels = $activity->panelCategoryOptions();
        $panel = (string) ($validated['panel'] ?? 'all');
        $panel = array_key_exists($panel, $panels) ? $panel : 'all';

        $actions = $activity->actionOptions($panel);
        $action = (string) ($validated['action'] ?? 'all');
        $action = $action === 'all' || array_key_exists($action, $actions) ? $action : 'all';

        $actors = $activity->actorOptions();
        $actorId = $this->resolveActor((string) ($validated['actor'] ?? 'all'), $actors);

        $entities = $activity->entityTypeOptions();
        $entity = (string) ($validated['entity'] ?? 'all');
        $entity = $entity === 'all' || array_key_exists($entity, $entities) ? $entity : 'all';

        $preset = (string) ($validated['date_preset'] ?? 'all');
        if (! in_array($preset, ['all', '24h', '7d', '30d', 'custom'], true)) {
            $preset = 'all';
        }

        $perPage = $this->perPage($validated['per_page'] ?? null);
        $cursor = EncodedCursor::read($validated['cursor'] ?? null);

        $load = fn (?Cursor $at): CursorPaginator => $activity->paginate(
            perPage: $perPage,
            cursor: $at,
            search: trim((string) ($validated['search'] ?? '')),
            panelCategory: $panel,
            action: $action,
            actorId: $actorId,
            entityType: $entity,
            datePreset: $preset,
            dateFrom: $preset === 'custom' ? ($validated['date_from'] ?? null) : null,
            dateTo: $preset === 'custom' ? ($validated['date_to'] ?? null) : null,
        );

        $page = $load($cursor);
        $fellBack = $page->isEmpty() && $cursor !== null;
        if ($fellBack) {
            $page = $load(null);
        }

        return new JsonResponse([
            'data' => array_map(ActivityRowData::forRow(...), array_values($page->items())),
            'meta' => CursorPageMeta::of($page),
            'fell_back' => $fellBack,
            'timezone' => (string) config('app.timezone'),
            'options' => ActivityOptionsData::forOptions($panels, $actions, $actors, $entities),
        ]);
    }

    /**
     * @param  array<string|int, string>  $actors
     */
    private function resolveActor(string $value, array $actors): string
    {
        if ($value === '' || $value === 'all') {
            return 'all';
        }

        if (in_array($value, ['system', 'patient'], true)) {
            return $value;
        }

        $id = EncryptedId::tryDecode($value);

        return $id !== null && array_key_exists($id, $actors) ? (string) $id : 'all';
    }

    private function perPage(mixed $value): int
    {
        $candidate = filter_var($value, FILTER_VALIDATE_INT);

        return is_int($candidate) && in_array($candidate, self::PER_PAGE_OPTIONS, true) ? $candidate : 100;
    }
}
