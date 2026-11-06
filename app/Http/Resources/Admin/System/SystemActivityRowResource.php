<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\System;

use App\Core\Audit\Support\SystemActivityDetailsPayload;
use App\Core\Support\EncryptedId;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the admin system activity feed: a SystemActivityAdminService presented row, with an
 * EncryptedId and the event time as "time ago", a short exact time and ISO 8601.
 */
final class SystemActivityRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $row */
        $row = $this->resource;

        $payload = SystemActivityDetailsPayload::fromPresentedRow($row);
        $payload['id'] = EncryptedId::encode((int) ($row['id'] ?? 0));
        $payload['time_ago'] = null;
        $payload['time_exact'] = null;
        $payload['time_iso'] = null;

        $timestamp = (string) ($payload['timestamp'] ?? '-');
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
     * `meta` of the feed. Cursor tokens stay opaque; `fell_back` is set when a stale cursor was dropped.
     *
     * @param  CursorPaginator<int, array<string, mixed>>  $page
     * @return array<string, mixed>
     */
    public static function meta(CursorPaginator $page, int $perPage, bool $fellBack): array
    {
        return [
            'per_page' => $perPage,
            'count' => $page->count(),
            'next_cursor' => $page->nextCursor()?->encode(),
            'prev_cursor' => $page->previousCursor()?->encode(),
            'has_more' => $page->hasMorePages(),
            'fell_back' => $fellBack,
            'timezone' => (string) config('app.timezone'),
        ];
    }

    /**
     * The filter options; actor user ids become EncryptedId strings (`system` and `patient` stay as they are).
     *
     * @param  array<string|int, string>  $panels
     * @param  array<string|int, string>  $actions
     * @param  array<string|int, string>  $actors
     * @param  array<string|int, string>  $entities
     * @return array{panels: list<array{value: string, label: string}>, actions: list<array{value: string, label: string}>, actors: list<array{value: string, label: string}>, entities: list<array{value: string, label: string}>}
     */
    public static function options(array $panels, array $actions, array $actors, array $entities): array
    {
        $actorList = [];
        foreach ($actors as $value => $label) {
            $key = (string) $value;
            $actorList[] = [
                'value' => ctype_digit($key) ? EncryptedId::encode((int) $key) : $key,
                'label' => (string) $label,
            ];
        }

        return [
            'panels' => self::optionList($panels),
            'actions' => self::optionList($actions),
            'actors' => $actorList,
            'entities' => self::optionList($entities),
        ];
    }

    /**
     * @param  array<string|int, string>  $options
     * @return list<array{value: string, label: string}>
     */
    private static function optionList(array $options): array
    {
        $list = [];
        foreach ($options as $value => $label) {
            $list[] = ['value' => (string) $value, 'label' => (string) $label];
        }

        return $list;
    }
}
