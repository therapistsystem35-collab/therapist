<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use RuntimeException;

final class KnowledgePromptReader
{
    public function firstRequestPrompt(): string
    {
        return $this->firstFence(
            base_path('docs/[13] Agentic AI/[13.2] Prompts/first-request-base-prompt.md'),
        );
    }

    public function secondRequestPrompt(): string
    {
        return $this->firstFence(
            base_path('docs/[13] Agentic AI/[13.2] Prompts/second-request-base-prompt.md'),
        );
    }

    private function firstFence(string $path): string
    {
        if (! is_file($path)) {
            throw new CaseAgentBriefCannotGenerateException;
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new CaseAgentBriefCannotGenerateException;
        }

        if (preg_match('/```(?:[a-zA-Z0-9_-]+)?\n(.*?)```/s', $contents, $matches) !== 1) {
            throw new RuntimeException('Knowledge prompt fence is missing.');
        }

        $prompt = trim($matches[1]);

        if ($prompt === '') {
            throw new CaseAgentBriefCannotGenerateException;
        }

        return $prompt;
    }
}
