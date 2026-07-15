<?php

declare(strict_types=1);

namespace App\Domains\Exports\Registry;

use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Exports\Interface\Generators\ExportGeneratorInterface;
use InvalidArgumentException;

class ExportGeneratorRegistry
{
    /** @var array<string, ExportGeneratorInterface> */
    private array $generators = [];

    public function register(ExportGeneratorInterface $generator): void
    {
        $this->generators[$generator->kind()->value] = $generator;
    }

    public function resolve(ExportKind $kind): ExportGeneratorInterface
    {
        $generator = $this->generators[$kind->value] ?? null;

        if ($generator === null) {
            throw new InvalidArgumentException("No export generator registered for kind [{$kind->value}].");
        }

        return $generator;
    }
}
