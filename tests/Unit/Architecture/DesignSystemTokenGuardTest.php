<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Design system token guard (Phase 1)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (rules in 2.7, guards in Progress), deleted when done (git history).
| Originally 6-design-system-plan.md, retired in 56bc5111 (see git history).
|
| Legacy CSS sits in the `legacy` cascade layer (Stage 1). An !important
| there beats a new component, so a text input, select, textarea, button,
| or shared control class must not lock height, padding, border-radius,
| font-size, or box-shadow with !important.
|
| The scale lives in resources/js/spa/styles/tokens.css as a Tailwind
| @theme block. It does not use !important.
|
| Exempt: surveyjs-physio.css and appointments-fullcalendar.css (third-party
| canvases) and filament/app.css (the compiled Filament theme). Checkboxes,
| radios, toggles, and icon buttons are not the text control.
|
*/

// Production parity copies, to be removed when the pages move to the kit.
const DESIGN_SYSTEM_TOKEN_PARITY_EXEMPT_FILES = [
    // patient parity
    'resources/js/spa/components/common/NotificationRow.tsx',
    'resources/js/spa/components/common/ToolbarIconButton.tsx',
    'resources/js/spa/styles/patient.css',
    // physio parity
    'resources/js/spa/shells/physio/GlobalPopups.tsx',
];

/**
 * @return list<string>
 */
function designSystemTokenPageFiles(): array
{
    $root = dirname(__DIR__, 3).'/public/css/filament';
    if (! is_dir($root)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'css') {
            $files[] = $file->getPathname();
        }
    }

    sort($files);

    return $files;
}

function designSystemTokenIsExempt(string $path): bool
{
    $normalized = str_replace('\\', '/', $path);
    if (str_ends_with($normalized, 'public/css/filament/filament/app.css')) {
        return true;
    }

    $name = basename($path);

    return $name === 'surveyjs-physio.css' || $name === 'appointments-fullcalendar.css';
}

/**
 * @return list<string>
 */
function designSystemTokenSplitCommas(string $selector): array
{
    $parts = [];
    $buffer = '';
    $depth = 0;
    $length = strlen($selector);

    for ($i = 0; $i < $length; $i++) {
        $character = $selector[$i];
        if ($character === '(') {
            $depth++;
        } elseif ($character === ')') {
            $depth = max(0, $depth - 1);
        }

        if ($character === ',' && $depth === 0) {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $parts[] = $trimmed;
            }
            $buffer = '';
        } else {
            $buffer .= $character;
        }
    }

    $trimmed = trim($buffer);
    if ($trimmed !== '') {
        $parts[] = $trimmed;
    }

    return $parts;
}

function designSystemTokenRemoveFuncs(string $selector, array $names): string
{
    $changed = true;

    while ($changed) {
        $changed = false;
        foreach ($names as $name) {
            $token = ':'.$name.'(';
            $at = strpos($selector, $token);
            if ($at === false) {
                continue;
            }

            $i = $at + strlen($token);
            $depth = 1;
            $length = strlen($selector);
            while ($i < $length && $depth > 0) {
                if ($selector[$i] === '(') {
                    $depth++;
                } elseif ($selector[$i] === ')') {
                    $depth--;
                }
                $i++;
            }

            $selector = substr($selector, 0, $at).substr($selector, $i);
            $changed = true;
            break;
        }
    }

    return $selector;
}

function designSystemTokenLastCompound(string $selector): string
{
    $selector = preg_replace('/\/\*.*?\*\//s', '', $selector) ?? $selector;
    $selector = preg_replace('/::[\w-]+(?:\([^)]*\))?/', '', $selector) ?? $selector;
    $depth = 0;
    $last = 0;
    $length = strlen($selector);

    for ($i = 0; $i < $length; $i++) {
        $character = $selector[$i];
        if ($character === '(') {
            $depth++;
        } elseif ($character === ')') {
            $depth = max(0, $depth - 1);
        } elseif ($depth === 0 && ($character === '>' || $character === '+' || $character === '~')) {
            $last = $i + 1;
        } elseif ($depth === 0 && ctype_space($character)) {
            if (trim(substr($selector, 0, $i)) !== '' && trim(substr($selector, $i + 1)) !== '') {
                $last = $i + 1;
            }
        }
    }

    return trim(substr($selector, $last));
}

