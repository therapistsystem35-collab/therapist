<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Support;

/**
 * Stub folder catalog for the physio patient profile / folder UI until folders are persisted.
 */
final class PatientFolderStore
{
    /**
     * @return list<string>
     */
    public static function availableTypes(): array
    {
        return ['notes', 'files'];
    }

    public static function descriptionFor(string $folderType): string
    {
        return match ($folderType) {
            'files' => 'Scans, reports and uploaded documents.',
            default => 'Session notes and therapist remarks.',
        };
    }

    /**
     * Default folders shown on the patient profile. The patient id is accepted for future per‑patient persistence.
     *
     * @return list<array{id: int, name: string, type: string}>
     */
    public static function all(int $patientId): array
    {
        if ($patientId < 0) {
            return [];
        }

        return [
            ['id' => 1, 'name' => 'Clinical notes', 'type' => 'notes'],
            ['id' => 2, 'name' => 'Documents', 'type' => 'files'],
        ];
    }

    /**
     * @return array{id: int, name: string, type: string}|null
     */
    public static function find(int $patientId, int $folderId): ?array
    {
        foreach (self::all($patientId) as $folder) {
            if ($folder['id'] === $folderId) {
                return $folder;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, string>>
     */
    public static function sampleItemsFor(string $folderType): array
    {
        if ($folderType === 'files') {
            return [
                [
                    'name' => 'MRI Report.pdf',
                    'type' => 'PDF',
                    'date' => '2024-11-02',
                    'size' => '1.2 MB',
                ],
                [
                    'name' => 'Consent Form.pdf',
                    'type' => 'PDF',
                    'date' => '2024-10-18',
                    'size' => '320 KB',
                ],
            ];
        }

        return [
            [
                'date' => '2024-11-10',
                'title' => 'First assessment',
                'preview' => 'Patient baseline recorded.',
            ],
            [
                'date' => '2024-11-22',
                'title' => 'Progress check-in',
                'preview' => 'Improved ROM, continue home exercises.',
            ],
        ];
    }
}
