<?php

declare(strict_types=1);

use App\Core\Export\ExportBinary;
use App\Core\Mail\ReactMailable;
use App\Core\Pdf\PdfRenderer;
use App\Core\Render\Exceptions\RendererUnavailableException;
use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Testing\FakeRenderer;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;

/*
| The Track E and F bases (8-react-only-frontend-plan.md S4.4): ReactMailable takes its parts from
| IRenderer::mail(), PdfRenderer its bytes from IRenderer::pdf().
*/

final class S4ReactMailableProbe extends ReactMailable
{
    public function __construct(
        private readonly string $name,
        private readonly ?string $subjectLine = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    protected function template(): string
    {
        return 'probe-mail';
    }

    protected function props(): array
    {
        return ['name' => $this->name];
    }
}

function reactMailRenderer(): FakeRenderer
{
    /** @var FakeRenderer */
    return app(IRenderer::class);
}

function reactMailSend(ReactMailable $mailable): Email
{
    config(['mail.default' => 'array']);
    $transport = app('mailer')->getSymfonyTransport();
    $transport->flush();

    Mail::to('recipient@theralink.test')->send($mailable);

    /** @var SentMessage $sent */
    $sent = $transport->messages()->sole();

    /** @var Email */
    return $sent->getOriginalMessage();
}

it('sends the html and text parts the renderer returns', function (): void {
    $email = reactMailSend(new S4ReactMailableProbe('Rana', 'Your report is ready'));
    $expected = FakeRenderer::payload('probe-mail', ['name' => 'Rana'], 'en');

    expect($email->getHtmlBody())->toBe($expected)
        ->and($email->getTextBody())->toBe($expected)
        ->and($email->getSubject())->toBe('Your report is ready');

    reactMailRenderer()->assertRendered('probe-mail', fn (array $props): bool => $props === ['name' => 'Rana'], 'mail');
    expect(reactMailRenderer()->rendered())->toHaveCount(1);
});

it('renders in the mailable locale and takes the renderer subject when the envelope has none', function (): void {
    $email = reactMailSend((new S4ReactMailableProbe('رنا'))->locale('ar'));

    expect($email->getSubject())->toBe('fake:probe-mail')
        ->and($email->getHtmlBody())->toContain('"dir":"rtl"')
        ->and(reactMailRenderer()->rendered()[0]['locale'])->toBe('ar')
        ->and(reactMailRenderer()->rendered())->toHaveCount(1);
});

it('renders the same parts through Mailable::render', function (): void {
    expect((new S4ReactMailableProbe('Rana'))->render())->toBe(FakeRenderer::payload('probe-mail', ['name' => 'Rana'], 'en'));
});

it('lets a renderer outage fail the send so the queue retries it', function (): void {
    reactMailRenderer()->down();

    expect(fn () => reactMailSend(new S4ReactMailableProbe('Rana', 'Subject')))->toThrow(RendererUnavailableException::class);
});

it('returns the pdf bytes and an export binary', function (): void {
    $pdfs = app(PdfRenderer::class);
    app()->setLocale('ar');

    $bytes = $pdfs->render('probe-print', ['title' => 'Case report']);
    $binary = $pdfs->binary('probe-print', ['title' => 'Case report'], 'case-report.pdf', 'en');

    expect($bytes)->toStartWith('%PDF-FAKE')
        ->and($bytes)->toContain('"locale":"ar"')
        ->and($binary)->toBeInstanceOf(ExportBinary::class)
        ->and($binary->fileName)->toBe('case-report.pdf')
        ->and($binary->mimeType)->toBe('application/pdf')
        ->and($binary->contents)->toContain('"locale":"en"');

    reactMailRenderer()->assertRendered('probe-print', kind: 'pdf');
});
