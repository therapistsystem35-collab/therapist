<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Audit\Requests\SystemActivityListRules;
use App\Core\Audit\Services\SystemActivityAdminService;
use App\Http\Resources\Admin\System\SystemActivityRowResource;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Crypt;

/**
 * Admin system activity.
 *
 * GET /api/admin/system-activity
 *
 * Audit log ids and actor user ids are EncryptedId strings. Cursor tokens stay opaque.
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
        $cursor = $this->cursor(isset($validated['cursor']) ? (string) $validated['cursor'] : null);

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

        return SystemActivityRowResource::collection(collect($page->items()))
            ->additional([
                'meta' => SystemActivityRowResource::meta($page, $perPage, $fellBack),
                'options' => SystemActivityRowResource::options($panels, $actions, $actors, $entities),
            ])
            ->response();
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

        try {
            $plain = Crypt::decryptString($value);
        } catch (DecryptException) {
            return 'all';
        }

        return array_key_exists($plain, $actors) ? $plain : 'all';
    }

    private function perPage(mixed $value): int
    {
        $candidate = filter_var($value, FILTER_VALIDATE_INT);

        return is_int($candidate) && in_array($candidate, self::PER_PAGE_OPTIONS, true) ? $candidate : 100;
    }

    private function cursor(?string $encoded): ?Cursor
    {
        if ($encoded === null || $encoded === '') {
            return null;
        }

        return Cursor::fromEncoded($encoded);
    }
}
