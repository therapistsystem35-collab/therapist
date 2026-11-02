<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Storage\Support\DocumentUploadValidator;
use App\Domains\Users\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('rejects svg uploads at the document validator layer', function (): void {
    $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)">
  <script>alert('xss')</script>
</svg>
SVG;

    $file = UploadedFile::fake()->createWithContent('malicious.svg', $svg, 'image/svg+xml');

    expect(fn () => DocumentUploadValidator::validate($file))
        ->toThrow(InvalidArgumentException::class, 'File type not allowed');
});

