<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Exercises\Jobs\BackfillExerciseLibraryImagesChunkJob;
use App\Domains\Exercises\Jobs\ImportExerciseLibraryChunkJob;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseXlsxReader;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SystemSettings;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

it('creates the singleton settings row on first mount with seeded defaults', function () {
    expect(AdminSetting::query()->count())->toBe(0);

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->assertSuccessful()
        ->assertSet('formGeneral.maintenance_mode', false)
        ->assertSet('formGeneral.plans_purchase_enabled', true)
        ->assertSet('formGeneral.whatsapp_reminders_enabled', true)
        ->assertSet('formNotifications.payment_reminder', true)
        ->assertSet('formNotifications.expiry_reminders', true)
        ->assertSet('formActivationLimits.activation_sends_per_therapist_per_hour', 30)
        ->assertSet('formActivationLimits.activation_sends_per_patient_per_15min', 3)
        ->assertSet('formProfile.email', $admin->email)
        ->assertSet('formProfile.phone', $admin->phone);

    expect(AdminSetting::query()->count())->toBe(1);
});

it('persists General Settings on saveGeneral and remains a singleton', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formGeneral.maintenance_mode', true)
        ->set('formGeneral.plans_purchase_enabled', false)
        ->set('formGeneral.whatsapp_reminders_enabled', false)
        ->call('saveGeneral')
        ->assertHasNoErrors();

    $row = AdminSetting::query()->find(1);

    expect($row)->not->toBeNull();
    expect($row->maintenance_mode)->toBeTrue();
    expect($row->plans_purchase_enabled)->toBeFalse();
    expect($row->whatsapp_reminders_enabled)->toBeFalse();
    expect(AdminSetting::query()->count())->toBe(1);

    Livewire::test(SystemSettings::class)
        ->assertSet('formGeneral.maintenance_mode', true)
        ->assertSet('formGeneral.plans_purchase_enabled', false)
        ->assertSet('formGeneral.whatsapp_reminders_enabled', false)
        ->set('formGeneral.plans_purchase_enabled', true)
        ->set('formGeneral.whatsapp_reminders_enabled', true)
        ->call('saveGeneral')
        ->assertHasNoErrors();

    $row->refresh();

    expect($row->plans_purchase_enabled)->toBeTrue();
    expect($row->whatsapp_reminders_enabled)->toBeTrue();
    expect(AdminSetting::query()->count())->toBe(1);
});

it('rejects non-boolean general settings values', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formGeneral.whatsapp_reminders_enabled', 'not-a-boolean')
        ->call('saveGeneral')
        ->assertHasErrors(['formGeneral.whatsapp_reminders_enabled']);
});

it('persists Notifications save', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formNotifications.payment_reminder', false)
        ->set('formNotifications.expiry_reminders', true)
        ->call('saveNotifications')
        ->assertHasNoErrors();

    $row = AdminSetting::query()->find(1);

    expect($row->payment_reminder)->toBeFalse();
    expect($row->expiry_reminders)->toBeTrue();
});

it('persists Activation limits save and remains a singleton', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formActivationLimits.activation_sends_per_therapist_per_hour', 12)
        ->set('formActivationLimits.activation_sends_per_patient_per_15min', 2)
        ->call('saveActivationLimits')
        ->assertHasNoErrors()
        ->assertNotified();

    $row = AdminSetting::query()->find(1);

    expect($row)->not->toBeNull()
        ->and($row->activation_sends_per_therapist_per_hour)->toBe(12)
        ->and($row->activation_sends_per_patient_per_15min)->toBe(2)
        ->and(AdminSetting::query()->count())->toBe(1);

    Livewire::test(SystemSettings::class)
        ->assertSet('formActivationLimits.activation_sends_per_therapist_per_hour', 12)
        ->assertSet('formActivationLimits.activation_sends_per_patient_per_15min', 2);
});

it('rejects invalid Activation limit values', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formActivationLimits.activation_sends_per_therapist_per_hour', 0)
        ->set('formActivationLimits.activation_sends_per_patient_per_15min', 'not-a-number')
        ->call('saveActivationLimits')
        ->assertHasErrors([
            'formActivationLimits.activation_sends_per_therapist_per_hour',
            'formActivationLimits.activation_sends_per_patient_per_15min',
        ]);
});

