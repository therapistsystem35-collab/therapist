<?php

declare(strict_types=1);

use Illuminate\Support\Arr;

/*
|--------------------------------------------------------------------------
| Translation source guard (R7)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md (S0.2, S3.6, Z.2).
|
| lang/{en,ar}/*.php is the only source of copy. React reads it as JSON that
| `npm run i18n:build` generates at build time (S3.4), never committed.
|
| Report mode: hardcoded_strings (JSX text and literal user-facing props in
| resources/js/**\/*.tsx) stays at or below its S0 ceiling. S3.6 makes site/,
| mail/ and print/ strict; Z makes all of resources/js strict.
|
*/

require_once dirname(__DIR__, 2).'/Support/ReactOnlyDebt.php';

/**
 * Keys passed as a literal to t('…') in resources/js.
 *
 * @return array<string, list<string>> key => files using it
 */
function translationSourceReactKeys(): array
{
    $root = reactOnlyDebtRoot();
    $keys = [];

    foreach (['.ts', '.tsx'] as $suffix) {
        foreach (reactOnlyDebtFiles($root.'/resources/js', $suffix) as $file) {
            if (preg_match_all('/(?<![\w.$])t\(\s*[\'"]([^\'"]+)[\'"]/', (string) file_get_contents($file), $matches) < 1) {
                continue;
            }

            foreach ($matches[1] as $key) {
                $keys[$key][] = substr($file, strlen($root) + 1);
            }
        }
    }

    ksort($keys);

    return $keys;
}

/**
 * Laravel key resolution without booting the app: "public/nav.logo_alt" reads
 * lang/{locale}/public/nav.php and looks up logo_alt.
 */
function translationSourceHasKey(string $locale, string $key): bool
{
    $dot = strpos($key, '.');
    if ($dot === false) {
        return false;
    }

    $file = reactOnlyDebtRoot()."/lang/{$locale}/".substr($key, 0, $dot).'.php';
    if (! is_file($file)) {
        return false;
    }

    $lines = require $file;

    return is_array($lines) && Arr::has($lines, substr($key, $dot + 1));
}

test('hardcoded strings in react stay at or below the S0 ceiling', function (): void {
    $count = reactOnlyDebtCounts()['hardcoded_strings'];
    $ceiling = reactOnlyDebtCeilings()['hardcoded_strings'];

    expect($count)->toBeLessThanOrEqual(
        $ceiling,
        "hardcoded_strings went up to {$count} (ceiling {$ceiling}). Put new copy in lang/{en,ar} and read it with t().",
    );
});

test('every t() key used in react exists in lang/en and lang/ar', function (): void {
    $missing = [];

    foreach (translationSourceReactKeys() as $key => $files) {
        foreach (['en', 'ar'] as $locale) {
            if (! translationSourceHasKey($locale, $key)) {
                $missing[] = "{$locale}: {$key} (".implode(', ', array_unique($files)).')';
            }
        }
    }

    expect($missing)->toBe([]);
});

test('no generated locale json is committed', function (): void {
    $root = reactOnlyDebtRoot();
    if (! file_exists($root.'/.git')) {
        $this->markTestSkipped('Not a git checkout.');
    }

    $output = [];
    exec('git -C '.escapeshellarg($root).' ls-files -- resources/js/generated/i18n 2>/dev/null', $output);

    expect($output)->toBe([]);
});

test('the hardcoded string patterns catch jsx text and literal props only', function (): void {
    $source = <<<'TSX'
        const x = useState<string>('');
        const y = (a: number) => a < 3;
        return <Button title="Save changes" onClick={save}>Save changes</Button>;
        return <Input placeholder={t('site.name')} aria-label="Search" />;
        return <p>{t('site.lead')}</p>;
        TSX;

    expect(preg_match_all(REACT_ONLY_JSX_TEXT_PATTERN, $source))->toBe(1)
        ->and(preg_match_all(REACT_ONLY_LITERAL_PROP_PATTERN, $source))->toBe(2);
});

test('react has no hardcoded strings left', function (): void {
    expect(reactOnlyDebtCounts()['hardcoded_strings'])->toBe(0);
})->skip('Strict in phase Z of 8-react-only-frontend-plan.md');
