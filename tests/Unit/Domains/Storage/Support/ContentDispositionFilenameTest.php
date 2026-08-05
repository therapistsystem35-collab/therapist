<?php

declare(strict_types=1);

use App\Domains\Storage\Support\ContentDispositionFilename;

it('sanitizes quotes, newlines, and control characters from content disposition filenames', function (): void {
    $unsafe = "report\r\n\"evil\".pdf\x00\x1F";

    expect(ContentDispositionFilename::sanitize($unsafe))->toBe('reportevil.pdf')
        ->and(ContentDispositionFilename::attachment($unsafe))
        ->toBe('attachment; filename="reportevil.pdf"');
});
