<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Exports\Enums\GeneratedExportStatus;
use App\Domains\Exports\Jobs\CleanupExpiredExportsJob;
use App\Domains\Exports\Jobs\ProcessExportJob;
use App\Domains\Exports\Models\GeneratedExport;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Analytics;
use App\Filament\Admin\Pages\Patients as AdminPatients;
use App\Filament\Patient\Pages\CaseDetail;
use App\Filament\Physio\Pages\Analysis as PhysioAnalysis;
use App\Filament\Physio\Pages\Appointments;
use App\Filament\Physio\Pages\Finance\IncomeStatement;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('r2');
});

dataset('export triggers', [
    'admin analytics csv' => [
        ExportKind::AdminAnalyticsCsv,
        function (): User {
            $user = User::factory()->admin()->create();
            test()->actingAs($user);
            Livewire::test(Analytics::class)->call('exportCsv');

            return $user;
        },
    ],
    'admin patients xlsx' => [
        ExportKind::AdminPatientsXlsx,
        function (): User {
            $user = User::factory()->admin()->create();
            test()->actingAs($user);
            Livewire::test(AdminPatients::class)->call('exportExcel');

            return $user;
        },
    ],
    'physio analytics pdf' => [
        ExportKind::PhysioAnalyticsPdf,
        function (): User {
            $user = User::factory()->therapist()->create();
            TherapistProfile::factory()->physicalTherapist()->for($user)->create();
            test()->actingAs($user);
            Livewire::test(PhysioAnalysis::class)->call('exportPdf');

            return $user;
        },
    ],
    'physio analytics xlsx' => [
        ExportKind::PhysioAnalyticsXlsx,
        function (): User {
            $user = User::factory()->therapist()->create();
            TherapistProfile::factory()->physicalTherapist()->for($user)->create();
            test()->actingAs($user);
            Livewire::test(PhysioAnalysis::class)->call('exportExcel');

            return $user;
        },
    ],
    'physio inactive patients xlsx' => [
        ExportKind::PhysioInactivePatientsXlsx,
        function (): User {
            $user = User::factory()->therapist()->create();
            TherapistProfile::factory()->physicalTherapist()->for($user)->create();
            test()->actingAs($user);
            Livewire::test(PhysioAnalysis::class)->call('exportInactivePatients');

            return $user;
        },
    ],
    'physio appointments day pdf' => [
        ExportKind::PhysioAppointmentsDayPdf,
        function (): User {
            $user = User::factory()->therapist()->create();
            TherapistProfile::factory()->physicalTherapist()->for($user)->create();
            test()->actingAs($user);
            Livewire::test(Appointments::class)->call('exportDayPdf');

            return $user;
        },
    ],
    'physio appointments week pdf' => [
        ExportKind::PhysioAppointmentsWeekPdf,
        function (): User {
            $user = User::factory()->therapist()->create();
            TherapistProfile::factory()->physicalTherapist()->for($user)->create();
            test()->actingAs($user);
            Livewire::test(Appointments::class)->call('exportWeekSchedule');

            return $user;
        },
    ],
    'physio income statement pdf' => [
        ExportKind::PhysioIncomeStatementPdf,
        function (): User {
            $user = User::factory()->therapist()->create();
            TherapistProfile::factory()->physicalTherapist()->for($user)->create();
            test()->actingAs($user);
            Livewire::test(IncomeStatement::class)->call('exportPdf');

            return $user;
        },
    ],
    'physio patient record pdf' => [
        ExportKind::PhysioPatientRecordPdf,
        function (): User {
            $user = User::factory()->therapist()->create();
            TherapistProfile::factory()->physicalTherapist()->for($user)->create();
            $patient = makePatient((int) $user->id);
            test()->actingAs($user);
            Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
                ->test(PatientProfile::class)
                ->call('exportRecord');

            return $user;
        },
    ],
    'physio case report pdf' => [
        ExportKind::PhysioCaseReportPdf,
        function (): User {
            $user = User::factory()->therapist()->create();
            TherapistProfile::factory()->physicalTherapist()->for($user)->create();
            $patient = makePatient((int) $user->id);
            $case = Injury::factory()->forPatient($patient)->closed()->create();
            test()->actingAs($user);
            Livewire::withQueryParams([
                'patient_id' => EncryptedId::encode((int) $patient->id),
                'case_id' => EncryptedId::encode((int) $case->id),
            ])
                ->test(PatientCaseDetail::class)
                ->call('exportCase');

            return $user;
        },
    ],
    'patient case report pdf' => [
        ExportKind::PatientCaseReportPdf,
        function (): User {
            $therapistUser = User::factory()->therapist()->create();
            $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
            $patientUser = User::factory()->patient()->create(['is_active' => true]);
            $patient = Patient::factory()->create([
                'user_id' => $patientUser->id,
                'therapist_id' => $profile->user_id,
                'reports_access_status' => PatientReportsAccessStatus::Approved->value,
            ]);
            $case = Injury::factory()->forPatient($patient)->closed()->create([
                'report_generated_at' => now()->subDay(),
            ]);
            test()->actingAs($patientUser);
            Livewire::test(CaseDetail::class, ['injuryId' => $case->id])
                ->call('downloadCaseReport');

            return $patientUser;
        },
    ],
    'patient session report pdf' => [
        ExportKind::PatientSessionReportPdf,
        function (): User {
            $therapistUser = User::factory()->therapist()->create();
            $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
            $patientUser = User::factory()->patient()->create(['is_active' => true]);
            $patient = Patient::factory()->create([
                'user_id' => $patientUser->id,
                'therapist_id' => $profile->user_id,
                'reports_access_status' => PatientReportsAccessStatus::Approved->value,
            ]);
            $case = Injury::factory()->forPatient($patient)->create();
            $session = WorkoutSession::query()->create([
                'injury_id' => $case->id,
                'therapist_id' => $therapistUser->id,
                'session_date' => now()->toDateString(),
            ]);
            test()->actingAs($patientUser);
            Livewire::test(CaseDetail::class, ['injuryId' => $case->id])
                ->call('downloadSessionReport', (int) $session->id);

            return $patientUser;
        },
    ],
]);

