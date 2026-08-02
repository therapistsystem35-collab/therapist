<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use Closure;

/**
 * Request-scoped Copilot wait UX: streams one status line at a time to the Livewire widget.
 */
final class AiAssistantToolProgress
{
    private ?Closure $listener = null;

    public function listen(Closure $listener): void
    {
        $this->listener = $listener;
    }

    public function clear(): void
    {
        $this->listener = null;
    }

    /**
     * Replace the current wait status (previous line disappears).
     */
    public function checkpoint(string $label): void
    {
        $label = trim($label);

        if ($label === '' || $this->listener === null) {
            return;
        }

        ($this->listener)($this->renderHtml($label));
    }

    public function toolStarted(string $toolName): void
    {
        $this->checkpoint(AiAssistantToolLabels::for($toolName));
    }

    private function renderHtml(string $label): string
    {
        return '<div class="ai-chat-status-line">'
            .'<span class="ai-chat-status-line__marker" aria-hidden="true"></span>'
            .'<span class="ai-chat-status-line__label">'.e($label).'</span>'
            .'</div>';
    }
}
