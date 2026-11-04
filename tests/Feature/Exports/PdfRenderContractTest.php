<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| PDF render contract (R5, Track F)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md (S0.2, F.1, F.3).
|
| Strict since F.3: every export, run through its action with one fixed seed
| (Support/PdfContractCases.php), prints a React print template through PdfRenderer
| in English. In Pest the renderer is the FakeRenderer, so here each export sends the
| props in tests/Fixtures/pdf/props; the real PDF (page count within ±1 of
| tests/Fixtures/pdf, key strings, Arabic strings) is checked against the renderer's
| Chromium in PdfRendererContractTest. The PHP PDF package is gone.
|
*/

require_once __DIR__.'/Support/PdfContractCases.php';
require_once dirname(__DIR__, 2).'/Support/ReactOnlyDebt.php';
require_once dirname(__DIR__, 2).'/Support/ReactOnlyDebt.php';

beforeEach(function (): void {
    pdfContractSetUp();
});

dataset('pdf exports', fn (): array => array_combine(
    array_keys(pdfContractExports()),
    array_map(static fn (string $name): array => [$name], array_keys(pdfContractExports())),
));

test('records the pdf props fixtures', function (string $name): void {
    [$render] = pdfContractExports()[$name];
    $render(pdfContractSeed());
    $call = pdfContractRenderCall();

    expect($call)->not->toBeNull("{$name} rendered no print template")
        ->and($call['template'])->toBe($name);

    writeJsonFixture(pdfContractPropsFixture($name), $call);
})->with('pdf exports')->skip(fn (): bool => ! recordingFixtures(), 'Set RECORD_FIXTURES=1 to record.');

test('export pdf sends the props of its fixture', function (string $name): void {
    $fixture = readJsonFixture("tests/Fixtures/pdf/{$name}.json");
    [$render] = pdfContractExports()[$name];
    $bytes = $render(pdfContractSeed());
    $call = pdfContractRenderCall();

    expect($fixture['strings'])->not->toBeEmpty()
        ->and(substr($bytes, 0, 5))->toBe('%PDF-')
        ->and($call)->not->toBeNull("{$name} rendered no print template")
        ->and($call['locale'])->toBe('en')
        ->and($call)->toBe(readJsonFixture(pdfContractPropsFixture($name)));
})->with('pdf exports');

test('every pdf export call site has a fixture case', function (): void {
    $root = dirname(__DIR__, 3);
    $templates = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS)) as $file) {
        $source = (string) file_get_contents($file->getPathname());
        preg_match_all("/(?:PdfRenderer::class\)|pdfRenderer|pdf)->(?:render|binary)\(\s*'([\w-]+)'/", $source, $renders);
        array_push($templates, ...$renders[1]);
    }
    sort($templates);

    $cases = array_keys(pdfContractExports());
    sort($cases);

    expect($templates)->toBe($cases);
});

test('export pdf is rendered by chromium from a react print template', function (string $name): void {
    [$render] = pdfContractExports()[$name];
    $render(pdfContractSeed());
    $call = pdfContractRenderCall();
    $registry = (string) file_get_contents(resource_path('js/renderer/registry/print.ts'));

    expect(pdfContractIsReact($name))->toBeTrue("{$name} has no props fixture")
        ->and($call)->not->toBeNull()
        ->and($call['template'])->toBe($name)
        ->and($call['locale'])->toBe('en')
        ->and($registry)->toMatch('/[\'"]?'.preg_quote($name, '/').'[\'"]?\s*:\s*defineEntry\(/');
})->with('pdf exports');

test('no PHP PDF package, export view or Arabic shaper is left', function (): void {
    $root = dirname(__DIR__, 3);
    $found = [];

    foreach (['app', 'config', 'routes'] as $folder) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match('/loadView\(|ArabicTextShaper|ArPHP/', (string) file_get_contents($file->getPathname())) === 1) {
                $found[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }
    }

    // The PHP PDF package itself (name, facade, config) is the debt counter's fourth count.
    expect(reactOnlyDebtCounts()[REACT_ONLY_DEBT_NAMES[3]])->toBe(0)
        ->and($found)->toBe([])
        ->and((string) file_get_contents($root.'/composer.json'))->not->toContain('khaled.alshamaa/ar-php')
        ->and(class_exists('ArPHP\\I18N\\Arabic'))->toBeFalse()
        ->and(is_dir($root.'/resources/views/exports'))->toBeFalse()
        ->and(is_dir($root.'/storage/fonts'))->toBeFalse();
});