it('dispatches ProcessExportJob for each export trigger', function (
    ExportKind $kind,
    callable $trigger,
): void {
    Queue::fake();

    $user = $trigger();

    Queue::assertPushed(ProcessExportJob::class, function (ProcessExportJob $job) use ($kind, $user): bool {
        $export = GeneratedExport::query()->find($job->exportId);

        return $export !== null
            && $export->kind === $kind->value
            && (int) $export->user_id === (int) $user->id
            && $export->status === GeneratedExportStatus::Pending->value;
    });
})->with('export triggers');

it('completes admin analytics export end-to-end with notification metadata', function (): void {
    $admin = User::factory()->admin()->create();

    $export = GeneratedExport::query()->create([
        'uuid' => (string) str()->uuid(),
        'user_id' => $admin->id,
        'kind' => ExportKind::AdminAnalyticsCsv->value,
        'status' => GeneratedExportStatus::Pending->value,
        'payload' => [
            'adminUserId' => $admin->id,
            'period' => 'monthly',
            'dateFrom' => '',
            'dateTo' => '',
        ],
    ]);

    (new ProcessExportJob($export->id))->handle(
        app(\App\Domains\Exports\Registry\ExportGeneratorRegistry::class),
        app(\App\Domains\Exports\Interface\Services\IExportStorageService::class),
        app(\App\Domains\Notifications\Interface\Services\INotificationService::class),
    );

    $export->refresh();

    expect($export->status)->toBe(GeneratedExportStatus::Ready->value)
        ->and($export->file_path)->not->toBeNull()
        ->and(Storage::disk('r2')->exists((string) $export->file_path))->toBeTrue();

    $notification = Notification::query()
        ->where('to_user_id', $admin->id)
        ->where('type', 'export_ready')
        ->latest('id')
        ->first();

    expect($notification)->not->toBeNull()
        ->and($notification->metadata['export_uuid'] ?? null)->toBe($export->uuid)
        ->and($notification->metadata['file_name'] ?? null)->not->toBeEmpty();
});

it('completes physio income statement export end-to-end with notification metadata', function (): void {
    (new \App\Domains\Finance\Database\Seeders\TransactionCategorySeeder())->run();

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    $from = now()->startOfMonth();
    $to = now()->endOfMonth();

    $export = GeneratedExport::query()->create([
        'uuid' => (string) str()->uuid(),
        'user_id' => $user->id,
        'kind' => ExportKind::PhysioIncomeStatementPdf->value,
        'status' => GeneratedExportStatus::Pending->value,
        'payload' => [
            'therapistId' => $user->id,
            'therapistName' => $user->fullName(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'currency' => 'USD',
            'lbpRate' => 90000.0,
            'bucket' => 'month',
        ],
    ]);

    (new ProcessExportJob($export->id))->handle(
        app(\App\Domains\Exports\Registry\ExportGeneratorRegistry::class),
        app(\App\Domains\Exports\Interface\Services\IExportStorageService::class),
        app(\App\Domains\Notifications\Interface\Services\INotificationService::class),
    );

    $export->refresh();

    expect($export->status)->toBe(GeneratedExportStatus::Ready->value)
        ->and(Storage::disk('r2')->exists((string) $export->file_path))->toBeTrue();

    $notification = Notification::query()
        ->where('to_user_id', $user->id)
        ->where('type', 'export_ready')
        ->latest('id')
        ->first();

    expect($notification)->not->toBeNull()
        ->and($notification->metadata['export_uuid'] ?? null)->toBe($export->uuid);
});

it('completes patient case report export end-to-end with notification metadata', function (): void {
    $therapistUser = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);
    $case = Injury::factory()->forPatient($patient)->closed()->create([
        'report_generated_at' => now()->subDay(),
    ]);

    $export = GeneratedExport::query()->create([
        'uuid' => (string) str()->uuid(),
        'user_id' => $patientUser->id,
        'kind' => ExportKind::PatientCaseReportPdf->value,
        'status' => GeneratedExportStatus::Pending->value,
        'payload' => ['injuryId' => $case->id],
    ]);

    (new ProcessExportJob($export->id))->handle(
        app(\App\Domains\Exports\Registry\ExportGeneratorRegistry::class),
        app(\App\Domains\Exports\Interface\Services\IExportStorageService::class),
        app(\App\Domains\Notifications\Interface\Services\INotificationService::class),
    );

    $export->refresh();

    expect($export->status)->toBe(GeneratedExportStatus::Ready->value)
        ->and(Storage::disk('r2')->exists((string) $export->file_path))->toBeTrue();

    $notification = Notification::query()
        ->where('to_user_id', $patientUser->id)
        ->where('type', 'export_ready')
        ->latest('id')
        ->first();

    expect($notification)->not->toBeNull()
        ->and($notification->metadata['export_uuid'] ?? null)->toBe($export->uuid);
});

