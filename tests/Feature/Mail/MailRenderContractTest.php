<?php

declare(strict_types=1);

use App\Core\Mail\ReactMailable;

/*
|--------------------------------------------------------------------------
| Mail render contract (R4, Track E)
|--------------------------------------------------------------------------
|
| Every Mailable and mail notification, sent through the array mailer with fixed
| props (Support/MailContractCases.php), keeps the facts recorded in
| tests/Fixtures/mail: subject, from, reply-to, to/cc/bcc, attachments, the text
| part, the visible HTML text and every link. Recipients are the ones the message
| itself sets; the caller's Mail::to() is the fixed test address.
|
| Strict since E.2: every mail is a React Email template. It renders through the
| FakeRenderer in Pest, so here it keeps its envelope facts and sends the props in
| tests/Fixtures/mail/props; its body (text, HTML text, links, inlined styles,
| dir) is checked against the real renderer in MailRendererContractTest.
|
*/

require_once __DIR__.'/Support/MailContractCases.php';

beforeEach(function (): void {
    mailContractSetUp();
});

dataset('mails', fn (): array => array_combine(
    array_keys(mailContractCases()),
    array_map(static fn (string $name): array => [$name], array_keys(mailContractCases())),
));

test('records the mail fixtures', function (string $name): void {
    mailContractSend($name);
    $call = mailContractRenderCall();

    // The body facts come from the real renderer (MailRendererContractTest).
    expect($call)->not->toBeNull("{$name} rendered no React mail");
    writeJsonFixture(mailContractPropsFixture($name), $call);
})->with('mails')->skip(fn (): bool => ! recordingFixtures(), 'Set RECORD_FIXTURES=1 to record.');

test('mail keeps the facts of its fixture', function (string $name): void {
    $fixture = readJsonFixture("tests/Fixtures/mail/{$name}.json");
    $facts = mailContractFacts(mailContractSend($name));
    $call = mailContractRenderCall();

    expect($fixture['subject'])->not->toBe('')
        ->and($fixture['text'] ?? $fixture['html_text'])->not->toBeEmpty();

    expect($call)->not->toBeNull("{$name} rendered no React mail")
        ->and(mailContractEnvelopeFacts($facts))->toBe(mailContractEnvelopeFacts($fixture))
        ->and($call)->toBe(readJsonFixture(mailContractPropsFixture($name)));
})->with('mails');

test('every mailable and mail notification has a fixture case', function (): void {
    $root = dirname(__DIR__, 3);
    $classes = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS)) as $file) {
        $source = (string) file_get_contents($file->getPathname());
        if (preg_match('/extends (?:React)?Mailable\b|extends BookingTherapistMail\b|new MailMessage\b/', $source) === 1
            && preg_match('/^(?:final )?class (\w+)/m', $source, $match) === 1) {
            $classes[] = $match[1];
        }
    }
    sort($classes);

    // The two auth notifications send AccountLockedMail and ResetPasswordCodeMail (their fixture cases
    // are account-locked-notification and reset-password-notification).
    expect($classes)->toBe([
        'AccountLockedMail',
        'BookingCancelledByPatientMail',
        'BookingChangedByPatientMail',
        'BookingConfirmedMail',
        'BookingProposalNotSentMail',
        'BookingRequestMail',
        'ContactFormReceived',
        'MonthlyNeglectedCasesReportMail',
        'PatientCaseReportMail',
        'ResetPasswordCodeMail',
        'SubscriptionReceiptMail',
    ]);
});

test('mail is rendered by a react email template', function (string $name): void {
    expect(mailContractIsReact($name))->toBeTrue("{$name} has no props fixture");

    mailContractSend($name);
    $call = mailContractRenderCall();
    $registry = (string) file_get_contents(resource_path('js/renderer/registry/mail.ts'));

    expect($call)->not->toBeNull()
        ->and($call['locale'])->toBe(str_ends_with($name, '.ar') ? 'ar' : 'en')
        ->and($registry)->toMatch('/[\'"]?'.preg_quote($call['template'], '/').'[\'"]?\s*:\s*defineEntry\(/')
        ->and(is_subclass_of(mailContractClass($name), ReactMailable::class))->toBeTrue();
})->with('mails');

test('no mail view, markdown mail or MailMessage is left', function (): void {
    $root = dirname(__DIR__, 3);
    $found = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS)) as $file) {
        $source = (string) file_get_contents($file->getPathname());
        if (preg_match('/\bMailMessage\b|->markdown\(|new Content\(/', $source) === 1) {
            $found[] = substr($file->getPathname(), strlen($root) + 1);
        }
    }

    expect($found)->toBe([])
        ->and(is_dir($root.'/resources/views/mail'))->toBeFalse()
        ->and(config('mail.markdown.paths'))->toBe([]);
});
