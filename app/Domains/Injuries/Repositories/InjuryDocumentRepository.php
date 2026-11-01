<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Repositories;

use App\Domains\Injuries\Models\InjuryDocument;
use Illuminate\Database\Eloquent\Collection;

class InjuryDocumentRepository
{
    /**
     * Soft cap for case-detail document chrome (newest first).
     */
    public const int CASE_LIST_MAX = 50;

    public function listForCase(int $injuryId): Collection
    {
        return InjuryDocument::query()
            ->where('injury_id', $injuryId)
            ->with('uploader')
            ->orderByDesc('created_at')
            ->limit(self::CASE_LIST_MAX)
            ->get();
    }

    /**
     * Every document on the given cases, newest first. No case-detail cap.
     *
     * @param  list<int>  $injuryIds
     */
    public function listForInjuryIds(array $injuryIds): Collection
    {
        if ($injuryIds === []) {
            return new Collection;
        }

        return InjuryDocument::query()
            ->whereIn('injury_id', $injuryIds)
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
