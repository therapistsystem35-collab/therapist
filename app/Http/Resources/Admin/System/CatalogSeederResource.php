<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\System;

use App\Core\Seeds\Enums\CatalogSeederKey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One card of the admin seeds page, with the copy of its confirm dialog.
 *
 * @mixin CatalogSeederKey
 */
final class CatalogSeederResource extends JsonResource
{
    /**
     * @return array{key: string, label: string, description: string, confirm_title: string, confirm_body: string, button_label: string}
     */
    public function toArray(Request $request): array
    {
        /** @var CatalogSeederKey $key */
        $key = $this->resource;

        return [
            'key' => $key->value,
            'label' => $key->label(),
            'description' => $key->description(),
            'confirm_title' => $key->confirmTitle(),
            'confirm_body' => $key->confirmBody(),
            'button_label' => $key->buttonLabel(),
        ];
    }
}