function designSystemTokenPieceIsControl(string $piece): bool
{
    if (preg_match('/checkbox|radio|toggle|switch|icon-btn|icon-button|data-sidebar|pill-input|check-input/i', $piece) === 1) {
        return false;
    }

    $subject = designSystemTokenLastCompound($piece);
    $subject = designSystemTokenRemoveFuncs($subject, ['has', 'not']);

    if (preg_match("/\\[type\\s*=\\s*['\"]?(?:checkbox|radio|hidden|file|range|color|image)\\b/i", $subject) === 1) {
        return false;
    }

    $type = '/(?<![.\\w#-])(?:input|button|textarea|select)(?![\\w-])/';
    $class = '/(?<![.\\w-])\\.(?:tm-input|tm-btn|fi-btn|fi-icon-btn|fi-input|fi-textarea|fi-select-input)(?![\\w])/';
    $field = '/(?<![.\\w-])\\.[\\w-]*(?:input|textarea)(?![\\w-])/';

    return preg_match($type, $subject) === 1
        || preg_match($class, $subject) === 1
        || preg_match($field, $subject) === 1;
}

/**
 * @return list<string>
 */
function designSystemTokenSplitDeclarations(string $body): array
{
    $parts = [];
    $buffer = '';
    $depth = 0;
    $length = strlen($body);

    for ($i = 0; $i < $length; $i++) {
        $character = $body[$i];
        if ($character === '(') {
            $depth++;
            $buffer .= $character;
        } elseif ($character === ')') {
            $depth = max(0, $depth - 1);
            $buffer .= $character;
        } elseif ($character === ';' && $depth === 0) {
            $parts[] = $buffer;
            $buffer = '';
        } else {
            $buffer .= $character;
        }
    }

    if (trim($buffer) !== '') {
        $parts[] = $buffer;
    }

    return $parts;
}

function designSystemTokenDeclarationName(string $declaration): ?string
{
    $raw = trim(preg_replace('/\/\*.*?\*\//s', '', $declaration) ?? $declaration);
    if ($raw === '' || str_starts_with($raw, '/*')) {
        return null;
    }

    return trim(explode(':', $raw, 2)[0]);
}

function designSystemTokenIsLockedProperty(string $name): bool
{
    return preg_match('/^(?:min-|max-)?(?:height|block-size)$|^padding(?:-|$)|^border(?:-[a-z]+)*-radius$|^font-size$|^box-shadow$/i', $name) === 1;
}

/**
 * @return list<string>
 */
function designSystemTokenViolationsIn(string $css, string $relative): array
{
    $violations = [];

    $walk = function (string $text, int $lineBase) use (&$walk, &$violations, $relative): void {
        $i = 0;
        $length = strlen($text);

        while ($i < $length) {
            if (str_starts_with(substr($text, $i), '/*')) {
                $end = strpos($text, '*/', $i + 2);
                $i = $end === false ? $length : $end + 2;

                continue;
            }

            if (ctype_space($text[$i])) {
                $i++;

                continue;
            }

            $brace = strpos($text, '{', $i);
            if ($brace === false) {
                break;
            }

            $prelude = substr($text, $i, $brace - $i);
            $depth = 1;
            $j = $brace + 1;
            while ($j < $length && $depth > 0) {
                if ($text[$j] === '{') {
                    $depth++;
                } elseif ($text[$j] === '}') {
                    $depth--;
                }
                $j++;
            }

            $body = substr($text, $brace + 1, $j - $brace - 2);
            $header = trim($prelude);
            $line = $lineBase + substr_count(substr($text, 0, $i), "\n");

            if (str_starts_with($header, '@')) {
                $walk($body, $lineBase + substr_count(substr($text, 0, $brace + 1), "\n"));
            } else {
                foreach (designSystemTokenSplitCommas($header) as $part) {
                    if (! designSystemTokenPieceIsControl($part)) {
                        continue;
                    }

                    $snippet = preg_replace('/\s+/', ' ', $part) ?? $part;

                    foreach (designSystemTokenSplitDeclarations($body) as $declaration) {
                        $name = designSystemTokenDeclarationName($declaration);
                        if ($name === null || ! designSystemTokenIsLockedProperty($name)) {
                            continue;
                        }

                        if (preg_match('/!important/i', $declaration) !== 1) {
                            continue;
                        }

                        $violations[] = $relative.':'.$line.' '.$name.' '.$snippet;
                    }
                }
            }

            $i = $j;
        }
    };

    $walk($css, 1);

    return $violations;
}

