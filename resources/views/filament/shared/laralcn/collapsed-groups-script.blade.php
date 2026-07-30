@props([
    'navGroups',
])

<script nonce="{{ $cspNonce }}" data-navigate-once>
    var collapsedGroups = JSON.parse(
        localStorage.getItem('collapsedGroups'),
    )

    if (collapsedGroups === null || collapsedGroups === 'null') {
        localStorage.setItem(
            'collapsedGroups',
            JSON.stringify(@js(
                collect($navGroups)
                    ->filter(fn (\Filament\Navigation\NavigationGroup $group): bool => $group->isCollapsed())
                    ->map(fn (\Filament\Navigation\NavigationGroup $group): string => $group->getLabel())
                    ->values()
                    ->all()
            )),
        )
    }

    collapsedGroups = JSON.parse(
        localStorage.getItem('collapsedGroups'),
    )
</script>
