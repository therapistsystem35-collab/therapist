<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Templates;

use App\Domains\Templates\Presenters\TemplateResponsePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The responses tab of the template editor: the overview by question, or one submission
 * (TemplateResponsePresenter::overview / ::submission).
 *
 * @see TemplateResponsePresenter
 */
final class TemplateResponsesResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $view
     */
    public function __construct(array $view)
    {
        parent::__construct($view);
    }

    /** A draft template collects nothing yet. */
    public static function notCollecting(): self
    {
        return new self(['collecting' => false, 'total' => 0, 'filled' => 0, 'questions' => [], 'first_entry_id' => null]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> */
        return $this->resource;
    }
}