it('updates the logged-in admin profile and audits changed email and phone values', function () {
    $admin = User::factory()->admin()->create([
        'email' => 'old-admin@example.test',
        'phone' => '+96170000001',
    ]);
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formProfile.email', 'new-admin@example.test')
        ->set('formProfile.phone', '+96170000002')
        ->call('saveProfile')
        ->assertHasNoErrors()
        ->assertNotified();

    $admin->refresh();

    expect($admin->email)->toBe('new-admin@example.test')
        ->and($admin->phone)->toBe('+96170000002');

    $audit = AuditLog::query()->where('action', 'admin.profile_updated')->sole();

    expect($audit->user_id)->toBe($admin->id)
        ->and($audit->entity_id)->toBe($admin->id)
        ->and($audit->old_values)->toMatchArray([
            'email' => 'old-admin@example.test',
            'phone' => '+96170000001',
        ])
        ->and($audit->new_values)->toMatchArray([
            'email' => 'new-admin@example.test',
            'phone' => '+96170000002',
        ]);
});

it('rejects profile email and phone values used by another user', function () {
    $admin = User::factory()->admin()->create([
        'email' => 'admin@example.test',
        'phone' => '+96170000001',
    ]);
    $other = User::factory()->create([
        'email' => 'taken@example.test',
        'phone' => '+96170000002',
    ]);
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formProfile.email', $other->email)
        ->set('formProfile.phone', $other->phone)
        ->call('saveProfile')
        ->assertHasErrors(['formProfile.email', 'formProfile.phone']);

    $admin->refresh();

    expect($admin->email)->toBe('admin@example.test')
        ->and($admin->phone)->toBe('+96170000001')
        ->and(AuditLog::query()->where('action', 'admin.profile_updated')->exists())->toBeFalse();
});

it('forbids non-admin users from accessing the settings page', function () {
    $therapist = User::factory()->therapist()->create();
    $this->actingAs($therapist);

    Livewire::test(SystemSettings::class)
        ->assertForbidden();
});

it('resolves AdminSettingRepository and AdminSettingService from the container', function () {
    expect(app(\App\Domains\Settings\Repositories\AdminSettingRepository::class))
        ->toBeInstanceOf(\App\Domains\Settings\Repositories\AdminSettingRepository::class);

    expect(app(\App\Domains\Settings\Services\AdminSettingService::class))
        ->toBeInstanceOf(\App\Domains\Settings\Services\AdminSettingService::class);
});

it('rejects mismatched password confirmation on save', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formPassword.password', 'new-secure-password')
        ->set('formPassword.confirm_password', 'different-password')
        ->call('savePassword')
        ->assertHasErrors(['formPassword.confirm_password']);
});

it('changes the logged-in admin password and clears the form', function () {
    $admin = User::factory()->admin()->create([
        'password' => Hash::make('old-password'),
    ]);
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formPassword.password', 'new-secure-password')
        ->set('formPassword.confirm_password', 'new-secure-password')
        ->call('savePassword')
        ->assertHasNoErrors()
        ->assertSet('formPassword.password', '')
        ->assertSet('formPassword.confirm_password', '');

    $admin->refresh();

    expect(Hash::check('new-secure-password', $admin->password))->toBeTrue();
});

it('rate limits admin password change attempts to two per hour', function () {
    $admin = User::factory()->admin()->create([
        'password' => Hash::make('old-password'),
    ]);
    $this->actingAs($admin);

    $component = Livewire::test(SystemSettings::class);

    $component
        ->set('formPassword.password', 'first-new-password')
        ->set('formPassword.confirm_password', 'first-new-password')
        ->call('savePassword')
        ->assertHasNoErrors()
        ->assertNotified();

    $component
        ->set('formPassword.password', 'second-new-password')
        ->set('formPassword.confirm_password', 'second-new-password')
        ->call('savePassword')
        ->assertHasNoErrors()
        ->assertNotified();

    $component
        ->set('formPassword.password', 'third-new-password')
        ->set('formPassword.confirm_password', 'third-new-password')
        ->call('savePassword')
        ->assertNotified();

    $admin->refresh();

    expect(Hash::check('second-new-password', $admin->password))->toBeTrue();
    expect(Hash::check('third-new-password', $admin->password))->toBeFalse();
});

