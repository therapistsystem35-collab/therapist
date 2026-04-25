<?php

namespace App\Filament\Physio\Patients\Support;

final class PatientFolderStore
{
    public static function all(int $patientId): array
    {
        return array_values(array_map(
            fn (array $folder): array => self::normalizeFolder($folder),
            self::defaultFolders(),
        ));
    }

    public static function find(int $patientId, int $folderId): ?array
    {
        foreach (self::all($patientId) as $folder) {
            if ($folder['id'] === $folderId) {
                return $folder;
            }
        }

        return null;
    }

    public static function defaultFolders(): array
    {
        return [
            [
                'id' => 1,
                'name' => 'Cases',
                'type' => 'notes',
            ],
            [
                'id' => 2,
                'name' => 'Files',
                'type' => 'files',
            ],
        ];
    }

    public static function availableTypes(): array
    {
        return ['notes', 'files'];
    }

    public static function descriptionFor(string $type): string
    {
        return match ($type) {
            'files' => 'Scans, reports and uploaded documents.',
            default => 'Session notes and therapist remarks.',
        };
    }

    public static function countLabel(string $type): string
    {
        $count = count(self::sampleItemsFor($type));

        return match ($type) {
            'files' => $count . ' file' . ($count === 1 ? '' : 's'),
            default => $count . ' note' . ($count === 1 ? '' : 's'),
        };
    }

    public static function sampleItemsFor(string $type): array
    {
        return match ($type) {
            'files' => [
                [
                    'name' => 'MRI.pdf',
                    'type' => 'PDF',
                    'date' => 'Mar 10',
                    'size' => '2.4MB',
                ],
            ],
            'notes' => [
                [
                    'title' => 'Session Feedback',
                    'date' => 'Mar 10',
                    'preview' => 'Pain reduced...',
                ],
            ],
            default => [],
        };
    }

    private static function normalizeFolder(array $folder): array
    {
        $type = in_array($folder['type'] ?? null, self::availableTypes(), true)
            ? $folder['type']
            : 'notes';

        return [
            'id' => (int) ($folder['id'] ?? 0),
            'name' => (string) ($folder['name'] ?? 'Untitled Folder'),
            'type' => $type,
        ];
    }
}
