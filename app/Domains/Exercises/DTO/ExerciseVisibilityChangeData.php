<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

/**
 * Rows a visibility write changes (or would change, for a preview), split by type.
 */
final readonly class ExerciseVisibilityChangeData
{
    public function __construct(
        public int $defaultCount,
        public int $customCount,
        public bool $libraryModeChanged = false,
    ) {}

    public function total(): int
    {
        return $this->defaultCount + $this->customCount;
    }

    /**
     * @return array{default_count: int, custom_count: int, total: int, library_mode_changed: bool}
     */
    public function toArray(): array
    {
        return [
            'default_count' => $this->defaultCount,
            'custom_count' => $this->customCount,
            'total' => $this->total(),
            'library_mode_changed' => $this->libraryModeChanged,
        ];
    }
}
