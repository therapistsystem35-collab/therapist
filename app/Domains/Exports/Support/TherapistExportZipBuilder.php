<?php

declare(strict_types=1);

namespace App\Domains\Exports\Support;

use App\Core\Export\SpreadsheetFormulaGuard;
use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Builds the therapist export ZIP on local (ephemeral) disk. The finished file
 * is uploaded to R2 by the caller and then deleted — this class never treats
 * local disk as durable storage.
 */
final class TherapistExportZipBuilder
{
    private readonly string $localPath;

    private readonly ZipArchive $zip;

    /** @var array<string, resource> */
    private array $csvHandles = [];

    /** @var array<string, string> */
    private array $csvTempPaths = [];

    /** @var array<string, int> */
    private array $usedEntryNames = [];

    public function __construct()
    {
        $this->localPath = tempnam(sys_get_temp_dir(), 'therapist_export_').'.zip';

        $this->zip = new ZipArchive;

        if ($this->zip->open($this->localPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create local export zip archive.');
        }
    }

    public static function patientFolderName(Patient $patient): string
    {
        $first = self::sanitizeSegment((string) ($patient->user?->first_name ?? ''));
        $last = self::sanitizeSegment((string) ($patient->user?->last_name ?? ''));
        $name = trim($first.'_'.$last, '_');

        return ($name !== '' ? $name : 'Patient').'_('.$patient->id.')';
    }

    public static function caseFileName(int $caseNumber, string $label): string
    {
        $safeLabel = self::sanitizeSegment($label);

        return sprintf('Case_%d%s.pdf', $caseNumber, $safeLabel !== '' ? '_'.$safeLabel : '');
    }

    /**
     * @param  array<int, string|int|null>  $row
     */
    public function addCsvRow(string $dataset, array $row): void
    {
        $handle = $this->csvHandleFor($dataset);
        fputcsv($handle, array_map(
            static fn ($value) => SpreadsheetFormulaGuard::sanitizeCell($value ?? ''),
            $row,
        ));
    }

    /**
     * @param  array<int, string>  $header
     */
    public function ensureCsvHeader(string $dataset, array $header): void
    {
        if (isset($this->csvHandles[$dataset])) {
            return;
        }

        $this->addCsvRow($dataset, $header);
    }

    public function addPatientFile(string $folderName, string $relativePath, string $contents): void
    {
        $entry = $this->uniqueEntryName($this->sanitizePath($folderName.'/'.$relativePath));
        $this->zip->addFromString($entry, $contents);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addPatientJson(string $folderName, string $relativePath, array $data): void
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($json === false) {
            throw new RuntimeException("Could not encode JSON for [{$folderName}/{$relativePath}].");
        }

        $this->addPatientFile($folderName, $relativePath, $json);
    }

    /**
     * @param  resource  $stream
     */
    public function addPatientDocumentStream(string $folderName, string $originalFileName, $stream): void
    {
        $safeFileName = self::sanitizeSegment($originalFileName) ?: 'document';
        $entry = $this->uniqueEntryName($this->sanitizePath($folderName.'/Documents/'.$safeFileName));

        $contents = stream_get_contents($stream);
        fclose($stream);

        if ($contents === false) {
            return;
        }

        $this->zip->addFromString($entry, $contents);
    }

    /**
     * Guards against two documents sharing the same original file_name inside
     * the same patient folder — a raw addFromString() would silently collide.
     */
    private function uniqueEntryName(string $entry): string
    {
        if (! isset($this->usedEntryNames[$entry])) {
            $this->usedEntryNames[$entry] = 1;

            return $entry;
        }

        $count = ++$this->usedEntryNames[$entry];
        $extension = pathinfo($entry, PATHINFO_EXTENSION);
        $withoutExtension = $extension !== '' ? substr($entry, 0, -(strlen($extension) + 1)) : $entry;

        return $withoutExtension.'_'.$count.($extension !== '' ? '.'.$extension : '');
    }

    public function finish(): string
    {
        foreach ($this->csvHandles as $dataset => $handle) {
            fclose($handle);
            $this->zip->addFile($this->csvTempPaths[$dataset], '_data/'.$dataset.'.csv');
        }

        $this->zip->close();

        // The CSV temp files are embedded via addFile(); ZipArchive keeps its own
        // handle open until close(), so it is safe to clean them up only now.
        foreach ($this->csvTempPaths as $path) {
            @unlink($path);
        }

        return $this->localPath;
    }

    /**
     * @return resource
     */
    private function csvHandleFor(string $dataset)
    {
        if (isset($this->csvHandles[$dataset])) {
            return $this->csvHandles[$dataset];
        }

        $path = tempnam(sys_get_temp_dir(), 'therapist_export_csv_');
        $handle = fopen($path, 'w');

        if ($handle === false) {
            throw new RuntimeException("Could not open temp CSV file for dataset [{$dataset}].");
        }

        // UTF-8 BOM so Excel (esp. on Windows) detects the encoding correctly
        // instead of misreading Arabic/other multi-byte text as ANSI.
        fwrite($handle, "\xEF\xBB\xBF");

        $this->csvTempPaths[$dataset] = $path;
        $this->csvHandles[$dataset] = $handle;

        return $handle;
    }

    private static function sanitizeSegment(string $value): string
    {
        $value = str_replace(["\0", '/', '\\'], '_', $value);
        $value = preg_replace('/[^\pL\pN _\-\.\(\)]/u', '', $value) ?? '';
        $value = trim($value);

        return Str::limit($value, 120, '');
    }

    /**
     * Sanitize every path segment individually so a hostile file_name (e.g.
     * containing "../") cannot escape the patient's folder inside the zip.
     */
    private function sanitizePath(string $path): string
    {
        $segments = array_map(
            static fn (string $segment): string => self::sanitizeSegment($segment),
            explode('/', $path),
        );

        return implode('/', array_filter($segments, static fn (string $segment): bool => $segment !== ''));
    }
}
