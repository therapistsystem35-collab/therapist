<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Support\SystemTemplateText;
use Illuminate\Support\Collection;

/** The assigned templates of a case or a session, as rows. */
final class CaseTemplateEntries
{
    /**
     * @param  Collection<int, FormEntry>  $entries
     * @return list<CaseTemplateEntryData>
     */
    public static function rows(Collection $entries): array
    {
        $service = app(FormEntryService::class);

        return $entries->map(static fn (FormEntry $entry): CaseTemplateEntryData => new CaseTemplateEntryData(
            id: EncryptedId::encode((int) $entry->id),
            name: SystemTemplateText::name($entry->template, 'Template'),
            filled: $service->isComplete($entry),
            assignedAtLabel: $entry->assigned_at->format(DisplayDate::PADDED),
            filledAtLabel: $entry->filled_at?->format(DisplayDate::PADDED_TIME),
        ))->values()->all();
    }
}