/**
 * @return list<string>
 */
function designSystemTokenViolations(): array
{
    $root = dirname(__DIR__, 3).'/';
    $violations = [];

    foreach (designSystemTokenPageFiles() as $path) {
        if (designSystemTokenIsExempt($path)) {
            continue;
        }

        $relative = str_replace($root, '', $path);
        $violations = array_merge(
            $violations,
            designSystemTokenViolationsIn((string) file_get_contents($path), $relative),
        );
    }

    return $violations;
}

test('legacy stylesheets do not lock control shape with important', function (): void {
    $violations = designSystemTokenViolations();

    expect($violations)->toBe([]);
});

test('tokens.css defines the shadcn tokens and the theme scale without an important lock', function (): void {
    $css = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/spa/styles/tokens.css');

    foreach ([
        '--background:', '--foreground:', '--card:', '--popover:',
        '--primary:', '--primary-foreground:', '--secondary:', '--muted:', '--muted-foreground:',
        '--accent:', '--destructive:', '--border:', '--input:', '--ring:', '--radius:',
        '--success: #047857;', '--warning: #b45309;', '--violet: #6d28d9;', '--info: #1d4ed8;',
    ] as $raw) {
        expect($css)->toContain($raw);
    }

    expect($css)->toContain('@theme inline')
        ->and($css)->toContain('--color-primary: var(--primary);')
        ->and($css)->toContain('--color-muted-foreground: var(--muted-foreground);')
        ->and($css)->not->toContain('--color-surface')
        ->and($css)->not->toContain('--color-danger')
        ->and($css)->toContain('--radius-sm: calc(var(--radius) - 4px);')
        ->and($css)->toContain('--radius-md: calc(var(--radius) - 2px);')
        ->and($css)->toContain('--radius-lg: var(--radius);')
        ->and($css)->toContain('--radius-xl: calc(var(--radius) + 4px);')
        ->and($css)->toContain('--radius-md: calc(var(--radius) - 2px);')
        ->and($css)->not->toContain('--radius-control')
        ->and($css)->not->toContain('--radius-card')
        ->and($css)->not->toContain('tl-shell-content')
        ->and($css)->not->toContain('--spacing-control:')
        ->and($css)->not->toContain('--text-control')
        ->and($css)->toContain('--text-label:')
        ->and($css)->toContain('--text-error:')
        ->and($css)->toContain('--text-page-title:')
        ->and($css)->toContain('--text-section-title:')
        ->and($css)->toContain('--spacing-page-gutter: var(--page-gutter);')
        ->and($css)->toContain('--container-content: var(--content-max);')
        ->and($css)->toContain('--shadow-card:')
        ->and($css)->toContain('--shadow-focus:')
        ->and($css)->not->toMatch('/--color-(primary|surface|border|muted|danger):\s*#/')
        ->and($css)->not->toContain('--tl-control-height:')
        ->and($css)->not->toContain('!important');
});

test('the dark variant follows the stored panel theme', function (): void {
    $app = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/spa/styles/app.css');

    expect($app)->toContain('@custom-variant dark (&:where([data-theme="dark"], [data-theme="dark"] *));');
});

