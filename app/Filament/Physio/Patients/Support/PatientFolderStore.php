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
     * Sample/demo folder contents — empty until folders are persisted.
     *
     * @return list<array<string, string>>
     */
    public static function sampleItemsFor(string $folderType): array
    {
        return [];
    }
}
