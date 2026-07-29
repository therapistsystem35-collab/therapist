<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Support;

final class FormEntryAnswerSaveQueue
{
    /** @var array<int, bool> */
    private array $inFlight = [];

    /** @var array<int, string> */
    private array $pending = [];

    /**
     * @param  callable(string $value): void  $save
     */
    public function persist(int $fieldId, string $value, callable $save): void
    {
        if ($this->inFlight[$fieldId] ?? false) {
            $this->pending[$fieldId] = $value;

            return;
        }

        $this->inFlight[$fieldId] = true;

        try {
            $nextValue = $value;

            while (true) {
                $save($nextValue);

                if (! array_key_exists($fieldId, $this->pending)) {
                    break;
                }

                $nextValue = $this->pending[$fieldId];
                unset($this->pending[$fieldId]);
            }
        } finally {
            $this->inFlight[$fieldId] = false;
        }
    }

    public function hasPending(int $fieldId): bool
    {
        return array_key_exists($fieldId, $this->pending);
    }

    public function reset(): void
    {
        $this->inFlight = [];
        $this->pending = [];
    }
}
