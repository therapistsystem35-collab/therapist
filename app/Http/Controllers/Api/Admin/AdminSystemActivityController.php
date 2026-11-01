<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Audit\Services\SystemActivityAdminService;
use App\Core\Audit\Support\SystemActivityDetailsPayload;
use App\Core\Support\EncryptedId;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Crypt;

/**
 * Admin system activity (Filament SystemActivity).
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
        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:254'],
            'panel' => ['sometimes', 'nullable', 'string', 'max:32'],
            'action' => ['sometimes', 'nullable', 'string', 'max:254'],
            'actor' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'entity' => ['sometimes', 'nullable', 'string', 'max:254'],
            'date_preset' => ['sometimes', 'nullable', 'string', 'max:16'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'per_page' => ['sometimes', 'nullable', 'integer'],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:2048'],
        ]);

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

        $dateFrom = $preset === 'custom' ? ($validated['date_from'] ?? null) : null;
        $dateTo = $preset === 'custom' ? ($validated['date_to'] ?? null) : null;
        $perPage = $this->perPage($validated['per_page'] ?? null);
        $cursor = $this->cursor(isset($validated['cursor']) ? (string) $validated['cursor'] : null);

        $page = $activity->paginate(
            perPage: $perPage,
            cursor: $cursor,
            search: trim((string) ($validated['search'] ?? '')),
            panelCategory: $panel,
            action: $action,
            actorId: $actorId,
            entityType: $entity,
            datePreset: $preset,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
        );

        $fellBack = false;
        if ($page->isEmpty() && $cursor !== null) {
            $fellBack = true;
            $page = $activity->paginate(
                perPage: $perPage,
                cursor: null,
                search: trim((string) ($validated['search'] ?? '')),
                panelCategory: $panel,
                action: $action,
                actorId: $actorId,
                entityType: $entity,
                datePreset: $preset,
                dateFrom: $dateFrom,
                dateTo: $dateTo,
            );
        }

        return response()->json([
            'data' => collect($page->items())->map(fn (array $row): array => $this->publicRow($row))->values()->all(),
            'meta' => [
                'per_page' => $perPage,
                'count' => $page->count(),
                'next_cursor' => $page->nextCursor()?->encode(),
                'prev_cursor' => $page->previousCursor()?->encode(),
                'has_more' => $page->hasMorePages(),
                'fell_back' => $fellBack,
                'timezone' => (string) config('app.timezone'),
            ],
            'options' => [
                'panels' => $this->optionList($panels),
                'actions' => $this->optionList($actions),
                'actors' => $this->actorList($actors),
                'entities' => $this->optionList($entities),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function publicRow(array $row): array
    {
        $payload = SystemActivityDetailsPayload::fromPresentedRow($row);
        $payload['id'] = EncryptedId::encode((int) ($row['id'] ?? 0));

        $timestamp = (string) ($payload['timestamp'] ?? '-');
        $payload['time_ago'] = null;
        $payload['time_exact'] = null;
        $payload['time_iso'] = null;

        if ($timestamp !== '-' && $timestamp !== '') {
            $eventTime = Carbon::createFromFormat('!Y-m-d H:i', $timestamp, (string) config('app.timezone'));
            if ($eventTime !== false) {
                $payload['time_ago'] = $eventTime->diffForHumans();
                $payload['time_exact'] = $eventTime->format('M j, g:i A');
                $payload['time_iso'] = $eventTime->toIso8601String();
            }
        }

        return $payload;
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

    /**
     * @param  array<string|int, string>  $options
     * @return list<array{value: string, label: string}>
     */
    private function optionList(array $options): array
    {
        $list = [];
        foreach ($options as $value => $label) {
            $list[] = ['value' => (string) $value, 'label' => (string) $label];
        }

        return $list;
    }

    /**
     * @param  array<string|int, string>  $actors
     * @return list<array{value: string, label: string}>
     */
    private function actorList(array $actors): array
    {
        $list = [];
        foreach ($actors as $value => $label) {
            $key = (string) $value;
            $list[] = [
                'value' => ctype_digit($key) ? EncryptedId::encode((int) $key) : $key,
                'label' => (string) $label,
            ];
        }

        return $list;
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
