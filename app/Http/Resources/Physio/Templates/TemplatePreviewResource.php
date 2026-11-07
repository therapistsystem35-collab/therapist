<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Templates;

use App\Domains\Templates\Presenters\TemplateEditorPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The SurveyJS schema of unsaved editor rows (TemplateEditorPresenter::preview), for the editor's Preview tab.
 *
 * @see TemplateEditorPresenter::preview()
 */
final class TemplatePreviewResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $schema
     */
    public function __construct(array $schema)
    {
        parent::__construct($schema);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $schema */
        $schema = $this->resource;

        return $schema;
    }
}
