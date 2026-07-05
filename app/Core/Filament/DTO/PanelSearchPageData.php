<?php

declare(strict_types=1);

namespace App\Core\Filament\DTO;

final readonly class PanelSearchPageData
{
    public function __construct(
        public string $label,
        public string $url,
        public ?string $group,
        public ?string $icon,
    ) {}
}
