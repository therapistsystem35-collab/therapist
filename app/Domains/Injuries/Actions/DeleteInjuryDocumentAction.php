<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\Interface\Services\IInjuryDocumentService;
use App\Domains\Injuries\Models\InjuryDocument;
use Illuminate\Support\Facades\Storage;

class DeleteInjuryDocumentAction
{
    public function __construct(
        private readonly IInjuryDocumentService $service,
    ) {}

    public function execute(InjuryDocument $document): void
    {
        $this->deleteStoredFile((string) $document->file_url);

        $this->service->delete($document);
    }

    /**
     * Remove the underlying file alongside the DB row.
     *
     * Three branches:
     *  1. R2-hosted URLs (start with AWS_URL) → delete from r2 disk.
     *  2. Local "public" disk URLs (contain /storage/) → delete from
     *     public disk.
     *  3. Anything else (legacy paths, test fixtures with synthetic
     *     URLs) → no-op. The DB row is still removed by the caller;
     *     a missing file is not a failure case here.
     */
    private function deleteStoredFile(string $fileUrl): void
    {
        if ($fileUrl === '') {
            return;
        }

        $baseUrl = rtrim((string) env('AWS_URL'), '/');

        if ($baseUrl !== '' && str_starts_with($fileUrl, $baseUrl)) {
            $path = ltrim(substr($fileUrl, strlen($baseUrl)), '/');
            Storage::disk('r2')->delete($path);

            return;
        }

        if (str_contains($fileUrl, '/storage/')) {
            $path = str_replace(
                '/storage/',
                '',
                parse_url($fileUrl, PHP_URL_PATH) ?? $fileUrl,
            );
            Storage::disk('public')->delete($path);
        }
    }
}
