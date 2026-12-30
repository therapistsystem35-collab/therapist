<?php

declare(strict_types=1);

use App\Domains\AssessmentDictionary\Actions\DeleteAssessmentCategoryAction;
use App\Domains\AssessmentDictionary\Models\AssessmentFile;
use App\Domains\AssessmentDictionary\Support\AssessmentCategoryTree;
use App\Domains\AssessmentDictionary\Support\AssessmentDictionaryStorage;
use App\Domains\AssessmentDictionary\Support\AssessmentFileType;

/*
 * Neuro (1)
 * ├── Spine (2)
 * │   └── ASIA (3)
 * └── Stroke (4)
 * Ortho (5)
 */
function dictionaryTree(): AssessmentCategoryTree
{
    return new AssessmentCategoryTree(
        [1 => null, 2 => 1, 3 => 2, 4 => 1, 5 => null],
        [1 => 'Neuro', 2 => 'Spine', 3 => 'ASIA', 4 => 'Stroke', 5 => 'Ortho'],
    );
}

it('lists every category below one, at any depth', function (): void {
    $tree = dictionaryTree();

    expect($tree->descendantIds(1))->toBe([2, 4, 3])
        ->and($tree->descendantIds(2))->toBe([3])
        ->and($tree->descendantIds(3))->toBe([])
        ->and($tree->descendantIds(5))->toBe([]);
});

it('refuses a move under itself or its own descendants only', function (): void {
    $tree = dictionaryTree();

    expect($tree->wouldCycle(1, 1))->toBeTrue()
        ->and($tree->wouldCycle(1, 2))->toBeTrue()
        ->and($tree->wouldCycle(1, 3))->toBeTrue()
        ->and($tree->wouldCycle(2, 4))->toBeFalse()
        ->and($tree->wouldCycle(3, 5))->toBeFalse()
        ->and($tree->wouldCycle(1, null))->toBeFalse();
});

it('gives the path from the top level down and stops on a loop', function (): void {
    expect(dictionaryTree()->path(3))->toBe(['Neuro', 'Spine', 'ASIA'])
        ->and(dictionaryTree()->path(5))->toBe(['Ortho'])
        ->and(dictionaryTree()->path(99))->toBe([])
        ->and((new AssessmentCategoryTree([1 => 2, 2 => 1], [1 => 'A', 2 => 'B']))->path(1))->toBe(['B', 'A']);
});

it('says exactly why a category cannot be deleted', function (): void {
    expect(DeleteAssessmentCategoryAction::blockedMessage(0, 0))->toBeNull()
        ->and(DeleteAssessmentCategoryAction::blockedMessage(1, 0))->toBe('This category still holds 1 subcategory. Move or delete them first.')
        ->and(DeleteAssessmentCategoryAction::blockedMessage(0, 3))->toBe('This category still holds 3 files. Move or delete them first.')
        ->and(DeleteAssessmentCategoryAction::blockedMessage(2, 1))->toBe('This category still holds 2 subcategories and 1 file. Move or delete them first.');
});

it('previews only PDFs and images', function (): void {
    expect(AssessmentFileType::previewable('application/pdf'))->toBeTrue()
        ->and(AssessmentFileType::previewable('image/png'))->toBeTrue()
        ->and(AssessmentFileType::previewable('application/msword'))->toBeFalse()
        ->and(AssessmentFileType::extensions())->toBe(['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'webp']);
});

it('downloads under the original name with a transliterated ASCII fallback', function (): void {
    $file = new AssessmentFile(['file_name' => 'مقياس "بيرغ".pdf', 'file_path' => 'assessment-dictionary/2026/12/x.pdf']);
    $ascii = new AssessmentFile(['file_name' => 'Berg 50%/scale.pdf', 'file_path' => 'assessment-dictionary/2026/12/y.pdf']);

    expect(AssessmentDictionaryStorage::disposition('attachment', $file))
        ->toBe("attachment; filename=\"mkyas byrgh.pdf\"; filename*=utf-8''%D9%85%D9%82%D9%8A%D8%A7%D8%B3%20%D8%A8%D9%8A%D8%B1%D8%BA.pdf")
        ->and(AssessmentDictionaryStorage::disposition('inline', $ascii))
        ->toBe("inline; filename=\"Berg 50--scale.pdf\"; filename*=utf-8''Berg%2050%25-scale.pdf");
});
