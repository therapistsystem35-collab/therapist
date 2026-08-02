<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Opt-in Copilot flow tracer (AI_ASSISTANT_DEBUG=true → storage/logs/ai-assistant.log).
 */
final class AiAssistantDebug
{
    private const CHANNEL = 'ai_assistant';

    private const MAX_STRING = 2000;

    private static ?string $traceId = null;

    private static int $turnStartedNs = 0;

    /** @var array<string, string> */
    private const STEP_LABELS = [
        'widget.send.start' => '💬 New message received',
        'widget.send.reply' => '✅ Reply ready for the therapist',
        'widget.send.done' => '🏁 Turn finished',
        'widget.send.gemini_exception' => '💥 Provider exception',
        'widget.send.exception' => '💥 Unexpected exception',
        'orchestrator.route.start' => '🧭 Starting capability router',
        'orchestrator.route.result' => '🎯 Router decision',
        'orchestrator.route.low_confidence' => '⚠️ Low confidence → reject fallback',
        'orchestrator.dispatch' => '📤 Dispatching to capability',
        'orchestrator.done' => '📦 Orchestrator returned reply',
        'gemini.route.request' => '📡 Gemini router request',
        'gemini.route.response' => '📥 Gemini router response',
        'gemini.route.parse_failed' => '🧩 Gemini router parse failed',
        'gemini.tool_start.request' => '🛠️ Gemini tool-loop start request',
        'gemini.tool_start.response' => '📥 Gemini tool-loop start response',
        'gemini.tool_continue.request' => '🔁 Gemini tool-loop continue request',
        'gemini.tool_continue.response' => '📥 Gemini tool-loop continue response',
        'gemini.http.start' => '⏳ Gemini HTTP call started',
        'gemini.http.ok' => '✅ Gemini HTTP OK',
        'gemini.http.error' => '❌ Gemini HTTP error',
        'gemini.http.connection_failed' => '🔌 Gemini connection failed',
        'gemini.http.failed' => '❌ Gemini HTTP failed',
        'openrouter.route.request' => '📡 OpenRouter router request',
        'openrouter.route.response' => '📥 OpenRouter router response',
        'openrouter.route.parse_failed' => '🧩 OpenRouter router parse failed',
        'openrouter.tool_start.request' => '🛠️ OpenRouter tool-loop start request',
        'openrouter.tool_start.response' => '📥 OpenRouter tool-loop start response',
        'openrouter.tool_continue.request' => '🔁 OpenRouter tool-loop continue request',
        'openrouter.tool_continue.response' => '📥 OpenRouter tool-loop continue response',
        'openrouter.http.start' => '⏳ OpenRouter HTTP call started',
        'openrouter.http.ok' => '✅ OpenRouter HTTP OK',
        'openrouter.http.error' => '❌ OpenRouter HTTP error',
        'openrouter.http.connection_failed' => '🔌 OpenRouter connection failed',
        'openrouter.http.failed' => '❌ OpenRouter HTTP failed',
        'database.handle.start' => '🗄️ Database capability started',
        'database.handle.done' => '🗄️ Database capability finished',
        'database.handle.gemini_exception' => '💥 Database provider exception',
        'database.handle.exception' => '💥 Database unexpected exception',
        'database.tool_loop.start' => '🔄 Tool loop starting',
        'database.tool_loop.continue' => '🔁 Sending tool results back to the model',
        'database.tool_loop.done' => '✔️ Tool loop finished',
        'database.tool.call' => '🔧 Calling tool',
        'database.tool.result' => '📄 Tool result',
    ];

    public static function enabled(): bool
    {
        return (bool) config('ai-assistant.debug', false);
    }

    public static function beginTurn(?string $traceId = null): string
    {
        self::$traceId = $traceId ?? (string) Str::uuid();
        self::$turnStartedNs = hrtime(true);

        return self::$traceId;
    }

    public static function endTurn(): void
    {
        self::$traceId = null;
        self::$turnStartedNs = 0;
    }

