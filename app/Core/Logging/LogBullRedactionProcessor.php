<?php

declare(strict_types=1);

namespace App\Core\Logging;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Monolog\LogRecord;
use Stringable;
use Throwable;

final class LogBullRedactionProcessor
{
    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: LogRedactor::maskSensitiveSubstrings($record->message),
            context: $this->redactArray($record->context),
        );
    }

    /**
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    private function redactArray(array $values): array
    {
        foreach ($values as $key => $value) {
            $values[$key] = $this->redactValue($value);
        }

        return $values;
    }

    private function redactValue(mixed $value): mixed
    {
        if ($value instanceof Throwable) {
            return LogRedactor::exceptionContext(
                $value,
                $this->requestUrl(),
                $this->userId(),
            );
        }

        if (is_string($value)) {
            return LogRedactor::maskSensitiveSubstrings($value);
        }

        if (is_array($value)) {
            return $this->redactArray($value);
        }

        if ($value instanceof Stringable) {
            return LogRedactor::maskSensitiveSubstrings((string) $value);
        }

        return $value;
    }

    private function requestUrl(): ?string
    {
        try {
            return Request::fullUrl();
        } catch (Throwable) {
            return null;
        }
    }

    private function userId(): ?int
    {
        try {
            $id = Auth::id();

            return $id !== null ? (int) $id : null;
        } catch (Throwable) {
            return null;
        }
    }
}
