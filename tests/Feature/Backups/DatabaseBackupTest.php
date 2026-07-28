<?php

declare(strict_types=1);

use App\Domains\Backups\Actions\CreateScheduledDatabaseBackupAction;
use App\Domains\Backups\Actions\GenerateManualDatabaseBackupAction;
use App\Domains\Backups\Exceptions\BackupFailedException;
use App\Domains\Backups\Repositories\BackupRepositoryInterface;
use App\Domains\Backups\Services\DatabaseDumpServiceInterface;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Storage\Support\R2PathBuilder;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SystemSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('r2');
    File::ensureDirectoryExists(storage_path('app/tmp/backups'), 0700);
});

afterEach(function (): void {
    $tmp = storage_path('app/tmp/backups');
    if (is_dir($tmp)) {
        foreach (File::files($tmp) as $file) {
            @unlink($file->getPathname());
        }
    }
});

function fakeEncryptedBackupFile(string $contents = 'encrypted-backup-bytes'): string
{
    $path = storage_path('app/tmp/backups/'.uniqid('test-backup-', true).'.sql.gz.gpg');
    file_put_contents($path, $contents);

    return $path;
}

it('uploads a scheduled backup to backup/scheduled/ with the correct filename and audits completion', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-07-28 01:00:00', 'Asia/Beirut'));

    $localPath = fakeEncryptedBackupFile('scheduled-payload');

    $this->mock(DatabaseDumpServiceInterface::class, function ($mock) use ($localPath): void {
        $mock->shouldReceive('createEncryptedDump')->once()->andReturn($localPath);
    });

    $this->artisan('theralink:backup-database')
        ->assertSuccessful();

    $expectedFilename = 'theralink-backup-2026-07-28.sql.gz.gpg';
    $expectedPath = R2PathBuilder::backupPath($expectedFilename);

    Storage::disk('r2')->assertExists($expectedPath);
    expect(Storage::disk('r2')->get($expectedPath))->toBe('scheduled-payload');
    expect(is_file($localPath))->toBeFalse();

    expect(AuditLog::query()->where('action', 'system.backup_completed')->exists())->toBeTrue();
    $audit = AuditLog::query()->where('action', 'system.backup_completed')->sole();
    expect($audit->new_values['filename'] ?? null)->toBe($expectedFilename);
    expect($audit->new_values['disk_path'] ?? null)->toBe($expectedPath);
    expect($audit->new_values['type'] ?? null)->toBe('scheduled');

    Carbon::setTestNow();
});

it('notifies the first admin and audits failure when the scheduled backup fails', function (): void {
    $admin = User::factory()->admin()->create();

    $this->mock(DatabaseDumpServiceInterface::class, function ($mock): void {
        $mock->shouldReceive('createEncryptedDump')
            ->once()
            ->andThrow(new BackupFailedException('Induced dump failure for test.'));
    });

    $this->artisan('theralink:backup-database')
        ->assertFailed();

    Storage::disk('r2')->assertMissing('backup/scheduled');
    expect(Storage::disk('r2')->allFiles())->toBe([]);

    expect(AuditLog::query()->where('action', 'system.backup_failed')->exists())->toBeTrue();
    $audit = AuditLog::query()->where('action', 'system.backup_failed')->sole();
    expect($audit->new_values['type'] ?? null)->toBe('scheduled');
    expect($audit->new_values['error'] ?? null)->toContain('Induced dump failure');

    $notification = Notification::query()
        ->where('to_user_id', $admin->id)
        ->where('type', 'backup_failed')
        ->sole();

    expect($notification->title)->toBe('Database Backup Failed');
    expect($notification->message)->toContain('Induced dump failure');
});

it('streams a manual backup download without calling the R2 repository or disk', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-07-28 15:30:45', 'Asia/Beirut'));

    $admin = User::factory()->admin()->create();
    $localPath = fakeEncryptedBackupFile('manual-payload');

    $this->mock(DatabaseDumpServiceInterface::class, function ($mock) use ($localPath): void {
        $mock->shouldReceive('createEncryptedDump')->once()->andReturn($localPath);
    });

    $repository = Mockery::mock(BackupRepositoryInterface::class);
    $repository->shouldNotReceive('putScheduledBackup');
    $this->app->instance(BackupRepositoryInterface::class, $repository);

    $response = app(GenerateManualDatabaseBackupAction::class)->execute((int) $admin->id);

    $expectedFilename = 'theralink-backup-manual-2026-07-28_153045.sql.gz.gpg';
    expect($response->headers->get('Content-Disposition'))->toContain($expectedFilename);

    ob_start();
    $response->sendContent();
    $body = ob_get_clean();

    expect($body)->toBe('manual-payload');
    expect(is_file($localPath))->toBeFalse();
    expect(Storage::disk('r2')->allFiles())->toBe([]);

    expect(AuditLog::query()->where('action', 'system.backup_manual_downloaded')->exists())->toBeTrue();
    $audit = AuditLog::query()->where('action', 'system.backup_manual_downloaded')->sole();
    expect($audit->user_id)->toBe($admin->id);
    expect($audit->new_values['filename'] ?? null)->toBe($expectedFilename);
    expect($audit->new_values['type'] ?? null)->toBe('manual');

    Carbon::setTestNow();
});

it('lets the admin settings page stream a manual backup and never puts to R2', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-07-28 11:22:33', 'Asia/Beirut'));

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $localPath = fakeEncryptedBackupFile('settings-manual-payload');

    $this->mock(DatabaseDumpServiceInterface::class, function ($mock) use ($localPath): void {
        $mock->shouldReceive('createEncryptedDump')->once()->andReturn($localPath);
    });

    $repository = Mockery::mock(BackupRepositoryInterface::class);
    $repository->shouldNotReceive('putScheduledBackup');
    $this->app->instance(BackupRepositoryInterface::class, $repository);

    Livewire::test(SystemSettings::class)
        ->call('downloadDatabaseBackup')
        ->assertFileDownloaded('theralink-backup-manual-2026-07-28_112233.sql.gz.gpg');

    expect(is_file($localPath))->toBeFalse();
    expect(Storage::disk('r2')->allFiles())->toBe([]);
    expect(AuditLog::query()->where('action', 'system.backup_manual_downloaded')->where('user_id', $admin->id)->exists())->toBeTrue();

    Carbon::setTestNow();
});

it('builds scheduled backup R2 paths under backup/scheduled only', function (): void {
    expect(R2PathBuilder::backupPath('theralink-backup-2026-07-28.sql.gz.gpg'))
        ->toBe('backup/scheduled/theralink-backup-2026-07-28.sql.gz.gpg');
});

it('deletes the local temp file after a successful scheduled upload', function (): void {
    $localPath = fakeEncryptedBackupFile('cleanup-check');

    $this->mock(DatabaseDumpServiceInterface::class, function ($mock) use ($localPath): void {
        $mock->shouldReceive('createEncryptedDump')->once()->andReturn($localPath);
    });

    app(CreateScheduledDatabaseBackupAction::class)->execute(Carbon::parse('2026-07-01'));

    expect(is_file($localPath))->toBeFalse();
    Storage::disk('r2')->assertExists('backup/scheduled/theralink-backup-2026-07-01.sql.gz.gpg');
});
