<?php

declare(strict_types=1);

namespace App\Domains\Backups\Services;

use App\Core\Logging\LogRedactor;
use App\Domains\Backups\Exceptions\BackupFailedException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/**
 * Shared shell-out only: pg_dump → gzip → gpg. Produces a local encrypted file.
 * Callers decide whether to upload (scheduled) or stream (manual).
 */
final class DatabaseDumpService implements DatabaseDumpServiceInterface
{
    public function createEncryptedDump(): string
    {
        $passphrase = config('backup.encryption_passphrase');

        if (! is_string($passphrase) || $passphrase === '') {
            throw new BackupFailedException('BACKUP_ENCRYPTION_PASSPHRASE is not configured.');
        }

        $connection = config('database.connections.'.config('database.default'));

        if (! is_array($connection) || ($connection['driver'] ?? null) !== 'pgsql') {
            throw new BackupFailedException('Database backup requires a pgsql connection.');
        }

        $tempDir = storage_path('app/tmp/backups');
        File::ensureDirectoryExists($tempDir, 0700);

        $localPath = $tempDir.'/'.Str::uuid()->toString().'.sql.gz.gpg';
        $gnupgHome = $tempDir.'/gnupg-'.Str::uuid()->toString();
        File::ensureDirectoryExists($gnupgHome, 0700);

        $host = (string) ($connection['host'] ?? '127.0.0.1');
        $port = (string) ($connection['port'] ?? '5432');
        $database = (string) ($connection['database'] ?? '');
        $username = (string) ($connection['username'] ?? '');
        $password = (string) ($connection['password'] ?? '');

        if ($database === '' || $username === '') {
            $this->removeDirectory($gnupgHome);
            throw new BackupFailedException('Database connection credentials are incomplete.');
        }

        // php-fpm runs as www-data with HOME=/var/www (not writable). Point GPG
        // at a private temp homedir so it never tries to create /var/www/.gnupg.
        $command = sprintf(
            'set -o pipefail; pg_dump -h %s -p %s -U %s -d %s --no-owner --no-acl -F p | gzip -c | gpg --homedir %s --symmetric --cipher-algo AES256 --batch --yes --pinentry-mode loopback --passphrase-fd 3 -o %s',
            escapeshellarg($host),
            escapeshellarg($port),
            escapeshellarg($username),
            escapeshellarg($database),
            escapeshellarg($gnupgHome),
            escapeshellarg($localPath),
        );

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
            3 => ['pipe', 'r'],
        ];

        $env = $this->processEnvironment([
            'PGPASSWORD' => $password,
            'GNUPGHOME' => $gnupgHome,
            'HOME' => $gnupgHome,
        ]);

        $process = proc_open(
            ['bash', '-c', $command],
            $descriptors,
            $pipes,
            null,
            $env,
        );

        if (! is_resource($process)) {
            $this->removeDirectory($gnupgHome);
            throw new BackupFailedException('Failed to start database dump process.');
        }

        $stdout = '';
        $stderr = '';
        $exitCode = -1;

        try {
            fwrite($pipes[3], $passphrase);
            fclose($pipes[3]);
            unset($pipes[3]);
            fclose($pipes[0]);
            unset($pipes[0]);

            $stdout = stream_get_contents($pipes[1]) ?: '';
            fclose($pipes[1]);
            unset($pipes[1]);

            $stderr = stream_get_contents($pipes[2]) ?: '';
            fclose($pipes[2]);
            unset($pipes[2]);

            $exitCode = proc_close($process);
            $process = null;
        } catch (Throwable $exception) {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }

            if (is_resource($process)) {
                proc_close($process);
            }

            @unlink($localPath);
            $this->removeDirectory($gnupgHome);

            throw new BackupFailedException(
                LogRedactor::maskSensitiveSubstrings($exception->getMessage()),
                0,
                $exception,
            );
        }

        $this->removeDirectory($gnupgHome);

        if ($exitCode !== 0 || ! is_file($localPath) || filesize($localPath) === 0) {
            @unlink($localPath);

            $detail = trim($stderr !== '' ? $stderr : $stdout);
            $safeDetail = LogRedactor::maskSensitiveSubstrings($detail);

            throw new BackupFailedException(
                $safeDetail !== ''
                    ? "Database dump failed (exit {$exitCode}): {$safeDetail}"
                    : "Database dump failed (exit {$exitCode}).",
            );
        }

        return $localPath;
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function processEnvironment(array $overrides): array
    {
        $env = [];

        foreach (array_merge($_SERVER, $_ENV) as $key => $value) {
            if (is_string($key) && is_string($value) && preg_match('/^[A-Z_][A-Z0-9_]*$/', $key) === 1) {
                $env[$key] = $value;
            }
        }

        return array_merge($env, $overrides);
    }

    private function removeDirectory(string $path): void
    {
        if ($path === '' || ! is_dir($path)) {
            return;
        }

        File::deleteDirectory($path);
    }
}
