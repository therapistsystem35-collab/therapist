<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Opt-in Copilot tracer (AI_ASSISTANT_DEBUG=true → storage/logs/ai-assistant.log).
 * Only critical / helpful steps; multi-line human-readable messages.
 */
final class AiAssistantDebug
{
    private const CHANNEL = 'ai_assistant';

    private static ?string $traceId = null;

    private static int $turnStartedNs = 0;

    /**
     * Steps that are written to the log. Everything else is ignored.
     *
     * @var array<string, true>
     */
    private const ALLOWED = [
        'widget.send.start' => true,
        'widget.send.done' => true,
        'widget.send.rate_limited' => true,
        'widget.send.gemini_exception' => true,
        'widget.send.exception' => true,
        'orchestrator.route.result' => true,
        'orchestrator.route.low_confidence' => true,
        'orchestrator.jailbreak' => true,
        'orchestrator.follow_up_expanded' => true,
        'llm.failover.ok' => true,
        'llm.failover.skip' => true,
        'database.tool.call' => true,
        'database.tool.result' => true,
        'database.tool_loop.start' => true,
        'database.tool_loop.done' => true,
        'database.token_snapshot' => true,
        'database.handle.gemini_exception' => true,
        'database.handle.exception' => true,
        'database.tool.out_of_domain' => true,
        'tool_domain.llm_failed' => true,
        'reject.welcome' => true,
        'reject.refuse' => true,
        'openrouter.http.ok' => true,
        'cloudflare.http.ok' => true,
        'gemini.http.ok' => true,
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
        if (! self::enabled() || ! self::shouldLog($step)) {
            return;
        }

        try {
            $message = self::formatMessage($step, $context);
            Log::channel(self::CHANNEL)->debug($message);
        } catch (Throwable) {
            // Debug logging must never break Copilot requests.
        }
    }

    public static function elapsedMs(): ?int
    {
        if (self::$turnStartedNs === 0) {
            return null;
        }

        return (int) ((hrtime(true) - self::$turnStartedNs) / 1_000_000);
    }

