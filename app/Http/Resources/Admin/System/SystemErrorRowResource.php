<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\System;

use App\Core\Audit\Models\SystemError;
use App\Core\Support\EncryptedId;
use App\Domains\Users\Presenters\UserNamePresenter;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * One row of the admin system errors table; the full trace rides along for the details dialog.
 *
 * @mixin SystemError
 */
final class SystemErrorRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SystemError $error */
        $error = $this->resource;

        $userLabel = 'System';
        if ($error->user !== null) {
            $name = trim(UserNamePresenter::format($error->user));
            $userLabel = $name !== '' ? $name : (string) $error->user->email;
        }

        $trace = (string) $error->message_stack_trace;
        $url = (string) ($error->url ?? '—');

        return [
            'id' => EncryptedId::encode((int) $error->id),
            'datetime_full' => $error->created_at?->timezone((string) config('app.timezone'))->format('Y-m-d H:i:s') ?? '—',
            'url' => $url,
            'url_preview' => Str::limit($url, 48),
            'user' => $userLabel,
            'message_stack_trace' => $trace,
            'preview' => Str::limit(preg_replace('/\s+/', ' ', $trace) ?? $trace, 120),
        ];
    }

    /**
     * `meta` of the table: lib/api/types.ts RangePageMeta.
     *
     * @param  LengthAwarePaginator<int, SystemError>  $page
     * @return array{total: int, per_page: int, current_page: int, last_page: int, from: ?int, to: ?int}
     */
    public static function meta(LengthAwarePaginator $page): array
    {
        return [
            ...NumberedPageMeta::of($page),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ];
    }
}
