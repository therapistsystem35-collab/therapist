<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Design system token guard (Phase 1)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/6-design-system-plan.md
|
| Page stylesheets must not set height, padding, border-radius, or :focus
| on a text input, select, textarea, button, or the shared control classes
| (.tm-input, .tm-btn, .fi-btn, and classes ending in -input / -textarea).
|
| The one scale is resources/js/spa/styles/tokens.css. It wins with
| !important, so a leftover page rule cannot change an input's height.
|
| Exempt: surveyjs-physio.css and appointments-fullcalendar.css (third-party
| canvases). Checkboxes, radios, toggles, and icon buttons are not the
| text control.
|
*/

/**
 * @return list<string>
 */
function designSystemTokenPageFiles(): array
{
    $root = dirname(__DIR__, 3).'/public/css/filament';
    $files = [];

    foreach (['Admin/Pages', 'Physio/Pages', 'Patient/Pages', 'Physio/Patient'] as $relative) {
        $directory = $root.'/'.$relative;
        if (! is_dir($directory)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'css') {
                $files[] = $file->getPathname();
            }
        }
    }

    $treatment = $root.'/Patient/treatment-experience.css';
    if (is_file($treatment)) {
        $files[] = $treatment;
    }

    sort($files);

    return $files;
}

function designSystemTokenIsExempt(string $path): bool
{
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

function designSystemTokenIsShapeProperty(string $name): bool
{
    return preg_match('/^(?:min-|max-)?(?:height|block-size)$|^padding(?:-|$)|^border(?:-[a-z]+)*-radius$/i', $name) === 1;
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
                    if (str_contains($part, ':focus')) {
                        $violations[] = $relative.':'.$line.' focus '.$snippet;
                        continue;
                    }

                    foreach (designSystemTokenSplitDeclarations($body) as $declaration) {
                        $name = designSystemTokenDeclarationName($declaration);
                        if ($name !== null && designSystemTokenIsShapeProperty($name)) {
                            $violations[] = $relative.':'.$line.' '.$name.' '.$snippet;
                        }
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

test('page stylesheets do not set input or button shape', function (): void {
    $violations = designSystemTokenViolations();

    expect($violations)->toBe([]);
});
