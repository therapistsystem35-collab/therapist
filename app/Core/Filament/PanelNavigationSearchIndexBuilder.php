<?php

declare(strict_types=1);

namespace App\Core\Filament;

use App\Core\Filament\DTO\PanelSearchPageData;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;

final class PanelNavigationSearchIndexBuilder
{
    /**
     * @return list<PanelSearchPageData>
     */
    public function build(): array
    {
        $pages = [];

        foreach (Filament::getNavigation() as $group) {
            $groupLabel = $group->getLabel();
            $normalizedGroup = filled($groupLabel) ? (string) $groupLabel : null;

            foreach ($group->getItems() as $item) {
                $this->collectNavigationItem($item, $normalizedGroup, $pages);
            }
        }

        usort(
            $pages,
            static fn (PanelSearchPageData $left, PanelSearchPageData $right): int => strcasecmp($left->label, $right->label),
        );

        return $pages;
    }

    /**
     * @param  list<PanelSearchPageData>  $pages
     */
    private function collectNavigationItem(NavigationItem $item, ?string $groupLabel, array &$pages): void
    {
        $childItems = $item->getChildItems();

        if ($childItems instanceof Arrayable) {
            $childItems = $childItems->toArray();
        }

        if ($childItems !== []) {
            foreach ($childItems as $childItem) {
                $this->collectNavigationItem($childItem, $groupLabel, $pages);
            }

            return;
        }

        if ($item->isHidden()) {
            return;
        }

        if (($item->getExtraAttributes()['data-nav-ghost'] ?? null) === 'upgrading') {
            return;
        }

        $url = $item->getUrl();

        if ($url === null || $item->shouldOpenUrlInNewTab() || str_contains($url, '{')) {
            return;
        }

        $pages[] = new PanelSearchPageData(
            label: $item->getLabel(),
            url: $url,
            group: $groupLabel,
            icon: $this->normalizeIcon($item->getIcon()),
        );
    }

    private function normalizeIcon(string|BackedEnum|Htmlable|null $icon): ?string
    {
        if ($icon === null) {
            return null;
        }

        if ($icon instanceof BackedEnum) {
            return (string) $icon->value;
        }

        if ($icon instanceof Htmlable) {
            return null;
        }

        return $icon;
    }
}
