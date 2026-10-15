<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

/**
 * What the public play page may show. It deliberately has no patient, dose or
 * note field: the page carries nothing that identifies the patient.
 */
final readonly class SharedExercisePage
{
    /**
     * @param  list<string>  $steps
     */
    public function __construct(
        public string $name,
        public array $steps,
        public bool $hasMedia,
    ) {}
}
