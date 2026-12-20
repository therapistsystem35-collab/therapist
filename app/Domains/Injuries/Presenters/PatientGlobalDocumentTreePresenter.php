<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Presenters;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Services\InjuryDocumentService;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Services\PatientDocumentService;

/**
 * Read model for the patient global-files modal.
 * General files stay patient documents. Case files stay on their case.
 */
final class PatientGlobalDocumentTreePresenter
{
    public function __construct(
        private readonly PatientDocumentService $patientDocumentService,
        private readonly InjuryService $injuryService,
        private readonly InjuryDocumentService $injuryDocumentService,
    ) {}

    /**
     * @return list<array{
     *     key: string,
     *     kind: string,
     *     case_id: int|null,
     *     title: string,
     *     open: bool,
     *     files: list<array{
     *         id: int,
     *         kind: string,
     *         name: string,
     *         category: string|null,
     *         size: string,
     *         date: string,
     *         can_delete: bool
     *     }>
     * }>
     */
    public function forPatient(int $patientUserId, int $therapistUserId): array
    {
        $generalFiles = $this->patientDocumentService
            ->listForPatientAndTherapist($patientUserId, $therapistUserId)
            ->map(fn (PatientDocument $document): array => $this->fileRow(
                id: (int) $document->id,
                kind: 'general',
                name: (string) $document->file_name,
                extension: (string) $document->file_type,
                category: $document->category,
                size: $document->displayFileSize(),
                createdAt: $document->created_at,
                canDelete: true,
            ))
            ->values()
            ->all();

        $cases = $this->injuryService->listCaseSummariesForPatient($patientUserId, $therapistUserId);
        $caseIds = $cases->map(fn (Injury $case): int => (int) $case->id)->all();
        $documentsByCase = $this->injuryDocumentService
            ->listForInjuryIds($caseIds)
            ->groupBy(fn (InjuryDocument $document): int => (int) $document->injury_id);

        $caseGroups = $cases->map(function (Injury $case) use ($documentsByCase): array {
            $open = ! CaseMutationGuard::isClosed($case);
            $files = ($documentsByCase->get((int) $case->id) ?? collect())
                ->map(fn (InjuryDocument $document): array => $this->fileRow(
                    id: (int) $document->id,
                    kind: 'case',
                    name: (string) $document->file_name,
                    extension: (string) $document->file_type,
                    category: $document->category,
                    size: $document->displayFileSize(),
                    createdAt: $document->created_at,
                    canDelete: $open,
                ))
                ->values()
                ->all();

            $title = trim((string) $case->title);

            return [
                'key' => 'case:'.$case->id,
                'kind' => 'case',
                'case_id' => (int) $case->id,
                'title' => $title !== '' ? $title : 'Untitled case',
                'open' => $open,
                'files' => $files,
            ];
        })->values()->all();

        return [
            [
                'key' => 'general',
                'kind' => 'general',
                'case_id' => null,
                'title' => 'General',
                'open' => true,
                'files' => $generalFiles,
            ],
            ...$caseGroups,
        ];
    }

    /**
     * @return array{
     *     id: int,
     *     kind: string,
     *     name: string,
     *     type: string,
     *     type_label: string,
     *     category: string|null,
     *     size: string,
     *     date: string,
     *     short_date: string,
     *     can_delete: bool
     * }
     */
    private function fileRow(
        int $id,
        string $kind,
        string $name,
        string $extension,
        mixed $category,
        string $size,
        mixed $createdAt,
        bool $canDelete,
    ): array {
        $categoryLabel = is_string($category) ? trim($category) : '';
        $type = $this->badgeType($extension);
        $at = $createdAt !== null ? $createdAt->timezone(config('app.timezone')) : null;

        return [
            'id' => $id,
            'kind' => $kind,
            'name' => $name !== '' ? $name : 'Untitled file',
            'type' => $type,
            'type_label' => match ($type) {
                'pdf' => 'PDF',
                'img' => 'IMG',
                'vid' => 'MP4',
                default => 'DOC',
            },
            'category' => $categoryLabel !== '' ? $categoryLabel : null,
            'size' => $size,
            'date' => $at?->format('M j, Y') ?? '',
            'short_date' => $at?->format('M j') ?? '',
            'can_delete' => $canDelete,
        ];
    }

    private function badgeType(string $extension): string
    {
        $ext = strtolower(ltrim($extension, '.'));

        if ($ext === 'pdf') {
            return 'pdf';
        }

        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic'], true)) {
            return 'img';
        }

        if (in_array($ext, ['mp4', 'mov', 'webm', 'avi'], true)) {
            return 'vid';
        }

        return 'doc';
    }
}