test('panel stylesheets import the spa entry without a legacy layer', function (): void {
    $root = dirname(__DIR__, 3).'/resources/js/spa/styles';
    $app = (string) file_get_contents($root.'/app.css');

    expect($app)->not->toContain('@layer legacy')
        ->and($app)->toContain("@import 'tailwindcss';")
        ->and($app)->toContain("@import './tokens.css';");

    $vite = (string) file_get_contents(dirname(__DIR__, 3).'/vite.config.js');

    foreach (['admin.css', 'physio.css', 'patient.css'] as $sheet) {
        $css = (string) file_get_contents($root.'/'.$sheet);
        expect($css)->toContain("@import './app.css';")
            ->and($css)->not->toContain('layer(legacy)')
            ->and($vite)->toContain("'resources/js/spa/styles/{$sheet}'");
    }
});

test('each portal sets only its primary color, and physio themes swap surfaces', function (): void {
    $root = dirname(__DIR__, 3).'/resources/js/spa/styles';
    $oldName = '/--color-[a-z-]+\s*:/';

    $admin = (string) file_get_contents($root.'/admin.css');
    expect($admin)->toContain('[data-portal="admin"]')
        ->and($admin)->toContain('--primary: var(--brand-admin);')
        ->and($admin)->not->toContain('--background:')
        ->and($admin)->not->toMatch($oldName);

    if (! in_array('resources/js/spa/styles/patient.css', DESIGN_SYSTEM_TOKEN_PARITY_EXEMPT_FILES, true)) {
        $patient = (string) file_get_contents($root.'/patient.css');
        preg_match('/\[data-portal="patient"\]\s*\{([^}]*)\}/', $patient, $patientBase);
        expect($patient)->toContain('[data-portal="patient"]')
            ->and($patient)->toContain('--primary: var(--brand-patient);')
            ->and($patientBase[1] ?? '')->not->toContain('--background:')
            ->and($patient)->toContain('[data-portal="patient"][data-theme="dark"]')
            ->and($patient)->toContain("@import './dark-theme.css';")
            ->and($patient)->not->toMatch($oldName);
    }

    $palette = (string) file_get_contents($root.'/palette.css');
    expect($palette)->toContain('--brand: #1a6b9e;')
        ->and($palette)->toContain('--brand-admin: #3e6ab3;')
        ->and($palette)->toContain('--brand-patient: #0369a1;')
        ->and($palette)->toContain('--dark-primary-physio: #2a7ac0;')
        ->and($palette)->toContain('--dark-page: #0f172a;');

    expect((string) file_get_contents($root.'/dark-theme.css'))->toContain('--background: var(--dark-page);');

    $physio = (string) file_get_contents($root.'/physio.css');
    expect($physio)->toContain('--primary: var(--brand);')
        ->and($physio)->toContain('--primary: var(--dark-primary-physio);')
        ->and($physio)->toContain("@import './panel-theme.css';")
        ->and($physio)->not->toMatch($oldName)
        ->and($physio)->not->toContain('--radius-')
        ->and($physio)->not->toContain('--spacing-');

    expect($admin)->toContain("@import './panel-theme.css';");

    $panel = (string) file_get_contents($root.'/panel-theme.css');
    expect($panel)->toContain('[data-theme="colored"]')
        ->and($panel)->toContain('[data-theme="white"]')
        ->and($panel)->toContain('[data-theme="dark"]')
        ->and($panel)->toContain('--background: #ffffff;')
        ->and($panel)->toContain("@import './dark-theme.css';")
        ->and($panel)->toContain('--border:')
        ->and($panel)->toContain('--muted-foreground:')
        ->and($panel)->not->toMatch($oldName)
        ->and($panel)->not->toContain('--radius-')
        ->and($panel)->not->toContain('--spacing-');
});

