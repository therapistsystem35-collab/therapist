<?php

declare(strict_types=1);

namespace App\Core\Seeds\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Seeds\Enums\CatalogSeederKey;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Runs a whitelisted catalog seeder via Artisan (with --force for prod/staging).
 */
final class RunCatalogSeederAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(CatalogSeederKey $key, int $adminUserId): void
    {
        $exitCode = Artisan::call('db:seed', [
            '--class' => $key->seederClass(),
            '--force' => true,
        ]);

        if ($exitCode !== 0) {
            throw new RuntimeException(
                'Catalog seeder failed for '.$key->value.' (exit '.$exitCode.').'
            );
        }

        $this->auditLogService->log(
            AuditAction::SystemCatalogSeederRun,
            null,
            $adminUserId,
            [],
            [
                'key' => $key->value,
                'seeder' => $key->seederClass(),
                'label' => $key->label(),
            ],
            'catalog_seeder',
            null,
        );
    }
}
