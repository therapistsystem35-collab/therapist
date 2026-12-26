<?php

declare(strict_types=1);

use Illuminate\Support\Arr;

/*
|--------------------------------------------------------------------------
| Translation source guard (R7)
|--------------------------------------------------------------------------
|
| lang/{en,ar}/*.php is the only source of copy. React reads it as JSON that
| `npm run i18n:build` generates at build time (S3.4), never committed.
|
| Strict since phase Z: no JSX text or literal user-facing prop in
| resources/js/**\/*.tsx (site/, mail/ and print/ have been strict since S3.6),
| and lang/en and lang/ar carry the same keys.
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
 * Laravel key resolution without booting the app: "site.nav.logo_alt" reads
 * lang/{locale}/site.php and looks up nav.logo_alt.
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

/*
| S3.6: site/, mail/ and print/ are new code, so they are strict from the start. Every user-facing
| string there is a t() key (or comes in as a prop the server filled from lang/).
*/
test('site, mail and print have no hardcoded strings', function (): void {
    $root = reactOnlyDebtRoot();
    $hits = [];

    foreach (['site', 'mail', 'print'] as $area) {
        foreach (reactOnlyDebtFiles($root.'/resources/js/'.$area, '.tsx') as $file) {
            $source = (string) file_get_contents($file);

            foreach ([REACT_ONLY_JSX_TEXT_PATTERN, REACT_ONLY_LITERAL_PROP_PATTERN] as $pattern) {
                if (preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE) < 1) {
                    continue;
                }

                foreach ($matches[0] as [$match, $offset]) {
                    $line = substr_count(substr($source, 0, $offset), "\n") + 1;
                    $hits[] = substr($file, strlen($root) + 1).":{$line} ".trim($match);
                }
            }
        }
    }

    sort($hits);

    expect($hits)->toBe([]);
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
        type Props = React.ComponentProps<'button'> & VariantProps<typeof buttonVariants>;
        return ready ? <Chart /> : loading ? <Spinner /> : null;
        interface ChartProps<T>
          extends Omit<CanvasHTMLAttributes<HTMLCanvasElement>, 'children'> {}
        return <td data-label="Since">{since}</td>;
        TSX;

    expect(preg_match_all(REACT_ONLY_JSX_TEXT_PATTERN, $source))->toBe(1)
        ->and(preg_match_all(REACT_ONLY_LITERAL_PROP_PATTERN, $source))->toBe(3);
});

test('react hardcoded strings stay within the recorded ceiling', function (): void {
    expect(reactOnlyDebtCounts()['hardcoded_strings'])->toBeLessThanOrEqual(reactOnlyDebtCeilings()['hardcoded_strings']);
});

test('hardcoded copy props in the spa stay at or below their ceiling', function (): void {
    $count = reactOnlyDebtCounts()['hardcoded_props'];
    $ceiling = reactOnlyDebtCeilings()['hardcoded_props'];

    expect($count)->toBeLessThanOrEqual(
        $ceiling,
        "hardcoded_props went up to {$count} (ceiling {$ceiling}). Put new copy in lang/{en,ar} and read it with t().",
    );
});

test('the hardcoded props patterns catch copy, not keys or enum values', function (): void {
    $source = <<<'TSX'
        <PageHeader title={t('admin.x')} subtitle="Review enquiries received here." />
        <Button busy={saving} busyLabel="Saving…" variant="primary">{t('admin.save')}</Button>
        <Badge tone={row.active ? 'success' : 'neutral'} label={row.active ? 'Active' : 'Inactive'} />
        <Card title={tr('health_profile')} hint={t('admin.hint', { name })} />
        <ConfirmModal variant={confirm === 'delete' ? 'danger' : 'confirm'} />
        toast({ title: 'Contact submission deleted', status: 'success' });
        const columns = [{ key: 'name', header: 'Contact' }, { key: 'status', header: t('admin.status') }];
        clientToast('Export CSV queued', body, 'pending');
        <Field label={`Across ${count} accounts`} />
        TSX;

    expect(reactOnlyHardcodedPropsIn($source))->toBe(6);
});

/**
 * Dotted key paths of a lang file ("nav.logo_alt").
 *
 * @return list<string>
 */
function translationSourceLangKeys(string $file): array
{
    $lines = require $file;

    return is_array($lines) ? array_keys(Arr::dot($lines)) : [];
}

/*
| Z.2: Arabic mirrors English until it is translated, so both locales always carry the same
| files and the same keys. A key added to one locale only fails here.
*/
test('lang/en and lang/ar have the same files and keys', function (): void {
    $root = reactOnlyDebtRoot();
    $names = static fn (string $locale): array => array_map('basename', glob("{$root}/lang/{$locale}/*.php") ?: []);

    expect($names('ar'))->toEqualCanonicalizing($names('en'));

    $drift = [];
    foreach ($names('en') as $name) {
        $en = translationSourceLangKeys("{$root}/lang/en/{$name}");
        $ar = translationSourceLangKeys("{$root}/lang/ar/{$name}");

        foreach (array_diff($en, $ar) as $key) {
            $drift[] = "ar is missing {$name}: {$key}";
        }
        foreach (array_diff($ar, $en) as $key) {
            $drift[] = "en is missing {$name}: {$key}";
        }
    }

    expect($drift)->toBe([]);
});
