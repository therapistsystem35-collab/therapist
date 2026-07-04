<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

trait ConvertsFilamentBreadcrumbsToPageItems
{
    /**
     * @param  array<string|null, string>  $breadcrumbs
     * @return list<array{label: string, url: string|null}>
     */
    protected function filamentBreadcrumbsToItems(array $breadcrumbs): array
    {
        $items = [];

        foreach ($breadcrumbs as $url => $label) {
            $items[] = [
                'label' => (string) $label,
                'url' => $url === null ? null : (string) $url,
            ];
        }

        return $items;
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    public function getPageBreadcrumbItems(): array
    {
        return $this->filamentBreadcrumbsToItems($this->getBreadcrumbs());
    }
}
