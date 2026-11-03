<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Overlay primitive guard (shadcn migration, Phase 5)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (Phase 5), deleted when done (git history)
|
| Each overlay in components/common is built on its shadcn (Radix) primitive,
| which owns the portal, focus trap, scroll lock, Esc and outside-click
| layering. None of them brings back the hand-built versions from
| lib/overlay.ts or a createPortal of its own.
|
*/

/**
 * @return array<string, list<string>> common file => the ui primitives it must import
 */
function overlayPrimitiveMap(): array
{
    return [
        'Tooltip.tsx' => ['@/components/ui/tooltip'],
        'Popover.tsx' => ['@/components/ui/popover'],
        'DropdownMenu.tsx' => ['@/components/ui/dropdown-menu'],
        'Drawer.tsx' => ['@/components/ui/sheet'],
        'modal/ConfirmModal.tsx' => ['@/components/ui/alert-dialog'],
        'modal/FormModal.tsx' => ['@/components/ui/dialog'],
        'Toaster.tsx' => ['@/components/ui/sonner'],
    ];
}

function overlayPrimitiveSource(string $file): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/spa/components/common/'.$file);
}

test('overlays are built on their shadcn primitives', function (): void {
    $missing = [];

    foreach (overlayPrimitiveMap() as $file => $primitives) {
        $source = overlayPrimitiveSource($file);

        foreach ($primitives as $primitive) {
            if (! str_contains($source, "from '{$primitive}'")) {
                $missing[] = "{$file}: {$primitive}";
            }
        }
    }

    expect($missing)->toBe([]);
});

test('overlays bring back no hand-built portal, focus trap or scroll lock', function (): void {
    $hits = [];

    foreach (array_keys(overlayPrimitiveMap()) as $file) {
        $source = overlayPrimitiveSource($file);

        foreach (['createPortal', 'useFocusTrap', 'useBodyScrollLock', 'teleport'] as $token) {
            if (str_contains($source, $token)) {
                $hits[] = "{$file}: {$token}";
            }
        }

        if (preg_match('/<button\b/', $source) === 1) {
            $hits[] = "{$file}: <button>";
        }
    }

    expect($hits)->toBe([]);
});

test('dropdown menus are non-modal and take item parts, not a close render prop', function (): void {
    $spa = dirname(__DIR__, 3).'/resources/js/spa/';
    $hits = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($spa, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        $relative = str_replace($spa, '', str_replace('\\', '/', $file->getPathname()));
        if (! $file->isFile() || $file->getExtension() !== 'tsx' || str_starts_with($relative, 'components/ui/')) {
            continue;
        }

        $source = (string) file_get_contents($file->getPathname());
        if (preg_match('/<DropdownMenu\b[^>]*>\s*\{\s*\(\s*close\s*\)\s*=>/s', $source) === 1) {
            $hits[] = $relative;
        }
    }

    expect(overlayPrimitiveSource('DropdownMenu.tsx'))->toContain('modal={false}')
        ->and($hits)->toBe([]);
});

test('the hand-built focus trap and scroll lock stay deleted from lib/overlay', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/spa/lib/overlay.ts');

    expect($source)->not->toContain('useFocusTrap')
        ->and($source)->not->toContain('useBodyScrollLock');
});

test('form modal keeps its close guard, unsaved key, body hook and toast exemption', function (): void {
    $source = overlayPrimitiveSource('modal/FormModal.tsx');

    expect($source)->toContain('beforeClose(onClose)')
        ->and($source)->toContain('if (pending)')
        ->and($source)->toContain('data-unsaved-key={dirtyKey}')
        ->and($source)->toContain('data-modal-body')
        ->and($source)->toContain('[data-sonner-toaster]');
});

test('no page or shell passes the removed teleport prop', function (): void {
    $spa = dirname(__DIR__, 3).'/resources/js/spa/';
    $hits = [];

    foreach (['pages', 'shells'] as $directory) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($spa.$directory, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'tsx') {
                continue;
            }

            if (preg_match('/\bteleport\b/', (string) file_get_contents($file->getPathname())) === 1) {
                $hits[] = str_replace($spa, '', str_replace('\\', '/', $file->getPathname()));
            }
        }
    }

    sort($hits);

    expect($hits)->toBe([]);
});

test('only ui/sonner and the lib/toast facade import sonner, and next-themes stays out', function (): void {
    $root = dirname(__DIR__, 3).'/';
    $spa = $root.'resources/js/spa/';
    $hits = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($spa, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        $relative = str_replace($spa, '', str_replace('\\', '/', $file->getPathname()));
        if (! $file->isFile() || ! in_array($file->getExtension(), ['ts', 'tsx'], true)) {
            continue;
        }

        $source = (string) file_get_contents($file->getPathname());
        if (str_contains($source, 'next-themes')) {
            $hits[] = "{$relative}: next-themes";
        }
        if ($relative !== 'components/ui/sonner.tsx' && ! str_starts_with($relative, 'lib/toast/') && preg_match('/from [\'"]sonner[\'"]/', $source) === 1) {
            $hits[] = "{$relative}: sonner";
        }
    }

    $package = json_decode((string) file_get_contents($root.'package.json'), true);
    $dependencies = array_keys(array_merge($package['dependencies'] ?? [], $package['devDependencies'] ?? []));

    sort($hits);

    expect($hits)->toBe([])
        ->and($dependencies)->toContain('sonner')
        ->and($dependencies)->not->toContain('next-themes')
        ->and($dependencies)->not->toContain('cn');
});

test('the page-owned popover parts stay deleted and InfoTip is a Popover', function (): void {
    $spa = dirname(__DIR__, 3).'/resources/js/spa/';
    $hits = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($spa, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        $relative = str_replace($spa, '', str_replace('\\', '/', $file->getPathname()));
        if (! $file->isFile() || ! in_array($file->getExtension(), ['ts', 'tsx'], true) || str_starts_with($relative, 'components/ui/')) {
            continue;
        }

        if (preg_match('/\b(PopoverAnchor|PopoverPanel)\b/', (string) file_get_contents($file->getPathname()), $match) === 1) {
            $hits[] = "{$relative}: {$match[1]}";
        }
    }

    sort($hits);

    expect($hits)->toBe([])
        ->and(overlayPrimitiveSource('InfoTip.tsx'))->toContain("from './Popover'");
});
