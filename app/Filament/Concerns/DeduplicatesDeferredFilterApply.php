<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use Livewire\Attributes\Locked;

/**
 * Ignores duplicate Apply/Clear filter submissions within a short window.
 *
 * Used on Pattern A screens where filters commit only on explicit Apply,
 * Enter, or Clear — prevents double-fire from Enter+click races.
 */
trait DeduplicatesDeferredFilterApply
{
    private const FILTER_APPLY_DEDUPE_MS = 500;

    #[Locked]
    public string $filterApplyDedupeSignature = '';

    #[Locked]
    public float $filterApplyDedupeAt = 0.0;

    /**
     * @param  array<string, scalar|null>  $dimensions  Normalized filter values for this action
     */
    protected function shouldSkipDuplicateFilterApply(string $action, array $dimensions): bool
    {
        $payload = ['action' => $action] + $dimensions;
        ksort($payload);

        $signature = hash('xxh128', json_encode($payload, JSON_THROW_ON_ERROR));
        $nowMs = microtime(true) * 1000;

        if (
            $signature === $this->filterApplyDedupeSignature
            && ($nowMs - $this->filterApplyDedupeAt) < self::FILTER_APPLY_DEDUPE_MS
        ) {
            return true;
        }

        $this->filterApplyDedupeSignature = $signature;
        $this->filterApplyDedupeAt = $nowMs;

        return false;
    }
}
