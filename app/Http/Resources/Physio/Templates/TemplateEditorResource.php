<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Templates;

use App\Domains\Templates\Presenters\TemplateEditorPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The physio template editor (TemplateEditorPresenter::draft). After a save it also carries the
 * toast `message`, with the saved template under `template`.
 *
 * @see TemplateEditorPresenter::draft()
 */
final class TemplateEditorResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $draft
     */
    public function __construct(array $draft, private readonly ?string $message = null)
    {
        parent::__construct($draft);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $draft */
        $draft = $this->resource;

        return $this->message === null ? $draft : ['message' => $this->message, 'template' => $draft];
    }
}
