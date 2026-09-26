<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

final class CaseAgentRequestOneParser
{
    /**
     * @param  array<string, mixed>  $apiJson
     * @return array{tool_calls: list<array<string, mixed>>, safety_attention: string}
     */
    public function parse(array $apiJson): array
    {
        $message = $this->message($apiJson);
        $fromContent = $this->fromContent(isset($message['content']) ? (string) $message['content'] : '');

        if ($fromContent !== null) {
            return $fromContent;
        }

        $native = $message['tool_calls'] ?? null;

        return [
            'tool_calls' => is_array($native) ? $this->normalizeCalls($native) : [],
            'safety_attention' => 'none',
        ];
    }

    /**
     * @param  array<string, mixed>  $apiJson
     * @return array<string, mixed>
     */
    private function message(array $apiJson): array
    {
        $choices = $apiJson['choices'] ?? null;

        if (! is_array($choices) || $choices === []) {
            return [];
        }

        $first = $choices[0] ?? null;
        $message = is_array($first) ? ($first['message'] ?? null) : null;

        return is_array($message) ? $message : [];
    }

    /**
     * @return array{tool_calls: list<array<string, mixed>>, safety_attention: string}|null
     */
    private function fromContent(string $content): ?array
    {
        $decoded = $this->decodeJson($content);

        if ($decoded === null) {
            return null;
        }

        $calls = $decoded['tool_calls'] ?? null;

        if (! is_array($calls)) {
            return null;
        }

        $safety = strtolower(trim((string) ($decoded['safety_attention'] ?? 'none')));

        if (! in_array($safety, ['none', 'review', 'urgent'], true)) {
            $safety = 'none';
        }

        return [
            'tool_calls' => $this->normalizeCalls($calls),
            'safety_attention' => $safety,
        ];
    }

    /**
     * @param  list<mixed>  $calls
     * @return list<array<string, mixed>>
     */
    private function normalizeCalls(array $calls): array
    {
        $normalized = [];

        foreach ($calls as $call) {
            if (! is_array($call)) {
                continue;
            }

            $function = $call['function'] ?? null;

            if (! is_array($function)) {
                continue;
            }

            $name = trim((string) ($function['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $arguments = $function['arguments'] ?? [];

            if (is_string($arguments)) {
                $decoded = json_decode($arguments, true);
                $arguments = is_array($decoded) ? $decoded : ['reason' => $arguments];
            }

            if (! is_array($arguments)) {
                $arguments = [];
            }

            $normalized[] = [
                'type' => 'function',
                'function' => [
                    'name' => $name,
                    'arguments' => $arguments,
                ],
            ];
        }

        return $normalized;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJson(string $content): ?array
    {
        $trimmed = trim($content);

        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/```(?:json)?\s*(.*?)```/s', $trimmed, $matches) === 1) {
            $trimmed = trim($matches[1]);
        }

        $decoded = json_decode($trimmed, true);

        return is_array($decoded) ? $decoded : null;
    }
}