test('code uses the shadcn token names, not the pre-shadcn ones', function (): void {
    $spa = dirname(__DIR__, 3).'/resources/js/spa/';
    $violations = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($spa, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        $extension = $file->getExtension();
        if (! $file->isFile() || ! in_array($extension, ['ts', 'tsx', 'css'], true)) {
            continue;
        }

        $relative = str_replace($spa, '', str_replace('\\', '/', $file->getPathname()));
        if ($relative === 'styles/tokens.css' || in_array('resources/js/spa/'.$relative, DESIGN_SYSTEM_TOKEN_PARITY_EXEMPT_FILES, true)) {
            continue;
        }

        $source = (string) file_get_contents($file->getPathname());

        // `text-muted` is now shadcn's muted *background* color; text uses text-muted-foreground.
        if ($extension !== 'css' && preg_match('/(?<![\w-])text-muted(?![\w-])/', $source) === 1) {
            $violations[] = "{$relative}: text-muted (use text-muted-foreground)";
        }

        // Utilities read the raw variables (@theme inline), so --color-* reads and overrides do nothing.
        if (preg_match('/--color-(?:primary|surface|foreground|border|muted|success|danger|warning|background|destructive)(?![\w-])/', $source) === 1) {
            $violations[] = "{$relative}: --color-* token (use the raw name: --primary, --background, --muted-foreground, --destructive, …)";
        }

        // Phase 9 removed the pre-shadcn aliases; their classes and variables must not come back.
        if ($extension !== 'css' && preg_match('/(?<![\w-])(?:bg-surface|(?:bg|text|border|ring|outline|fill|stroke|divide|placeholder|caret|accent|shadow)-danger|rounded(?:-[a-z]{1,2})?-(?:control|card))(?![\w-])/', $source, $match) === 1) {
            $violations[] = "{$relative}: {$match[0]} (use bg-background / bg-card, *-destructive, rounded-md / rounded-lg)";
        }

        if (preg_match('/--radius-(?:control|card)(?![\w-])|tl-shell-content|physio-page-baseline/', $source, $match) === 1) {
            $violations[] = "{$relative}: {$match[0]} (removed in Phase 9)";
        }

        if (! str_starts_with($relative, 'components/ui/') && preg_match('/\[color-mix\(/', $source) === 1) {
            $violations[] = "{$relative}: [color-mix(…)] class (use an opacity modifier such as bg-primary/12)";
        }
    }

    expect($violations)->toBe([]);
});

/** The hex value of `$name` declared directly in the `$selector { … }` block of `$css`, or null. */
function designSystemTokenValue(string $css, string $selector, string $name): ?string
{
    if (preg_match('/'.preg_quote($selector, '/').'\s*\{([^}]*)\}/', $css, $block) !== 1) {
        return null;
    }

    if (preg_match('/(?<![\w-])'.preg_quote($name, '/').':\s*(#[0-9a-fA-F]{6}|var\(--[\w-]+\))\s*;/', $block[1], $value) !== 1) {
        return null;
    }

    if (preg_match('/^var\((--[\w-]+)\)$/', $value[1], $reference) !== 1) {
        return strtolower($value[1]);
    }

    // Portal sheets name a color from the one place it is spelled out.
    $palette = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/spa/styles/palette.css');

    return designSystemTokenValue($palette, ':root', $reference[1]);
}

/** $top at $alpha over $bottom, as #rrggbb (a Tailwind `bg-x/10` tint on its surface). */
function designSystemMix(string $top, string $bottom, float $alpha): string
{
    $a = array_map('hexdec', str_split(ltrim($top, '#'), 2));
    $b = array_map('hexdec', str_split(ltrim($bottom, '#'), 2));

    return '#'.implode('', array_map(
        fn (int $i): string => sprintf('%02x', (int) round($a[$i] * $alpha + $b[$i] * (1 - $alpha))),
        [0, 1, 2],
    ));
}

/** WCAG 2.x contrast ratio of two #rrggbb colors. */
function designSystemContrast(string $a, string $b): float
{
    $luminance = function (string $hex): float {
        $channels = array_map(
            fn (string $pair): float => hexdec($pair) / 255,
            str_split(ltrim($hex, '#'), 2),
        );
        $linear = array_map(
            fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4,
            $channels,
        );

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    };

    $high = max($luminance($a), $luminance($b));
    $low = min($luminance($a), $luminance($b));

    return ($high + 0.05) / ($low + 0.05);
}

