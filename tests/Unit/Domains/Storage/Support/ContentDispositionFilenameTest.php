<?php

declare(strict_types=1);

use App\Domains\Storage\Support\ContentDispositionFilename;

it('sanitizes quotes, newlines, and control characters from content disposition filenames', function (): void {
    $unsafe = "report\r\n\"evil\".pdf\x00\x1F";

    expect(ContentDispositionFilename::sanitize($unsafe))->toBe('reportevil.pdf')
        ->and(ContentDispositionFilename::attachment($unsafe))
        ->toBe('attachment; filename="reportevil.pdf"');
});

it('keeps a plain ASCII name in the simple quoted form, for downloads and inline views', function (): void {
    expect(ContentDispositionFilename::attachment('report.pdf'))->toBe('attachment; filename="report.pdf"')
        ->and(ContentDispositionFilename::inline('scan 2.png'))->toBe('inline; filename="scan 2.png"')
        ->and(ContentDispositionFilename::make('attachment', 'Berg scale.pdf', 'assessment-dictionary/2026/12/y.pdf'))->toBe('attachment; filename="Berg scale.pdf"');
});

it('sends any other name as RFC 6266 UTF-8 with a transliterated ASCII fallback', function (): void {
    expect(ContentDispositionFilename::make('attachment', 'مقياس "بيرغ".pdf', 'assessment-dictionary/2026/12/x.pdf'))
        ->toBe("attachment; filename=\"mkyas byrgh.pdf\"; filename*=utf-8''%D9%85%D9%82%D9%8A%D8%A7%D8%B3%20%D8%A8%D9%8A%D8%B1%D8%BA.pdf")
        ->and(ContentDispositionFilename::make('inline', 'Berg 50%/scale.pdf', 'assessment-dictionary/2026/12/y.pdf'))
        ->toBe("inline; filename=\"Berg 50--scale.pdf\"; filename*=utf-8''Berg%2050%25-scale.pdf")
        ->and(ContentDispositionFilename::attachment('تقرير.pdf'))
        ->toBe("attachment; filename=tkryr.pdf; filename*=utf-8''%D8%AA%D9%82%D8%B1%D9%8A%D8%B1.pdf");
});

it('falls back to "document" with the extension when no readable name is left', function (): void {
    expect(ContentDispositionFilename::make('attachment', "\"\x01\"", 'assessment-dictionary/2026/12/z.docx'))->toBe('attachment; filename="document.docx"')
        ->and(ContentDispositionFilename::make('attachment', '😀.pdf', ''))->toBe("attachment; filename=document.pdf; filename*=utf-8''%F0%9F%98%80.pdf");
});
