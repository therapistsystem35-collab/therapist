<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Actions;

use App\Domains\AssessmentDictionary\Models\AssessmentFile;
use App\Domains\AssessmentDictionary\Repositories\AssessmentDictionaryRepository;
use App\Domains\AssessmentDictionary\Support\AssessmentDictionaryStorage;
use App\Domains\AssessmentDictionary\Support\AssessmentFileType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Uploads a document, or edits one: details, category, order, and (with a new `file`) the document itself.
 *
 * A new document is stored first, then the record saved. If the save fails the new object is removed again; when a
 * document is replaced, the old object goes only after the new record has committed.
 */
final class SaveAssessmentFileAction
{
    public function __construct(private readonly AssessmentDictionaryRepository $repository) {}

    public function execute(
        ?AssessmentFile $file,
        int $categoryId,
        string $title,
        ?string $description,
        ?int $sortOrder,
        ?UploadedFile $upload,
    ): AssessmentFile {
        if ($file === null && $upload === null) {
            throw ValidationException::withMessages(['file' => 'Choose a document to upload.']);
        }

        $storedPath = $upload !== null ? AssessmentDictionaryStorage::store($upload) : null;

        try {
            return DB::transaction(function () use ($file, $categoryId, $title, $description, $sortOrder, $upload, $storedPath): AssessmentFile {
                if ($this->repository->lockCategory($categoryId) === null) {
                    throw ValidationException::withMessages(['category_id' => 'The category no longer exists.']);
                }

                $record = $file ?? new AssessmentFile(['sort_order' => 0]);
                $previousPath = $file?->file_path;

                $record->category_id = $categoryId;
                $record->title = trim($title);
                $description = $description === null ? null : trim($description);
                $record->description = $description === '' ? null : $description;
                if ($sortOrder !== null) {
                    $record->sort_order = $sortOrder;
                }

                if ($upload !== null) {
                    $record->file_path = $storedPath;
                    $record->file_name = self::originalName($upload);
                    $record->mime_type = AssessmentFileType::canonicalMime($upload);
                    $record->file_size = (int) $upload->getSize();
                }

                $record->save();

                if ($previousPath !== null && $storedPath !== null && $previousPath !== $storedPath) {
                    AssessmentDictionaryStorage::deleteAfterCommit($previousPath);
                }

                return $record;
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                AssessmentDictionaryStorage::delete($storedPath);
            }

            throw $exception;
        }
    }

    /** The name the download is saved as: the uploaded name, without any folder part, at most 255 characters. */
    private static function originalName(UploadedFile $upload): string
    {
        $name = trim(basename(str_replace('\\', '/', (string) $upload->getClientOriginalName())));
        if ($name === '') {
            $name = 'document.'.AssessmentFileType::extensionOf($upload);
        }

        return mb_strlen($name) > 255 ? mb_substr($name, -255) : $name;
    }
}
