<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Interface\Repositories;

use App\Domains\Injuries\Models\InjuryDocument;
use Illuminate\Database\Eloquent\Collection;

interface IInjuryDocumentRepository
{
    public function listForCase(int $injuryId): Collection;

    public function findById(int $id): ?InjuryDocument;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): InjuryDocument;

    public function delete(InjuryDocument $document): void;
}
