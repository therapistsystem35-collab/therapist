<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Shell sidebar guard (shadcn migration, Phase 8)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (Phase 8), deleted when done (git history)
|
| The panel shell is built on shadcn `sidebar` through components/common/layout/Sidebar.
| - AppShell uses the wrapper; the hand-built <aside> and shellChrome.tsx stay gone.
| - ui/sidebar.tsx writes no cookie (it would overwrite Physio's `sidebar_state`
|   from Admin and Patient); the wrapper persists under each panel's own key.
| - The Physio theme paints [data-sidebar="sidebar"] (desktop inner panel and mobile sheet),
|   in physio.css and in the Blade bootstrap that runs before Vite CSS.
| - MobileNav's More panel is the sheet-based Drawer, not a hand-built overlay.
|
*/

function shellSidebarSource(string $relative): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/'.$relative);
}

test('AppShell is built on the common Sidebar wrapper', function (): void {
    $appShell = shellSidebarSource('resources/js/spa/shells/shared/AppShell.tsx');

    expect($appShell)->toContain("from '@/components/common/layout/Sidebar'")
        ->and($appShell)->not->toContain('<aside')
        ->and($appShell)->not->toContain('fixed inset-y-0')
        ->and(file_exists(dirname(__DIR__, 3).'/resources/js/spa/shells/shared/shellChrome.tsx'))->toBeFalse();
});

test('ui/sidebar writes no cookie of its own', function (): void {
    $sidebar = shellSidebarSource('resources/js/spa/components/ui/sidebar.tsx');

    expect($sidebar)->not->toContain('document.cookie')
        ->and($sidebar)->toContain('// app:');
});

test('the wrapper persists each panel under its own key', function (): void {
    $wrapper = shellSidebarSource('resources/js/spa/components/common/layout/Sidebar.tsx');
    $appShell = shellSidebarSource('resources/js/spa/shells/shared/AppShell.tsx');

    expect($wrapper)->toContain('document.cookie')
        ->and($wrapper)->toContain('_desktop_open')
        ->and($wrapper)->toContain('data-shell=""')
        ->and($wrapper)->toContain('data-shell-sidebar=""');

    foreach (['admin_sidebar_state', 'sidebar_state', 'patient_sidebar_state'] as $cookie) {
        expect($appShell)->toContain("'{$cookie}'");
    }
});

test('the Physio and Admin themes paint the shadcn sidebar panel', function (): void {
    $css = shellSidebarSource('resources/js/spa/styles/panel-theme.css');
    $bootstrap = shellSidebarSource('resources/js/documents/critical/physio-theme.css');

    expect($css)->toContain('[data-theme="colored"] [data-sidebar="sidebar"]')
        ->and($css)->not->toContain('[data-shell-sidebar]')
        ->and($bootstrap)->toContain("html[data-theme='colored'] [data-sidebar=\"sidebar\"]")
        ->and($bootstrap)->not->toContain('[data-shell-sidebar]');
});

test('MobileNav More is the sheet-based Drawer', function (): void {
    $mobileNav = shellSidebarSource('resources/js/spa/shells/shared/MobileNav.tsx');
    $drawer = shellSidebarSource('resources/js/spa/components/common/Drawer.tsx');

    expect($mobileNav)->toContain('<Drawer side="bottom"')
        ->and($mobileNav)->not->toContain('role="dialog"')
        ->and($drawer)->toContain("from '@/components/ui/sheet'");
});
