<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Exports\Enums\AdminExportType;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\AdminExportRequest;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Storage;

function makeAdminExportRequest(
    User $admin,
    string $status,
    ?string $r2Path = null,
    ?\Carbon\Carbon $expiresAt = null,
): AdminExportRequest {
    return AdminExportRequest::create([
        'admin_id' => $admin->id,
        'requested_by' => $admin->id,
        'export_type' => AdminExportType::PatientsXlsx,
        'payload' => [],
        'status' => $status,
        'requested_at' => now()->subHour(),
        'generated_at' => $status === TherapistExportStatus::Ready->value ? now()->subMinutes(10) : null,
        'expires_at' => $expiresAt,
        'r2_path' => $r2Path,
        'file_name' => 'theralink-patients.xlsx',
        'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ]);
}

it('redirects the admin to a signed url when ready and not expired', function (): void {
    Storage::fake('r2');

    $admin = User::factory()->admin()->create();

    Storage::disk('r2')->put('admin-exports/1/fixture.xlsx', 'xlsx-bytes');

    $request = makeAdminExportRequest(
        $admin,
        TherapistExportStatus::Ready->value,
        'admin-exports/1/fixture.xlsx',
        now()->addHours(48),
    );

    $response = $this->actingAs($admin)
        ->get(route('filament.admin.exports.download', $request));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('admin-exports/1/fixture.xlsx');
    expect(AuditLog::query()->where('action', 'admin.export_downloaded')->count())->toBe(1);
});

it('rejects downloads for non-ready or expired admin exports', function (string $status, bool $expired): void {
    Storage::fake('r2');

    $admin = User::factory()->admin()->create();

    $request = makeAdminExportRequest(
        $admin,
        $status,
        $status === TherapistExportStatus::Ready->value ? 'admin-exports/1/fixture.xlsx' : null,
        $expired ? now()->subHour() : ($status === TherapistExportStatus::Ready->value ? now()->addHours(48) : null),
    );

    $this->actingAs($admin)
        ->get(route('filament.admin.exports.download', $request))
        ->assertStatus(409);

    expect(AuditLog::query()->where('action', 'admin.export_downloaded')->exists())->toBeFalse();
})->with([
    'pending' => [TherapistExportStatus::Pending->value, false],
    'generating' => [TherapistExportStatus::Generating->value, false],
    'failed' => [TherapistExportStatus::Failed->value, false],
    'expired status row' => [TherapistExportStatus::Expired->value, false],
    'ready but past expires_at' => [TherapistExportStatus::Ready->value, true],
]);

it('forbids another admin from downloading an admin export', function (): void {
    Storage::fake('r2');

    $owner = User::factory()->admin()->create();
    $intruder = User::factory()->admin()->create();

    $request = makeAdminExportRequest(
        $owner,
        TherapistExportStatus::Ready->value,
        'admin-exports/1/fixture.xlsx',
        now()->addHours(48),
    );

    $this->actingAs($intruder)
        ->get(route('filament.admin.exports.download', $request))
        ->assertForbidden();
});
