<?php

declare(strict_types=1);

namespace App\Core\Audit\Support;

use App\Core\Audit\Enums\AuditAction;
use Illuminate\Support\Str;

final class ActivityLabels
{
    /** @var array<string, string> */
    private const ENTITY_LABELS = [
        'admin_analytics' => 'Admin Analytics',
        'admin_broadcast' => 'Admin Broadcast',
        'database_backup' => 'Database Backup',
        'injury' => 'Case',
        'patient' => 'Patient',
        'therapist_profile' => 'Therapist Profile',
        'therapist_leads' => 'Lead',
        'users' => 'User',
    ];

    /** An unknown action (a row older than the enum) reads as the headline of its value. */
    public function actionLabel(string $action): string
    {
        return AuditAction::tryFrom($action)?->label() ?? Str::headline(str_replace('.', ' ', $action));
    }

    public function entityLabel(?string $entityType): string
    {
        if ($entityType === null || $entityType === '') {
            return 'Record';
        }

        if (isset(self::ENTITY_LABELS[$entityType])) {
            return self::ENTITY_LABELS[$entityType];
        }

        $base = class_basename($entityType);

        return Str::headline(Str::snake($base));
    }

    /**
     * @return array<string, string>
     */
    public function labelActionOptions(array $actions): array
    {
        return collect($actions)
            ->mapWithKeys(fn (string $action): array => [$action => $this->actionLabel($action)])
            ->sort()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function labelEntityOptions(array $entityTypes): array
    {
        return collect($entityTypes)
            ->mapWithKeys(fn (string $entityType): array => [$entityType => $this->entityLabel($entityType)])
            ->sort()
            ->all();
    }
}
