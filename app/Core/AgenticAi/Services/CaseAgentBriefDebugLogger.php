<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\Logging\LogRedactor;
use Illuminate\Support\Facades\Log;

final class CaseAgentBriefDebugLogger
{
    private const PREVIEW_CHARS = 800;

    public function enabled(): bool
    {
        return (bool) config('services.openai.log_enabled', false);
    }

    /**
     * @param  array<string, scalar|null>  $fields
     */
    public function event(string $title, array $fields = [], ?string $body = null): void
    {
        if (! $this->enabled()) {
            return;
        }

        $lines = [
            str_repeat('=', 76),
            'CASE AGENT BRIEF',
            now()->toDateTimeString(),
            str_repeat('-', 76),
            $this->line('event', $title),
        ];

        foreach ($fields as $key => $value) {
            $lines[] = $this->line((string) $key, $this->scalar($value));
        }

        if ($body !== null && trim($body) !== '') {
            $lines[] = str_repeat('-', 76);
            $lines[] = $this->redact(trim($body));
        }

        $lines[] = str_repeat('=', 76);

        Log::channel('openai')->info(implode("\n", $lines));
    }

    /**
     * @param  list<array{name?: string, path?: string, content?: string}>  $documents
     */
    public function documents(string $title, array $documents): void
    {
        $lines = [];
        $totalChars = 0;

        foreach ($documents as $index => $document) {
            $chars = strlen((string) ($document['content'] ?? ''));
            $totalChars += $chars;
            $name = (string) ($document['name'] ?? 'unknown');
            $path = trim((string) ($document['path'] ?? ''));
            $lines[] = sprintf(
                '%d. %s (%d chars)%s',
                $index + 1,
                $name,
                $chars,
                $path !== '' ? ' — '.$path : '',
            );
        }

        $this->event($title, [
            'count' => count($documents),
            'total_chars' => $totalChars,
        ], implode("\n", $lines));
    }

    /**
     * @param  list<array<string, mixed>>  $input
     * @param  list<array<string, mixed>>|null  $tools
     */
    public function openaiRequest(string $label, string $model, array $input, ?array $tools): void
    {
        $previews = [];

        foreach ($input as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $role = (string) ($item['role'] ?? $item['type'] ?? 'input');
            $content = (string) ($item['content'] ?? $item['output'] ?? $item['name'] ?? '');
            $previews[] = sprintf(
                '[%d] %s (%d chars)',
                $index + 1,
                $role,
                strlen($content),
            );
            $previews[] = $this->preview($content);
        }

        $this->event('openai.request.'.$label, [
            'model' => $model,
            'input_count' => count($input),
            'tool_count' => $tools === null ? 0 : count($tools),
        ], implode("\n\n", $previews));
    }

    public function openaiResponse(string $label, int $status, int $durationMs, string $preview): void
    {
        $this->event('openai.response.'.$label, [
            'status' => $status,
            'duration_ms' => $durationMs,
            'preview_chars' => strlen($preview),
        ], $this->preview($preview));
    }

    public function openaiError(string $label, int $status, int $durationMs, string $message): void
    {
        $this->event('openai.error.'.$label, [
            'status' => $status,
            'duration_ms' => $durationMs,
            'message' => $message,
        ]);
    }

    private function line(string $key, string $value): string
    {
        return str_pad($key, 16, ' ', STR_PAD_RIGHT).': '.$value;
    }

    private function scalar(mixed $value): string
    {
        if ($value === null) {
            return '-';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return $this->redact((string) $value);
    }

    private function preview(string $value): string
    {
        $clean = $this->redact(trim($value));

        if (strlen($clean) <= self::PREVIEW_CHARS) {
            return $clean;
        }

        return substr($clean, 0, self::PREVIEW_CHARS)."\n… [truncated]";
    }

    private function redact(string $value): string
    {
        $value = LogRedactor::maskSensitiveSubstrings($value);
        $value = preg_replace('/sk-[A-Za-z0-9_\-]+/', 'sk-***', $value) ?? $value;

        return preg_replace('/Bearer\s+\S+/i', 'Bearer ***', $value) ?? $value;
    }
}
