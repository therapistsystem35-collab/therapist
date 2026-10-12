<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Exports\Enums\AdminExportType;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Jobs\GenerateAdminExportJob;
use App\Domains\Exports\Models\AdminExportRequest;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;

it('queues an admin analytics csv export on POST', function (): void {
    Queue::fake();

    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->post('/admin-dashboard/exports/analytics', [
            'period' => '30_days',
        ]);

    $response->assertRedirect();

    Queue::assertPushed(GenerateAdminExportJob::class);

    expect(AdminExportRequest::query()->count())->toBe(1);
    expect(AuditLog::query()->where('action', 'admin.export_requested')->exists())->toBeTrue();
});

it('rejects a second concurrent admin export for the same admin', function (): void {
    Queue::fake();

    $admin = User::factory()->admin()->create();

    AdminExportRequest::create([
        'admin_id' => $admin->id,
        'requested_by' => $admin->id,
        'export_type' => AdminExportType::AnalyticsCsv,
        'payload' => ['period' => 'monthly'],
        'status' => TherapistExportStatus::Generating,
        'requested_at' => now(),
    ]);

    $this->actingAs($admin)
        ->post('/admin-dashboard/exports/patients')
        ->assertRedirect();

    Queue::assertPushed(GenerateAdminExportJob::class, 0);
});

it('rejects GET requests to admin export routes', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard/exports/analytics?period=monthly')
        ->assertMethodNotAllowed();
});
