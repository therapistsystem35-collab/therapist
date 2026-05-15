<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Repositories;

use App\Domains\Injuries\Interface\Repositories\IInjuryDocumentRepository;
use App\Domains\Injuries\Models\InjuryDocument;
use Illuminate\Database\Eloquent\Collection;

class InjuryDocumentRepository implements IInjuryDocumentRepository
{
    public function listForCase(int $injuryId): Collection
    {
        return InjuryDocument::query()
            ->where('injury_id', $injuryId)
            ->with('uploader')
            ->orderByDesc('created_at')
            ->get();
    }

    public function findById(int $id): ?InjuryDocument
    {
        return InjuryDocument::query()->find($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): InjuryDocument
    {
        return InjuryDocument::query()->create($attributes);
    }

    public function delete(InjuryDocument $document): void
    {
        $document->delete();
    }
}