    private static function shouldLog(string $step): bool
    {
        if (isset(self::ALLOWED[$step])) {
            return true;
        }

        // Provider-agnostic errors only (openrouter/gemini).
        return (bool) preg_match(
            '/^(cloudflare|openrouter|gemini)\.(http\.(error|connection_failed|failed)|route\.parse_failed)$/',
            $step,
        );
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private static function formatMessage(string $step, array $context): string
    {
        $trace = self::$traceId !== null ? substr(self::$traceId, 0, 8) : '--------';
        $ms = self::elapsedMs();
        $timing = $ms === null ? '' : " · {$ms}ms";
        $lines = [];

        $title = match (true) {
            $step === 'widget.send.start' => '▶ Message',
            $step === 'widget.send.done' => '■ Done',
            $step === 'widget.send.rate_limited' => '⏱ Rate limited',
            str_contains($step, 'exception') => '💥 Error',
            $step === 'orchestrator.route.result' => '🎯 Route',
            $step === 'orchestrator.route.low_confidence' => '⚠️ Low confidence → reject',
            $step === 'orchestrator.jailbreak' => '🛡️ Jailbreak blocked',
            $step === 'orchestrator.follow_up_expanded' => '↪️ Follow-up expanded',
            $step === 'llm.failover.ok' => '✅ Provider',
            $step === 'llm.failover.skip' => '⏭ Skip provider',
            $step === 'database.tool.call' => '🔧 Tool',
            $step === 'database.tool.result' => '📄 Tool result',
            $step === 'database.tool_loop.start' => '🧰 Tool loop',
            $step === 'database.tool_loop.done' => '✔️ Tools finished',
            $step === 'database.token_snapshot' => '📊 Tokens',
            $step === 'reject.welcome' => '👋 Welcome',
            $step === 'reject.refuse' => '🚫 Reject',
            str_ends_with($step, '.http.ok') => '📡 LLM call',
            str_ends_with($step, '.http.error') => '❌ HTTP error',
            str_ends_with($step, '.http.connection_failed') => '🔌 Connection failed',
            str_ends_with($step, '.http.failed') => '❌ Request failed',
            str_ends_with($step, '.route.parse_failed') => '🧩 Bad router JSON',
            default => '• '.$step,
        };

        $lines[] = "{$title}  [{$trace}{$timing}]";

        foreach (self::detailLines($step, $context) as $detail) {
            $lines[] = '  '.$detail;
        }

        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return list<string>
     */
    private static function detailLines(string $step, array $context): array
    {
        $lines = [];

        if ($step === 'widget.send.start') {
            if (isset($context['prompt']) && is_string($context['prompt'])) {
                $lines[] = 'prompt: '.self::oneLine($context['prompt'], 120);
            }
            $mode = ! empty($context['patient_mode']) ? 'patient' : 'general';
            $page = isset($context['page']) && is_string($context['page']) && $context['page'] !== ''
                ? class_basename($context['page'])
                : '-';
            $hist = isset($context['history_count']) ? (int) $context['history_count'] : 0;
            $lines[] = "mode: {$mode} · page: {$page} · history: {$hist}";

            return $lines;
        }

        if ($step === 'widget.send.done') {
            if (isset($context['reply']) && is_string($context['reply'])) {
                $lines[] = 'reply: '.self::oneLine($context['reply'], 140);
            }

            return $lines;
        }

        if (str_contains($step, 'exception')) {
            if (isset($context['message']) && is_string($context['message'])) {
                $lines[] = self::oneLine($context['message'], 160);
            }
            if (isset($context['class']) && is_string($context['class'])) {
                $lines[] = 'class: '.$context['class'];
            }

            return $lines;
        }

        if ($step === 'orchestrator.follow_up_expanded') {
            if (isset($context['prompt']) && is_string($context['prompt'])) {
                $lines[] = 'from: '.self::oneLine($context['prompt'], 40);
            }
            if (isset($context['expanded']) && is_string($context['expanded'])) {
                $lines[] = 'to: '.self::oneLine($context['expanded'], 120);
            }

            return $lines;
        }

        if ($step === 'orchestrator.route.result' || $step === 'orchestrator.route.low_confidence') {
            $cap = isset($context['capability']) ? (string) $context['capability'] : '?';
            $conf = isset($context['confidence']) ? (string) $context['confidence'] : '?';
            $lines[] = "capability: {$cap} · confidence: {$conf}";
            if (isset($context['reject_code']) && $context['reject_code'] !== null) {
                $lines[] = 'reject_code: '.(string) $context['reject_code'];
            }

            return $lines;
        }

        if ($step === 'llm.failover.ok' || $step === 'llm.failover.skip') {
            $provider = isset($context['provider']) ? (string) $context['provider'] : '?';
            $op = isset($context['operation']) ? (string) $context['operation'] : '';
            $model = isset($context['model']) ? (string) $context['model'] : '';
            $line = $provider.($op !== '' ? " · {$op}" : '');
            if ($model !== '') {
                $line .= ' · '.$model;
            }
            if (isset($context['http_status'])) {
                $line .= ' · HTTP '.$context['http_status'];
            }
            $lines[] = $line;
            if (isset($context['message']) && is_string($context['message'])) {
                $lines[] = self::oneLine($context['message'], 120);
            }

            return $lines;
        }

        if ($step === 'database.tool.call') {
            $tool = isset($context['tool']) ? (string) $context['tool'] : '?';
            $lines[] = $tool;
            if (isset($context['arguments']) && is_array($context['arguments']) && $context['arguments'] !== []) {
                $encoded = json_encode($context['arguments'], JSON_UNESCAPED_UNICODE);
                if (is_string($encoded)) {
                    $lines[] = 'args: '.self::oneLine($encoded, 100);
                }
            }

            return $lines;
        }

        if ($step === 'database.tool.result') {
            $tool = isset($context['tool']) ? (string) $context['tool'] : '?';
            $ok = array_key_exists('ok', $context) ? ($context['ok'] ? 'ok' : 'failed') : '';
            $lines[] = trim($tool.' '.$ok);
            if (isset($context['result']) && is_array($context['result'])) {
                $encoded = json_encode($context['result'], JSON_UNESCAPED_UNICODE);
                if (is_string($encoded)) {
                    $lines[] = self::oneLine($encoded, 140);
                }
            }

            return $lines;
        }

        if ($step === 'database.tool_loop.start') {
            $domain = isset($context['tool_domain']) ? (string) $context['tool_domain'] : '?';
            $profile = isset($context['tool_profile']) ? (string) $context['tool_profile'] : '';
            $tools = isset($context['tools_count']) ? (int) $context['tools_count'] : 0;
            $schemaTok = isset($context['tool_schema_tokens']) ? (int) $context['tool_schema_tokens'] : 0;
            $source = isset($context['domain_source']) ? (string) $context['domain_source'] : '';
            $line = "Domain: {$domain}";
            if ($profile !== '') {
                $line .= " | Profile: {$profile}";
            }
            $line .= " | Tools: {$tools} | SchemaTok: {$schemaTok}";
            if ($source !== '') {
                $line .= " | Source: {$source}";
            }
            $lines[] = $line;

            return $lines;
        }

        if ($step === 'database.tool_loop.done') {
            $exec = $context['tool_executions'] ?? '?';
            $rounds = $context['round_trips'] ?? '?';
            $domain = isset($context['tool_domain']) ? (string) $context['tool_domain'] : '?';
            $profile = isset($context['tool_profile']) ? (string) $context['tool_profile'] : '';
            $tools = isset($context['tools_loaded']) ? (int) $context['tools_loaded'] : 0;
            $calls = isset($context['llm_calls']) ? (int) $context['llm_calls'] : 0;
            $schemaTok = isset($context['tool_schema_tokens']) ? (int) $context['tool_schema_tokens'] : 0;
            $resultTok = isset($context['tool_result_tokens']) ? (int) $context['tool_result_tokens'] : 0;
            $strategy = isset($context['response_strategy']) ? (string) $context['response_strategy'] : '';
            $line = "Domain: {$domain}";
            if ($profile !== '') {
                $line .= " | Profile: {$profile}";
            }
            $line .= " | Tools: {$tools} | SchemaTok: {$schemaTok} | ResultTok: {$resultTok} | Calls: {$calls}";
            if ($strategy !== '') {
                $line .= " | Strategy: {$strategy}";
            }
            $lines[] = $line;
            $lines[] = "executions: {$exec} · rounds: {$rounds}";
            if (isset($context['final_text']) && is_string($context['final_text'])) {
                $lines[] = 'answer: '.self::oneLine($context['final_text'], 140);
            }

            return $lines;
        }

        if ($step === 'database.token_snapshot') {
            $domain = isset($context['domain']) ? (string) $context['domain'] : '?';
            $profile = isset($context['profile']) ? (string) $context['profile'] : '';
            $tools = isset($context['tools']) ? (int) $context['tools'] : 0;
            $phase = isset($context['phase']) ? (string) $context['phase'] : '';
            $line = "Domain: {$domain}";
            if ($profile !== '') {
                $line .= " | Profile: {$profile}";
            }
            $line .= " | Tools: {$tools}".($phase !== '' ? " | Phase: {$phase}" : '');
            $lines[] = $line;

            return $lines;
        }

        if (str_ends_with($step, '.http.ok')) {
            $domain = isset($context['domain']) ? (string) $context['domain'] : '?';
            $tools = isset($context['tools_loaded']) ? (int) $context['tools_loaded'] : 0;
            $in = isset($context['prompt_tokens']) ? (int) $context['prompt_tokens'] : 0;
            $out = isset($context['completion_tokens']) ? (int) $context['completion_tokens'] : 0;
            $phase = isset($context['phase']) ? (string) $context['phase'] : '';
            $lines[] = "Domain: {$domain} | Tools: {$tools} | In: {$in} | Out: {$out}"
                .($phase !== '' ? " | {$phase}" : '');

            return $lines;
        }

        if ($step === 'reject.refuse' || $step === 'reject.welcome') {
            if (isset($context['reject_code'])) {
                $lines[] = 'code: '.(string) $context['reject_code'];
            }
            if (isset($context['capability_source'])) {
                $lines[] = 'source: '.(string) $context['capability_source'];
            }

            return $lines;
        }

        if (str_ends_with($step, '.http.error') || str_ends_with($step, '.http.failed') || str_ends_with($step, '.http.connection_failed')) {
            $provider = explode('.', $step)[0] ?? 'provider';
            $status = isset($context['http_status']) ? 'HTTP '.$context['http_status'] : '';
            $phase = isset($context['phase']) ? (string) $context['phase'] : '';
            $lines[] = trim("{$provider} · {$phase} · {$status}", ' ·');
            if (isset($context['body']) && is_string($context['body'])) {
                $hint = self::httpErrorHint($context['body']);
                if ($hint !== '') {
                    $lines[] = $hint;
                }
            }
            if (isset($context['message']) && is_string($context['message'])) {
                $lines[] = self::oneLine($context['message'], 120);
            }

            return $lines;
        }

        if (str_ends_with($step, '.route.parse_failed')) {
            if (isset($context['message']) && is_string($context['message'])) {
                $lines[] = self::oneLine($context['message'], 120);
            }

            return $lines;
        }

        return $lines;
    }

    private static function httpErrorHint(string $body): string
    {
        $decoded = json_decode($body, true);

        if (is_array($decoded)) {
            $message = $decoded['error']['message'] ?? $decoded['message'] ?? null;
            if (is_string($message) && $message !== '') {
                return self::oneLine($message, 140);
            }
        }

        return self::oneLine($body, 140);
    }

    private static function oneLine(string $value, int $max): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? $value;

        if (mb_strlen($value) <= $max) {
            return $value;
        }

        return mb_substr($value, 0, $max - 1).'…';
    }
}
