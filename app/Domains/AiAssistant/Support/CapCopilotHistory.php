<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Caps prior chat turns before they are sent to the LLM (token control).
 */
final class CapCopilotHistory
{
    /**
     * @param  list<array{role?: mixed, text?: mixed}>  $history
     * @return list<array{role: string, text: string}>
     */
    public static function cap(array $history, ?int $maxMessages = null, ?int $maxCharsPerMessage = null): array
    {
        $maxMessages ??= max(0, (int) config('ai-assistant.max_history_messages', 6));
        $maxCharsPerMessage ??= max(40, (int) config('ai-assistant.max_history_chars_per_message', 400));

        if ($maxMessages === 0 || $history === []) {
            return [];
        }

        $normalized = [];

        foreach ($history as $message) {
            $role = $message['role'] ?? null;
            $text = $message['text'] ?? null;

            if (! is_string($role) || ($role !== 'user' && $role !== 'assistant')) {
                continue;
            }

            if (! is_string($text) || $text === '') {
                continue;
            }

            if (mb_strlen($text) > $maxCharsPerMessage) {
                $text = mb_substr($text, 0, $maxCharsPerMessage - 1).'…';
            }

            $normalized[] = [
                'role' => $role,
                'text' => $text,
            ];
        }

        if (count($normalized) <= $maxMessages) {
            return $normalized;
        }

        return array_values(array_slice($normalized, -$maxMessages));
    }
}