test('text on the primary color meets WCAG AA in every portal and theme (Q6)', function (): void {
    $root = dirname(__DIR__, 3).'/resources/js/spa/styles';
    $css = fn (string $sheet): string => (string) file_get_contents("{$root}/{$sheet}.css");
    $defaultForeground = designSystemTokenValue($css('tokens'), ':root', '--primary-foreground');

    // [label, sheet, selector that sets --primary, selector that sets --primary-foreground (null = :root default)]
    $pairs = [
        ['admin', 'admin', '[data-portal="admin"]', null],
        ['auth', 'auth', "[data-portal='auth']", null],
        ['booking', 'booking', "[data-portal='booking']", null],
        ['public', 'public', "[data-portal='public']", null],
        ['site', 'site', "[data-portal='site']", null],
        ['patient', 'patient', '[data-portal="patient"]', null],
        ['patient dark', 'patient', '[data-portal="patient"][data-theme="dark"]', null],
        ['physio', 'physio', '[data-portal="physio"]', null],
        ['physio dark', 'physio', '[data-portal="physio"][data-theme="dark"]', null],
        ['physio colored rail', 'physio', '[data-portal="physio"][data-theme="colored"] [data-sidebar="sidebar"]', '[data-portal="physio"][data-theme="colored"] [data-sidebar="sidebar"]'],
        ['admin dark', 'admin', '[data-portal="admin"][data-theme="dark"]', null],
        ['admin colored rail', 'admin', '[data-portal="admin"][data-theme="colored"] [data-sidebar="sidebar"]', '[data-portal="admin"][data-theme="colored"] [data-sidebar="sidebar"]'],
    ];

    $failures = [];
    foreach ($pairs as [$label, $sheet, $primarySelector, $foregroundSelector]) {
        if (in_array("resources/js/spa/styles/{$sheet}.css", DESIGN_SYSTEM_TOKEN_PARITY_EXEMPT_FILES, true)) {
            continue;
        }

        $primary = designSystemTokenValue($css($sheet), $primarySelector, '--primary');
        $foreground = $foregroundSelector === null
            ? $defaultForeground
            : designSystemTokenValue($css($sheet), $foregroundSelector, '--primary-foreground');

        if ($primary === null || $foreground === null) {
            $failures[] = "{$label}: --primary or --primary-foreground not found";

            continue;
        }

        $ratio = designSystemContrast($primary, $foreground);
        if ($ratio < 4.5) {
            $failures[] = sprintf('%s: %s on %s is %.2f:1', $label, $foreground, $primary, $ratio);
        }
    }

    // Q6 decision: text on primary stays white; the accents are deepened instead. Only the Physio and
    // Admin colored rails (where --primary is white) set their own --primary-foreground.
    foreach (['patient', 'physio', 'admin', 'panel-theme'] as $sheet) {
        $overrides = preg_match_all('/--primary-foreground:/', $css($sheet));
        expect($overrides)->toBe(in_array($sheet, ['physio', 'admin'], true) ? 1 : 0);
    }

    expect($failures)->toBe([]);
});

