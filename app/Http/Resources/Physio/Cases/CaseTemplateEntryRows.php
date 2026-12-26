<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Cases;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Support\SystemTemplateText;
use Illuminate\Support\Collection;

/**
 * The template rows of a case (assessments) or a session: name and whether it was filled.
 */
final class CaseTemplateEntryRows
{
    /**
     * @param  Collection<int, FormEntry>  $entries
     * @return list<array{id: string, name: string, filled: bool, assigned_at_label: string|null, filled_at_label: string|null}>
     */
    public static function of(Collection $entries): array
    {
        $service = app(FormEntryService::class);

        return $entries->map(static fn (FormEntry $entry): array => [
            'id' => EncryptedId::encode((int) $entry->id),
            'name' => SystemTemplateText::name($entry->template, 'Template'),
            'filled' => $service->isComplete($entry),
            'assigned_at_label' => $entry->assigned_at?->format(DisplayDate::PADDED),
            'filled_at_label' => $entry->filled_at?->format(DisplayDate::PADDED_TIME),
        ])->values()->all();
    }
}