it('queues exercise library import all from settings', function (): void {
    Bus::fake();

    $path = sys_get_temp_dir().'/theralink-settings-import-'.uniqid('', true).'.xlsx';
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['exerciseId', 'name', 'bodyPart', 'equipment', 'target', 'secondaryMuscles', 'instructions'],
        [1, 'Sit-up', 'waist', 'body weight', 'abs', 'hip flexors', 'Lie down.'],
        [2, 'Push-up', 'chest', 'body weight', 'pectorals', null, 'Lower.'],
    ]);
    (new Xlsx($spreadsheet))->save($path);

    try {
        $this->app->instance(ExerciseXlsxReader::class, new ExerciseXlsxReader($path));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(SystemSettings::class)
            ->call('importExerciseLibrary')
            ->assertNotified()
            ->assertSet('exerciseLibraryQueueProgress.active', true)
            ->assertSet('exerciseLibraryQueueProgress.kind', 'import');

        Bus::assertBatched(function ($batch) {
            return $batch->jobs->count() === 1
                && $batch->jobs->first() instanceof ImportExerciseLibraryChunkJob;
        });
    } finally {
        @unlink($path);
    }
});

it('queues exercise library import for a validated range', function (): void {
    Bus::fake();

    $path = sys_get_temp_dir().'/theralink-settings-import-range-'.uniqid('', true).'.xlsx';
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['exerciseId', 'name', 'bodyPart', 'equipment', 'target', 'secondaryMuscles', 'instructions'],
        [1, 'Sit-up', 'waist', 'body weight', 'abs', null, 'Lie down.'],
        [5, 'Push-up', 'chest', 'body weight', 'pectorals', null, 'Lower.'],
        [10, 'Curl', 'upper arms', 'dumbbell', 'biceps', null, 'Curl.'],
    ]);
    (new Xlsx($spreadsheet))->save($path);

    try {
        $this->app->instance(ExerciseXlsxReader::class, new ExerciseXlsxReader($path));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(SystemSettings::class)
            ->set('formImportRange.from_source_id', '5')
            ->set('formImportRange.to_source_id', '10')
            ->call('importExerciseLibraryRange')
            ->assertHasNoErrors()
            ->assertNotified()
            ->assertSet('exerciseLibraryQueueProgress.active', true)
            ->assertSet('exerciseLibraryQueueProgress.kind', 'import');

        Bus::assertBatched(function ($batch) {
            $job = $batch->jobs->first();

            return $batch->jobs->count() === 1
                && $job instanceof ImportExerciseLibraryChunkJob
                && $job->sourceExerciseIds === [5, 10];
        });
    } finally {
        @unlink($path);
    }
});

it('queues missing cover backfill from settings', function (): void {
    Bus::fake();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Exercise::query()->create([
        'source_exercise_id' => 201,
        'name' => 'Needs cover from settings',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'abs',
        'body_area' => 'waist',
        'difficulety_klevel' => 'intermediate',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(SystemSettings::class)
        ->call('backfillExerciseLibraryImages')
        ->assertNotified()
        ->assertSet('exerciseLibraryQueueProgress.active', true)
        ->assertSet('exerciseLibraryQueueProgress.kind', 'backfill');

    Bus::assertBatched(function ($batch) {
        return $batch->jobs->count() === 1
            && $batch->jobs->first() instanceof BackfillExerciseLibraryImagesChunkJob;
    });
});

it('shows and clears exercise library queue progress from job_batches', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $batchId = (string) Str::uuid();

    DB::table('job_batches')->insert([
        'id' => $batchId,
        'name' => 'exercise-library-images-backfill-'.$admin->id,
        'total_jobs' => 10,
        'pending_jobs' => 4,
        'failed_jobs' => 0,
        'failed_job_ids' => '[]',
        'options' => serialize([]),
        'cancelled_at' => null,
        'created_at' => now()->getTimestamp(),
        'finished_at' => null,
    ]);

    $component = Livewire::test(SystemSettings::class)
        ->assertSet('exerciseLibraryQueueProgress.active', true)
        ->assertSet('exerciseLibraryQueueProgress.percent', 60)
        ->assertSet('exerciseLibraryQueueProgress.kind', 'backfill')
        ->assertSeeHtml('wire:poll.2s.keep-alive="refreshExerciseLibraryQueueProgress"')
        ->assertSee('Attaching missing covers');

    DB::table('job_batches')->where('id', $batchId)->update([
        'pending_jobs' => 0,
        'finished_at' => now()->getTimestamp(),
    ]);

    $component
        ->call('refreshExerciseLibraryQueueProgress')
        ->assertSet('exerciseLibraryQueueProgress.active', false)
        ->assertSet('exerciseLibraryBatchId', null);
});