test('status and muted colors meet WCAG AA in every theme, as fills and as text', function (): void {
    $root = dirname(__DIR__, 3).'/resources/js/spa/styles';
    $css = fn (string $sheet): string => (string) file_get_contents("{$root}/{$sheet}.css");
    $light = ['tokens', ':root'];

    // [sheet, selector] blocks, most specific first. Dark has no fallback: it must declare every color it uses.
    $themes = [
        'light' => [$light],
        'physio / admin colored' => [['panel-theme', ':is([data-portal="physio"], [data-portal="admin"])[data-theme="colored"]'], $light],
        'physio / admin white' => [['panel-theme', ':is([data-portal="physio"], [data-portal="admin"])[data-theme="white"]'], $light],
        'dark' => [['dark-theme', '[data-portal="patient"][data-theme="dark"]']],
    ];

    // [text, background]: each status fill with its own text, each status as text on the page and on a card, muted text.
    $pairs = [];
    foreach (['success', 'warning', 'destructive', 'violet', 'info'] as $status) {
        $pairs[] = ["--{$status}-foreground", "--{$status}"];
        $pairs[] = ["--{$status}", '--background'];
        $pairs[] = ["--{$status}", '--card'];
    }
    $pairs[] = ['--muted-foreground', '--muted'];
    $pairs[] = ['--muted-foreground', '--background'];
    // Case field label (between muted and foreground).
    $pairs[] = ['--field-label-foreground', '--card'];
    $pairs[] = ['--field-label-foreground', '--background'];

    $failures = [];
    foreach ($themes as $label => $layers) {
        $value = function (string $name) use ($layers, $css): ?string {
            foreach ($layers as [$sheet, $selector]) {
                $found = designSystemTokenValue($css($sheet), $selector, $name);
                if ($found !== null) {
                    return $found;
                }
            }

            return null;
        };

        foreach ($pairs as [$text, $background]) {
            $textValue = $value($text);
            $backgroundValue = $value($background);
            if ($textValue === null || $backgroundValue === null) {
                $failures[] = "{$label}: {$text} or {$background} not found";

                continue;
            }

            $ratio = designSystemContrast($textValue, $backgroundValue);
            if ($ratio < 4.5) {
                $failures[] = sprintf('%s: %s (%s) on %s (%s) is %.2f:1', $label, $text, $textValue, $background, $backgroundValue, $ratio);
            }
        }

        // Soft status badge as drawn (ui/badge.tsx): -soft-foreground text on a 10% status tint over the card.
        foreach (['success', 'warning', 'destructive', 'violet', 'info'] as $status) {
            $text = $value("--{$status}-soft-foreground");
            $fill = $value("--{$status}");
            $card = $value('--card');
            if ($text === null || $fill === null || $card === null) {
                $failures[] = "{$label}: --{$status}-soft-foreground, --{$status} or --card not found";

                continue;
            }

            $tint = designSystemMix($fill, $card, 0.10);
            $ratio = designSystemContrast($text, $tint);
            if ($ratio < 4.5) {
                $failures[] = sprintf('%s: soft %s badge (%s on %s) is %.2f:1', $label, $status, $text, $tint, $ratio);
            }
        }
    }

    expect($failures)->toBe([]);
});

test('status badges are soft tints, never solid fills (Badge is the only status pill)', function (): void {
    $badge = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/spa/components/ui/badge.tsx');

    foreach (['success', 'warning', 'destructive', 'info'] as $status) {
        expect($badge)->toContain("bg-{$status}/10 text-{$status}-soft-foreground");
    }

    // Pages, shells and the public site draw statuses through Badge, never a solid status fill of their own.
    $violations = [];
    $roots = ['resources/js/spa/pages', 'resources/js/spa/shells', 'resources/js/site'];
    foreach ($roots as $root) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3).'/'.$root, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! preg_match('/\.tsx?$/', $file->getFilename()) || str_contains($file->getFilename(), '.test.')) {
                continue;
            }
            if (preg_match('/\bbg-(?:success|warning|destructive|info)(?![\/\w-])/', (string) file_get_contents($file->getPathname())) === 1) {
                $relative = str_replace(dirname(__DIR__, 3).'/', '', $file->getPathname());
                if (in_array($relative, DESIGN_SYSTEM_TOKEN_PARITY_EXEMPT_FILES, true)) {
                    continue;
                }

                $violations[] = $relative;
            }
        }
    }

    expect($violations)->toBe([]);
});

/**
 * A physio parity token as a plain #rrggbb, or null when it is a color-mix or unknown.
 * Lookup order: physio.css [data-portal="physio"], appointment-palette.css :root, tokens.css :root, palette.css :root;
 * `var()` references are followed through the same order.
 */
function physioParityColor(string $name, int $depth = 0): ?string
{
    if ($depth > 8) {
        return null;
    }

    $root = dirname(__DIR__, 3).'/resources/js/spa/styles/';
    $sources = [
        ['physio', '[data-portal="physio"]'],
        ['appointment-palette', ':root'],
        ['tokens', ':root'],
        ['palette', ':root'],
    ];

    foreach ($sources as [$sheet, $selector]) {
        $css = (string) file_get_contents($root.$sheet.'.css');
        if (preg_match('/'.preg_quote($selector, '/').'\s*\{([^}]*)\}/', $css, $block) !== 1) {
            continue;
        }

        if (preg_match('/(?<![\w-])'.preg_quote($name, '/').':\s*([^;]+);/', $block[1], $declared) !== 1) {
            continue;
        }

        $value = trim($declared[1]);
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1) {
            return strtolower($value);
        }

        if (preg_match('/^var\((--[\w-]+)\)$/', $value, $reference) === 1) {
            return physioParityColor($reference[1], $depth + 1);
        }

        return null;
    }

    return null;
}

