<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Cases;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Models\FormEntry;
use Illuminate\Support\Collection;

/**
 * The template rows of a case (assessments) or a session: name and whether it was filled.
 */
final class CaseTemplateEntryRows
{
    /**
     * @param  Collection<int, FormEntry>  $entries
     * @return list<array{id: string, name: string, filled: bool}>
     */
    public static function of(Collection $entries): array
    {
        return $entries->map(static fn (FormEntry $entry): array => [
            'id' => EncryptedId::encode((int) $entry->id),
            'name' => (string) ($entry->template?->name ?? 'Template'),
            'filled' => $entry->filled_at !== null,
        ])->values()->all();
    }
}
