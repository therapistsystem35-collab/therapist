<?php

declare(strict_types=1);

use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Storage;

function makePhysioExportRequest(
    User $therapist,
    string $status,
    ?string $r2Path = null,
    ?\Carbon\Carbon $expiresAt = null,
): PhysioExportRequest {
    return PhysioExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $therapist->id,
        'export_type' => PhysioExportType::InactivePatientsXlsx,
        'payload' => [],
        'status' => $status,
        'requested_at' => now()->subHour(),
        'generated_at' => $status === TherapistExportStatus::Ready->value ? now()->subMinutes(10) : null,
        'expires_at' => $expiresAt,
        'r2_path' => $r2Path,
        'file_name' => 'inactive-patients.xlsx',
        'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ]);
}

it('redirects the therapist to a signed url when ready and not expired', function (): void {
    Storage::fake('r2');

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    Storage::disk('r2')->put('physio-exports/1/fixture.xlsx', 'xlsx-bytes');

    $request = makePhysioExportRequest(
        $therapist,
        TherapistExportStatus::Ready->value,
        'physio-exports/1/fixture.xlsx',
        now()->addHours(48),
    );

    $response = $this->actingAs($therapist)
        ->get(route('filament.physio.exports.download', $request));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('physio-exports/1/fixture.xlsx');
    expect(AuditLog::query()->where('action', 'physio.export_downloaded')->count())->toBe(1);
});

it('rejects downloads for non-ready or expired physio exports', function (string $status, bool $expired): void {
    Storage::fake('r2');

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $request = makePhysioExportRequest(
        $therapist,
        $status,
        $status === TherapistExportStatus::Ready->value ? 'physio-exports/1/fixture.xlsx' : null,
        $expired ? now()->subHour() : ($status === TherapistExportStatus::Ready->value ? now()->addHours(48) : null),
    );

    $this->actingAs($therapist)
        ->get(route('filament.physio.exports.download', $request))
        ->assertStatus(409);

    expect(AuditLog::query()->where('action', 'physio.export_downloaded')->exists())->toBeFalse();
})->with([
    'pending' => [TherapistExportStatus::Pending->value, false],
    'generating' => [TherapistExportStatus::Generating->value, false],
    'failed' => [TherapistExportStatus::Failed->value, false],
    'expired status row' => [TherapistExportStatus::Expired->value, false],
    'ready but past expires_at' => [TherapistExportStatus::Ready->value, true],
]);

it('forbids another therapist from downloading a physio export', function (): void {
    Storage::fake('r2');

    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($owner)->create();

    $intruder = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($intruder)->create();

    $request = makePhysioExportRequest(
        $owner,
        TherapistExportStatus::Ready->value,
        'physio-exports/1/fixture.xlsx',
        now()->addHours(48),
    );

    $this->actingAs($intruder)
        ->get(route('filament.physio.exports.download', $request))
        ->assertStatus(409);
});
