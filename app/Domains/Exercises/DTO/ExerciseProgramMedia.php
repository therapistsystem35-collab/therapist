<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

/**
 * The picture block of one PDF card: a labelled strip of frames (animation)
 * or a single image. Sizes are CSS px as printed, never above the source size.
 */
final readonly class ExerciseProgramMedia
{
    /**
     * @param  list<array{uri: string, label: string|null, width: int, height: int}>  $frames
     */
    public function __construct(
        public bool $isStrip,
        public array $frames,
    ) {}

    /** Printed height of the block in CSS px, labels included. */
    public function height(): int
    {
        $tallest = 0;

        foreach ($this->frames as $frame) {
            $tallest = max($tallest, $frame['height']);
        }

        return $tallest + ($this->isStrip ? 24 : 0);
    }
}