    public static function traceId(): ?string
    {
        return self::$traceId;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function step(string $step, array $context = []): void
    {
        if (! self::enabled()) {
            return;
        }

        try {
            $elapsedMs = self::elapsedMs();
            $elapsedLabel = $elapsedMs === null ? '?ms' : $elapsedMs.'ms';
            $shortTrace = self::$traceId !== null ? substr(self::$traceId, 0, 8) : '--------';
            $title = self::STEP_LABELS[$step] ?? ('📌 '.$step);
            $summary = self::summarize($step, $context);
            $message = sprintf(
                '%s  |  ⏱ %s  |  🔗 %s%s',
                $title,
                $elapsedLabel,
                $shortTrace,
                $summary !== '' ? '  |  '.$summary : '',
            );

            Log::channel(self::CHANNEL)->debug($message, array_merge([
                'step' => $step,
                'trace' => self::$traceId,
                'elapsed_ms' => $elapsedMs,
            ], self::sanitize($context)));
        } catch (Throwable) {
            // Debug logging must never break Copilot requests (e.g. log file permissions).
        }
    }

    public static function elapsedMs(): ?int
    {
        if (self::$turnStartedNs === 0) {
            return null;
        }

        return (int) ((hrtime(true) - self::$turnStartedNs) / 1_000_000);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private static function summarize(string $step, array $context): string
    {
        $bits = [];

        if (isset($context['prompt']) && is_string($context['prompt'])) {
            $bits[] = 'prompt="'.self::short($context['prompt'], 80).'"';
        }

        if (isset($context['capability'])) {
            $bits[] = 'capability='.$context['capability'];
        }

        if (isset($context['confidence'])) {
            $bits[] = 'confidence='.$context['confidence'];
        }

        if (isset($context['phase'])) {
            $bits[] = 'phase='.$context['phase'];
        }

        if (isset($context['duration_ms'])) {
            $bits[] = 'http='.$context['duration_ms'].'ms';
        }

        if (isset($context['http_status'])) {
            $bits[] = 'status='.$context['http_status'];
        }

        if (isset($context['tool'])) {
            $bits[] = 'tool='.$context['tool'];
        }

        if (isset($context['ok'])) {
            $bits[] = $context['ok'] ? 'ok' : 'failed';
        }

        if (isset($context['history_count'])) {
            $bits[] = 'history='.$context['history_count'].' msgs';
        }

        if (isset($context['history']) && is_array($context['history']) && $context['history'] !== []) {
            $preview = [];

            foreach ($context['history'] as $message) {
                if (! is_array($message)) {
                    continue;
                }

                $role = is_string($message['role'] ?? null) ? $message['role'] : '?';
                $text = is_string($message['text'] ?? null) ? $message['text'] : '';
                $preview[] = $role.': "'.self::short($text, 40).'"';
            }

            if ($preview !== []) {
                $bits[] = 'session=['.implode(' → ', $preview).']';
            }
        }

        if (isset($context['tools_count'])) {
            $bits[] = 'tools='.$context['tools_count'];
        }

        if (isset($context['function_calls']) && is_array($context['function_calls'])) {
            $names = [];

            foreach ($context['function_calls'] as $call) {
                if (is_array($call) && isset($call['name']) && is_string($call['name'])) {
                    $names[] = $call['name'];
                }
            }

            if ($names !== []) {
                $bits[] = 'calls='.implode(',', $names);
            }
        }

        if (isset($context['reply']) && is_string($context['reply'])) {
            $bits[] = 'reply="'.self::short($context['reply'], 100).'"';
        }

        if (isset($context['final_text']) && is_string($context['final_text'])) {
            $bits[] = 'text="'.self::short($context['final_text'], 100).'"';
        }

        if (isset($context['raw_text']) && is_string($context['raw_text'])) {
            $bits[] = 'raw="'.self::short($context['raw_text'], 80).'"';
        }

        if (isset($context['message']) && is_string($context['message']) && str_contains($step, 'exception')) {
            $bits[] = 'error="'.self::short($context['message'], 120).'"';
        }

        if (isset($context['result']) && is_array($context['result'])) {
            $encoded = json_encode($context['result'], JSON_UNESCAPED_UNICODE);

            if (is_string($encoded)) {
                $bits[] = 'result='.self::short($encoded, 120);
            }
        }

        return implode(' · ', $bits);
    }

    private static function short(string $value, int $max): string
    {
        $value = preg_replace('/\s+/', ' ', trim($value)) ?? $value;

        if (strlen($value) <= $max) {
            return $value;
        }

        return substr($value, 0, $max).'…';
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private static function sanitize(array $context): array
    {
        $out = [];

        foreach ($context as $key => $value) {
            $out[$key] = self::sanitizeValue($value);
        }

        return $out;
    }

    private static function sanitizeValue(mixed $value): mixed
    {
        if (is_string($value)) {
            return self::truncate($value);
        }

        if (is_array($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

            if ($encoded === false) {
                return '[unencodable]';
            }

            if (strlen($encoded) <= self::MAX_STRING) {
                return $value;
            }

            return self::truncate($encoded);
        }

        return $value;
    }

    private static function truncate(string $value): string
    {
        if (strlen($value) <= self::MAX_STRING) {
            return $value;
        }

        return substr($value, 0, self::MAX_STRING).'…[truncated]';
    }
}
