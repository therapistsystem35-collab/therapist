<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\System;

use App\Core\Audit\Models\SystemError;
use App\Core\Support\EncryptedId;
use App\Domains\Users\Presenters\UserNamePresenter;
use Illuminate\Support\Str;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A logged server error. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SystemErrorRowData extends Data
{
    public function __construct(
        public string $id,
        public string $datetimeFull,
        public string $url,
        public string $urlPreview,
        /** The user's name or email, or System. */
        public string $user,
        public string $messageStackTrace,
        public string $preview,
    ) {}

    public static function forError(SystemError $error): self
    {
        $userLabel = 'System';

        if ($error->user !== null) {
            $name = trim(UserNamePresenter::format($error->user));
            $userLabel = $name !== '' ? $name : (string) $error->user->email;
        }

        $trace = (string) $error->message_stack_trace;
        $url = (string) ($error->url ?? '—');

        return new self(
            id: EncryptedId::encode((int) $error->id),
            datetimeFull: $error->created_at?->format('Y-m-d H:i:s') ?? '—',
            url: $url,
            urlPreview: Str::limit($url, 48),
            user: $userLabel,
            messageStackTrace: $trace,
            preview: Str::limit(preg_replace('/\s+/', ' ', $trace) ?? $trace, 120),
        );
    }
}
