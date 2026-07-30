<?php

declare(strict_types=1);

use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Storage;

function makeExportRequest(User $therapist, User $admin, string $status, ?string $r2Path = null, ?\Carbon\Carbon $expiresAt = null): TherapistExportRequest
{
    return TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => $status,
        'requested_at' => now()->subHour(),
        'generated_at' => $status === TherapistExportStatus::Ready->value ? now()->subMinutes(10) : null,
        'expires_at' => $expiresAt,
        'r2_path' => $r2Path,
    ]);
}

it('redirects to a signed url when ready and not expired', function (): void {
    Storage::fake('r2');

    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    Storage::disk('r2')->put('therapist-exports/1/fixture.zip', 'zip-bytes');

    $request = makeExportRequest(
        $therapist,
        $admin,
        TherapistExportStatus::Ready->value,
        'therapist-exports/1/fixture.zip',
        now()->addHours(48),
    );

    $response = $this->actingAs($admin)
        ->get(route('filament.admin.therapist-exports.download', $request));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('therapist-exports/1/fixture.zip');

    expect(AuditLog::query()->where('action', 'therapist.export_downloaded')->count())->toBe(1);
});

it('records a separate audit log entry for each download', function (): void {
    Storage::fake('r2');

    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    Storage::disk('r2')->put('therapist-exports/1/fixture.zip', 'zip-bytes');

    $request = makeExportRequest(
        $therapist,
        $admin,
        TherapistExportStatus::Ready->value,
        'therapist-exports/1/fixture.zip',
        now()->addHours(48),
    );

    $this->actingAs($admin)->get(route('filament.admin.therapist-exports.download', $request))->assertRedirect();
    $this->actingAs($admin)->get(route('filament.admin.therapist-exports.download', $request))->assertRedirect();

    expect(AuditLog::query()->where('action', 'therapist.export_downloaded')->count())->toBe(2);
});

it('rejects downloads for non-ready or expired requests', function (string $status, bool $expired): void {
    Storage::fake('r2');

    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $request = makeExportRequest(
        $therapist,
        $admin,
        $status,
        $status === TherapistExportStatus::Ready->value ? 'therapist-exports/1/fixture.zip' : null,
        $expired ? now()->subHour() : ($status === TherapistExportStatus::Ready->value ? now()->addHours(48) : null),
    );

    $this->actingAs($admin)
        ->get(route('filament.admin.therapist-exports.download', $request))
        ->assertStatus(409);

    expect(AuditLog::query()->where('action', 'therapist.export_downloaded')->exists())->toBeFalse();
})->with([
    'pending' => [TherapistExportStatus::Pending->value, false],
    'generating' => [TherapistExportStatus::Generating->value, false],
    'failed' => [TherapistExportStatus::Failed->value, false],
    'expired status row' => [TherapistExportStatus::Expired->value, false],
    'ready but past expires_at' => [TherapistExportStatus::Ready->value, true],
]);

it('redirects non-admin users away from the download route', function (): void {
    Storage::fake('r2');

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $admin = User::factory()->admin()->create();

    $request = makeExportRequest(
        $therapist,
        $admin,
        TherapistExportStatus::Ready->value,
        'therapist-exports/1/fixture.zip',
        now()->addHours(48),
    );

    // Matches the existing convention for every other admin export route
    // (see tests/Feature/Exports/DirectExportTest.php): Filament's own
    // canAccessPanel() redirects a non-admin away from the admin panel
    // before this route's own admin check is ever reached.
    $this->actingAs($therapist)
        ->get(route('filament.admin.therapist-exports.download', $request))
        ->assertRedirect();
});
