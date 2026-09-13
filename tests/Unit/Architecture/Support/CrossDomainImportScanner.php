<?php

declare(strict_types=1);

namespace Tests\Unit\Architecture\Support;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Phase 0–9 cross-domain coupling scanner.
 *
 * Tracks category-E style imports (Services / Actions / Repositories / Gateways
 * of another domain). Hub infra and Eloquent Models are excluded — see plan §1 / §6.
 *
 * Phase 9: CrossDomainImportTest fails on any tracked import not on
 * Support/cross-domain-category-e-allowlist.php.
 */
final class CrossDomainImportScanner
{
    private const string USE_PATTERN = '/^use\s+App\\\\Domains\\\\([A-Za-z0-9_]+)\\\\([^;]+);/m';

    /**
     * @return list<array{owner: string, target: string, import: string, file: string}>
     */
    public function trackedCategoryEImports(string $domainsRoot): array
    {
        $domainsRoot = rtrim($domainsRoot, DIRECTORY_SEPARATOR);
        $tracked = [];

        /** @var SplFileInfo $file */
        foreach ($this->phpFiles($domainsRoot) as $file) {
            $absolute = $file->getPathname();
            $relative = substr($absolute, strlen($domainsRoot) + 1);
            $owner = explode(DIRECTORY_SEPARATOR, $relative)[0];
            $content = file_get_contents($absolute);

            if ($content === false) {
                continue;
            }

            if (! preg_match_all(self::USE_PATTERN, $content, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $match) {
                $target = $match[1];
                $rest = $match[2];

                if ($target === $owner) {
                    continue;
                }

                if ($this->isExcluded($target, $rest)) {
                    continue;
                }

                if (! $this->isCategoryE($rest)) {
                    continue;
                }

                $tracked[] = [
                    'owner' => $owner,
                    'target' => $target,
                    'import' => 'App\\Domains\\'.$target.'\\'.$rest,
                    'file' => $relative,
                ];
            }
        }

        usort(
            $tracked,
            static fn (array $a, array $b): int => [$a['owner'], $a['import'], $a['file']]
                <=> [$b['owner'], $b['import'], $b['file']],
        );

        return $tracked;
    }

    public function countTrackedCategoryEImports(string $domainsRoot): int
    {
        return count($this->trackedCategoryEImports($domainsRoot));
    }

    private function isExcluded(string $target, string $rest): bool
    {
        // A — identity kernel
        if ($target === 'Users') {
            return true;
        }

        // C — Eloquent relationship models
        if ($rest === 'Models' || str_starts_with($rest, 'Models\\')) {
            return true;
        }

        // B — Notifications hub (payload DTOs + delivery service)
        if ($target === 'Notifications') {
            if (str_starts_with($rest, 'Events\\')) {
                return true;
            }

            if ($rest === 'Services\\NotificationService'
                || $rest === 'Interface\\Services\\NotificationService') {
                return true;
            }
        }

        // B — audit infra (legacy domain name; audit now lives in App\Core\Audit)
        if ($target === 'SystemLoggings' && (
            $rest === 'Services\\AuditLogService'
            || $rest === 'Repositories\\AuditLogRepository'
            || $rest === 'Interface\\Services\\AuditLogService'
            || $rest === 'Interface\\Repositories\\AuditLogRepository'
        )) {
            return true;
        }

        // B — settings kill switches
        if ($target === 'Settings' && (
            $rest === 'Services\\AdminSettingService'
            || $rest === 'Interface\\Services\\AdminSettingService'
        )) {
            return true;
        }

        // A/B — activation kernel port (Phase 7 Option A; identity, not portal writes)
        if ($target === 'PatientPortal' && (
            $rest === 'Services\\AccountActivationService'
            || $rest === 'Interface\\Services\\AccountActivationService'
        )) {
            return true;
        }

        // B — Automation send adapter
        if ($target === 'Automation' && (
            $rest === 'Interface\\Channels\\IMessageChannel'
            || $rest === 'DTO\\MessageData'
        )) {
            return true;
        }

        // B — Storage infra (support, cleanup, quota service)
        if ($target === 'Storage') {
            if (str_starts_with($rest, 'Interface\\')
                || str_starts_with($rest, 'Support\\')
                || str_starts_with($rest, 'DTO\\')
                || str_starts_with($rest, 'Exceptions\\')
                || str_starts_with($rest, 'Enums\\')
                || $rest === 'Services\\StorageService'
                || $rest === 'Services\\R2ObjectCleanupService'
                || $rest === 'Actions\\FinalizeDocumentDeletionAction'
            ) {
                return true;
            }
        }

        return false;
    }

    private function isCategoryE(string $rest): bool
    {
        // Allow nested packages (Analytics/Physio, Therapists/Devices, Subscriptions/Whish, …)
        // before the layer folder: Physio\Services\X, Admin\Repositories\Y, etc.
        return (bool) preg_match(
            '/^(?:[A-Za-z0-9_]+\\\\)*(Services|Actions|Repositories|Interface\\\\Services|Interface\\\\Repositories|Interface\\\\Actions|Interface\\\\Gateways)\\\\/',
            $rest,
        );
    }

    /**
     * @return iterable<SplFileInfo>
     */
    private function phpFiles(string $domainsRoot): iterable
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($domainsRoot),
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                yield $file;
            }
        }
    }
}
