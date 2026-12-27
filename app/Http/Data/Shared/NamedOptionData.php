<?php

declare(strict_types=1);

namespace App\Http\Data\Shared;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Support\SystemTemplateText;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

/** A picker option: an encrypted id and a name. */
final class NamedOptionData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}

    /**
     * Templates as options, system ones named in the request's locale.
     *
     * @param  Collection<int, Template>  $templates
     * @return list<self>
     */
    public static function forTemplates(Collection $templates): array
    {
        return $templates->map(static fn (Template $template): self => new self(
            id: EncryptedId::encode((int) $template->id),
            name: SystemTemplateText::name($template),
        ))->values()->all();
    }
}