test('physio parity colors meet AA, or the Filament ratio they are pinned to', function (): void {
    $failures = [];

    $check = function (string $text, string $background, float $minimum) use (&$failures): void {
        $textValue = physioParityColor($text);
        $backgroundValue = physioParityColor($background);
        if ($textValue === null || $backgroundValue === null) {
            $failures[] = "{$text} or {$background} is not a plain color";

            return;
        }

        $ratio = designSystemContrast($textValue, $backgroundValue);
        if ($ratio < $minimum) {
            $failures[] = sprintf('%s (%s) on %s (%s) is %.2f:1, needs %.2f', $text, $textValue, $background, $backgroundValue, $ratio, $minimum);
        }
    };

    $aa = [
        ['--soft-info-foreground', '--soft-info'],
        ['--soft-info-hover-foreground', '--soft-info-hover'],
        ['--soft-warning-foreground', '--soft-warning'],
        ['--soft-warning-hover-foreground', '--soft-warning-hover'],
        ['--soft-danger-foreground', '--soft-danger'],
        ['--soft-danger-hover-foreground', '--soft-danger-hover'],
        ['--status-success-foreground', '--status-success'],
        ['--status-warning-foreground', '--status-warning'],
        ['--status-danger-foreground', '--status-danger'],
        ['--kv-label-foreground', '--kv-label'],
        ['--kv-value', '--kv'],
        ['--kv-value-muted', '--kv'],
        ['--modal-title', '--modal-header'],
        ['--modal-subtitle', '--modal-header'],
        ['--choice-foreground', '--choice'],
        ['--appt-day-paid-foreground', '--appt-day-paid'],
        ['--appt-day-unpaid-foreground', '--appt-day-unpaid'],
        ['--location-chip-foreground', '--location-chip'],
        ['--appt-scheduled-pill-foreground', '--appt-scheduled-pill'],
        ['--appt-completed-pill-foreground', '--appt-completed-pill'],
        ['--appt-missed-pill-foreground', '--appt-missed-pill'],
        ['--appt-initial-foreground', '--appt-initial'],
        ['--appt-reassessment-foreground', '--appt-reassessment'],
        ['--appt-discharge-foreground', '--appt-discharge'],
        ['--empty-state-description', '--background'],
    ];
    foreach ($aa as [$text, $background]) {
        $check($text, $background, 4.5);
    }

    // The selected choice is a 10% brand tint over white.
    $brand = physioParityColor('--brand');
    if ($brand === null) {
        $failures[] = '--brand is not a plain color';
    } else {
        $ratio = designSystemContrast($brand, designSystemMix($brand, '#ffffff', 0.10));
        if ($ratio < 4.5) {
            $failures[] = sprintf('selected choice (--brand on its 10%% tint) is %.2f:1', $ratio);
        }
    }

    // Filament parity (user decision 2026-11-19): drawn below AA on main; the floor stops it getting worse.
    $pinned = [
        ['--appt-cancelled-pill-foreground', '--appt-cancelled-pill', 4.35],
        ['--payment-unpaid-foreground', '--payment-unpaid', 4.35],
        ['--appt-complete-foreground', '--appt-complete', 2.2],
        ['--label-section', '--background', 2.5],
        ['--section-subtitle', '--modal-header', 2.4],
    ];
    foreach ($pinned as [$text, $background, $floor]) {
        $check($text, $background, $floor);
    }

    // Dark tints are color-mix values the guard cannot measure; the plain dark text colors are checked on the page.
    foreach (['--red-300', '--green-300', '--amber-300', '--dark-success-dot-text', '--dark-warning-dot-text'] as $text) {
        $check($text, '--dark-page', 4.5);
    }

    expect($failures)->toBe([]);
});
