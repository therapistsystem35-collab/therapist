<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Support;

use App\Domains\AssessmentDictionary\Models\AssessmentFile;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Where the dictionary's documents live: the private documents bucket (`r2`, never public), under their own
 * `assessment-dictionary/` prefix, each at a fresh UUID key so two files with the same name never overwrite each
 * other. Nobody reaches an object directly: the API checks access first, then hands out a link that expires in
 * five minutes.
 */
final class AssessmentDictionaryStorage
{
    public const string DISK = 'r2';

    public const string PREFIX = 'assessment-dictionary';

    private const int LINK_MINUTES = 5;

    public static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    /** Stores the upload privately and returns its key. */
    public static function store(UploadedFile $file): string
    {
        $extension = AssessmentFileType::extensionOf($file);
        $path = sprintf('%s/%s/%s.%s', self::PREFIX, now()->format('Y/m'), (string) Str::uuid(), $extension);

        $stream = fopen($file->getRealPath(), 'rb');
        if ($stream === false) {
            throw new RuntimeException('The uploaded file could not be read.');
        }

        try {
            $written = self::disk()->put($path, $stream, ['visibility' => 'private', 'ContentType' => AssessmentFileType::canonicalMime($file)]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($written === false) {
            throw new RuntimeException('The file could not be stored.');
        }

        return $path;
    }

    /** Removes an object now; a failure is reported, never thrown (the record is already gone or was never saved). */
    public static function delete(string $path): void
    {
        if ($path === '') {
            return;
        }

        try {
            self::disk()->delete($path);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** Removes an object once the surrounding transaction commits (at once outside one); a rollback keeps it. */
    public static function deleteAfterCommit(string $path): void
    {
        DB::afterCommit(static fn () => self::delete($path));
    }

    /**
     * A five-minute link to the document. A download is saved under its original name; `$inline` opens a PDF or an
     * image in the browser tab instead. 404 when the object is missing.
     */
    public static function temporaryUrl(AssessmentFile $file, bool $inline = false): string
    {
        if ($file->file_path === '' || ! self::disk()->exists($file->file_path)) {
            throw new NotFoundHttpException('The document file is missing.');
        }

        $show = $inline && AssessmentFileType::previewable($file->mime_type);

        return self::disk()->temporaryUrl($file->file_path, now()->addMinutes(self::LINK_MINUTES), [
            'ResponseContentDisposition' => self::disposition($show ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT, $file),
            'ResponseContentType' => $file->mime_type,
        ]);
    }

    /** RFC 6266: the original (UTF-8, Arabic included) name plus a plain ASCII fallback for old clients. */
    public static function disposition(string $type, AssessmentFile $file): string
    {
        $name = self::cleanName($file->file_name);
        $extension = strtolower(pathinfo($file->file_path, PATHINFO_EXTENSION));
        if ($name === '') {
            $name = 'document'.($extension !== '' ? '.'.$extension : '');
        }

        $fallback = self::cleanName(str_replace(['%', '/', '\\'], '-', Str::ascii($name)));
        if ($fallback === '' || trim(pathinfo($fallback, PATHINFO_FILENAME), ' -_.') === '') {
            $fallback = 'document'.($extension !== '' ? '.'.$extension : '');
        }

        return HeaderUtils::makeDisposition($type, str_replace(['/', '\\'], '-', $name), $fallback);
    }

    private static function cleanName(string $name): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F"]/u', '', $name));
    }
}