it('marks export failed, notifies, and logs to LogBull when generator throws', function (): void {
    $logs = listenForLogBullEntries();

    $admin = User::factory()->admin()->create();

    $export = GeneratedExport::query()->create([
        'uuid' => (string) str()->uuid(),
        'user_id' => $admin->id,
        'kind' => ExportKind::AdminAnalyticsCsv->value,
        'status' => GeneratedExportStatus::Pending->value,
        'payload' => [
            'adminUserId' => $admin->id,
            'period' => 'monthly',
            'dateFrom' => '',
            'dateTo' => '',
        ],
    ]);

    $registry = Mockery::mock(\App\Domains\Exports\Registry\ExportGeneratorRegistry::class);
    $registry->shouldReceive('resolve')
        ->once()
        ->andThrow(new RuntimeException('Simulated export failure'));

    (new ProcessExportJob($export->id))->handle(
        $registry,
        app(\App\Domains\Exports\Interface\Services\IExportStorageService::class),
        app(\App\Domains\Notifications\Interface\Services\INotificationService::class),
    );

    $export->refresh();

    expect($export->status)->toBe(GeneratedExportStatus::Failed->value);

    $notification = Notification::query()
        ->where('to_user_id', $admin->id)
        ->where('type', 'export_failed')
        ->latest('id')
        ->first();

    expect($notification)->not->toBeNull()
        ->and($notification->metadata['failed'] ?? false)->toBeTrue();

    assertLogBullLogged($logs, 'Export generation failed', 'error', function (array $context) use ($export): bool {
        return ($context['export_uuid'] ?? null) === $export->uuid
            && ($context['kind'] ?? null) === ExportKind::AdminAnalyticsCsv->value;
    });
});

it('cleans up expired exports and leaves active ones', function (): void {
    $user = User::factory()->admin()->create();
    $path = 'exports/'.$user->id.'/old.csv';
    Storage::disk('r2')->put($path, 'old', 'private');

    $expired = GeneratedExport::query()->create([
        'uuid' => (string) str()->uuid(),
        'user_id' => $user->id,
        'kind' => ExportKind::AdminAnalyticsCsv->value,
        'status' => GeneratedExportStatus::Ready->value,
        'payload' => [],
        'file_path' => $path,
        'file_name' => 'old.csv',
        'mime_type' => 'text/csv',
        'expires_at' => now()->subHour(),
    ]);

    $activePath = 'exports/'.$user->id.'/active.csv';
    Storage::disk('r2')->put($activePath, 'active', 'private');

    $active = GeneratedExport::query()->create([
        'uuid' => (string) str()->uuid(),
        'user_id' => $user->id,
        'kind' => ExportKind::AdminAnalyticsCsv->value,
        'status' => GeneratedExportStatus::Ready->value,
        'payload' => [],
        'file_path' => $activePath,
        'file_name' => 'active.csv',
        'mime_type' => 'text/csv',
        'expires_at' => now()->addDay(),
    ]);

    (new CleanupExpiredExportsJob())->handle(app(\App\Domains\Exports\Interface\Services\IExportStorageService::class));

    expect(GeneratedExport::query()->whereKey($expired->id)->exists())->toBeFalse()
        ->and(Storage::disk('r2')->exists($path))->toBeFalse()
        ->and(GeneratedExport::query()->whereKey($active->id)->exists())->toBeTrue()
        ->and(Storage::disk('r2')->exists($activePath))->toBeTrue();
});

it('does not dispatch jobs for patient inline view routes', function (): void {
    Queue::fake();

    $patientUser = User::factory()->patient()->create();
    $this->actingAs($patientUser);

    $this->get('/patient-dashboard/view/case/1');
    $this->get('/patient-dashboard/view/session/1');

    Queue::assertNothingPushed();
});
