<?php

declare(strict_types=1);

use App\Filament\Support\DocumentTablePreview;
use Illuminate\Support\Str;

it('formats file names and categories with shared preview limits', function (): void {
    $longName = 'this-is-a-very-long-document-name.pdf';
    $longCategory = str_repeat('c', 20);

    expect(DocumentTablePreview::fileName(null))->toBe('Unknown')
        ->and(DocumentTablePreview::fileName(''))->toBe('Unknown')
        ->and(DocumentTablePreview::fileName('short.pdf'))->toBe('short.pdf')
        ->and(DocumentTablePreview::fileName($longName))
        ->toBe(Str::limit($longName, DocumentTablePreview::FILE_NAME_PREVIEW_LENGTH))
        ->and(DocumentTablePreview::category(null))->toBe('')
        ->and(DocumentTablePreview::category('X-ray'))->toBe('X-ray')
        ->and(DocumentTablePreview::category($longCategory))
        ->toBe(Str::limit($longCategory, DocumentTablePreview::CATEGORY_PREVIEW_LENGTH))
        ->and(DocumentTablePreview::isFileNameTruncated('short.pdf'))->toBeFalse()
        ->and(DocumentTablePreview::isFileNameTruncated($longName))->toBeTrue()
        ->and(DocumentTablePreview::isCategoryTruncated('X-ray'))->toBeFalse()
        ->and(DocumentTablePreview::isCategoryTruncated($longCategory))->toBeTrue();
});
