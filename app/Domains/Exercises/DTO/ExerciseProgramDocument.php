<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

use Barryvdh\DomPDF\PDF as DomPdf;

final readonly class ExerciseProgramDocument
{
    public function __construct(
        public DomPdf $pdf,
        public string $fileName,
    ) {}
}
