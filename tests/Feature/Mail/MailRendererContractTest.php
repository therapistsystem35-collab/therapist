<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;

/*
|--------------------------------------------------------------------------
| Mail render contract against the real renderer (R4, Track E)
|--------------------------------------------------------------------------
|
| Excluded from the default run (phpunit.xml `renderer` group); CI's
| renderer-contract job runs it against the renderer image. Locally:
|   RENDERER_URL=http://renderer:3100 RENDERER_TOKEN=… php artisan test --group=renderer tests/Feature/Mail
|
| Every mail converted to React Email (it has tests/Fixtures/mail/props/{case}.json)
| keeps every fact of tests/Fixtures/mail/{case}.json with the real HTML and text,
| inlines its styles, and is right to left in Arabic.
|
| Re-recording (RECORD_FIXTURES=1) when a mail moves from Blade to React: the
| text part is now generated from the HTML, so `text` and `html_text` are written
| anew, but only when every other fact is unchanged and every line of the old
| text part still appears in the new one (mailContractMissingLines()); a mail
| that had no text part keeps every word of its old visible text, in order
| (mailContractMissingWords()).
|
*/

require_once __DIR__.'/Support/MailContractCases.php';

beforeEach(function (): void {
    if ((string) config('renderer.token') === '') {
        $this->markTestSkipped('RENDERER_TOKEN is not set: no renderer to test against.');
    }

    config(['renderer.fake' => false]);
    app()->forgetInstance(IRenderer::class);
    mailContractSetUp();
});

dataset('react mails', fn (): array => array_combine(
    array_keys(mailContractCases()),
    array_map(static fn (string $name): array => [$name], array_keys(mailContractCases())),
));

it('renders the mail with the facts of its fixture', function (string $name): void {
    if (! mailContractIsReact($name)) {
        $this->markTestSkipped("{$name} is still Blade.");
    }

    $email = mailContractSend($name);
    $facts = mailContractFacts($email);
    $fixture = readJsonFixture("tests/Fixtures/mail/{$name}.json");

    if (recordingFixtures() && ($facts['text'] !== $fixture['text'] || $facts['html_text'] !== $fixture['html_text'])) {
        expect(array_diff_key($facts, array_flip(['text', 'html_text'])))->toBe(array_diff_key($fixture, array_flip(['text', 'html_text'])))
            ->and($fixture['text'] === null
                ? mailContractMissingWords((string) $fixture['html_text'], (string) $facts['text'])
                : mailContractMissingLines((string) $fixture['text'], (string) $facts['text']))->toBe([]);

        writeJsonFixture("tests/Fixtures/mail/{$name}.json", $facts);
        $fixture = $facts;
    }

    expect($facts)->toBe($fixture);
})->with('react mails')->group('renderer');

it('inlines every style and sets the direction of the locale', function (string $name): void {
    if (! mailContractIsReact($name)) {
        $this->markTestSkipped("{$name} is still Blade.");
    }

    $html = (string) mailContractSend($name)->getHtmlBody();
    $dir = str_ends_with($name, '.ar') ? 'rtl' : 'ltr';

    expect($html)->toContain('style="')
        ->not->toMatch('/<style\b/i')
        ->not->toMatch('/<link\b[^>]*stylesheet/i')
        ->toContain('dir="'.$dir.'"');
})->with('react mails')->group('renderer');
