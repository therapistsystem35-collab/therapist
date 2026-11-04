<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| PDF render contract (R5, Track F)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md (S0.2, F.1, F.3).
|
| Each export, run through its action with one fixed seed (Support/PdfContractCases.php),
| keeps the facts of tests/Fixtures/pdf: page count (pdfinfo) and key strings (pdftotext).
| Needs poppler-utils (in the app image and the CI feature job).
|
| An export still on a Blade view is checked here, page count exact; its Arabic strings are recorded but
| not checked (ArabicTextShaper writes them in visual order). An export on a React print
| template renders through the FakeRenderer in Pest, so here it prints in English and sends
| the props in tests/Fixtures/pdf/props; the real PDF (page count within ±1, key strings,
| Arabic strings) is checked against the renderer's Chromium in PdfRendererContractTest.
|
| PDF_TEXT_DUMP=1 also writes each Blade export's text to storage/app/pdf-text/.
|
*/

use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/Support/PdfContractCases.php';

beforeEach(function (): void {
    pdfContractSetUp();
});

dataset('pdf exports', fn (): array => array_combine(
    array_keys(pdfContractExports()),
    array_map(static fn (string $name): array => [$name], array_keys(pdfContractExports())),
));

test('records the pdf fixtures', function (string $name): void {
    [$render, $candidates, $arabic] = pdfContractExports()[$name];
    $bytes = $render(pdfContractSeed());
    $call = pdfContractRenderCall();

    // A React export's page count and strings stay S0's; its PDF is checked by PdfRendererContractTest.
    if ($call !== null) {
        expect($call['template'])->toBe($name);
        writeJsonFixture(pdfContractPropsFixture($name), $call);

        return;
    }

    $read = pdfContractRead($bytes);

    if (getenv('PDF_TEXT_DUMP') === '1') {
        Storage::build(['driver' => 'local', 'root' => storage_path('app/pdf-text')])->put("{$name}.txt", $read['text']);
    }

    $strings = array_values(array_filter($candidates, static fn (string $s): bool => str_contains($read['text'], $s)));
    expect(count($strings))->toBeGreaterThanOrEqual(3, "{$name}: fewer than 3 key strings found in pdftotext output");

    writeJsonFixture("tests/Fixtures/pdf/{$name}.json", [
        'export' => $name,
        'pages' => $read['pages'],
        'strings' => $strings,
        'arabic' => $arabic,
    ]);
})->with('pdf exports')->skip(fn (): bool => ! recordingFixtures(), 'Set RECORD_FIXTURES=1 to record.');

test('export pdf keeps the page count and key strings of its fixture', function (string $name): void {
    $fixture = readJsonFixture("tests/Fixtures/pdf/{$name}.json");
    [$render] = pdfContractExports()[$name];
    $bytes = $render(pdfContractSeed());
    $call = pdfContractRenderCall();

    expect(substr($bytes, 0, 5))->toBe('%PDF-');

    if ($call === null) {
        expect(pdfContractIsReact($name))->toBeFalse("{$name} has a props fixture but rendered no React print template");

        $read = pdfContractRead($bytes);
        expect($read['pages'])->toBe($fixture['pages']);

        foreach ($fixture['strings'] as $string) {
            expect($read['text'])->toContain($string);
        }

        return;
    }

    expect($call['locale'])->toBe('en')
        ->and($call)->toBe(readJsonFixture(pdfContractPropsFixture($name)));
})->with('pdf exports');

test('every pdf export call site has a fixture case', function (): void {
    $root = dirname(__DIR__, 3);
    $templates = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS)) as $file) {
        $source = (string) file_get_contents($file->getPathname());
        preg_match_all("/loadView\(\s*'exports\.([\w-]+)'/", $source, $views);
        preg_match_all("/(?:PdfRenderer::class\)|pdfRenderer|pdf)->(?:render|binary)\(\s*'([\w-]+)'/", $source, $renders);
        array_push($templates, ...$views[1], ...$renders[1]);
    }
    sort($templates);

    $cases = array_keys(pdfContractExports());
    sort($cases);

    expect($templates)->toBe($cases);
});

test('export pdf is rendered by chromium from a react print template', function (string $name): void {
    if (! pdfContractIsReact($name)) {
        $this->markTestSkipped("{$name} is still on a Blade view (Track F of 8-react-only-frontend-plan.md).");
    }

    [$render] = pdfContractExports()[$name];
    $render(pdfContractSeed());
    $call = pdfContractRenderCall();
    $registry = (string) file_get_contents(resource_path('js/renderer/registry/print.ts'));

    expect($call)->not->toBeNull()
        ->and($call['template'])->toBe($name)
        ->and($call['locale'])->toBe('en')
        ->and($registry)->toMatch('/[\'"]?'.preg_quote($name, '/').'[\'"]?\s*:\s*defineEntry\(/');
})->with('pdf exports');
