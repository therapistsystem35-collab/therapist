<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\WipeExercisesAction;
use App\Domains\Exercises\DTO\WipeExercisesData;
use App\Domains\Exercises\Exceptions\ExerciseLibraryBatchAlreadyRunning;
use App\Domains\Exercises\Jobs\WipeExercisesChunkJob;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\ExerciseLibraryImport;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

it('queues a wipe-all batch for deletable exercises', function (): void {
    Bus::fake();

    $admin = User::factory()->admin()->create();

    Exercise::query()->create([
        'name' => 'Wipe Me A',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'abs',
        'body_area' => 'waist',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);
    Exercise::query()->create([
        'name' => 'Wipe Me B',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'abs',
        'body_area' => 'waist',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $result = app(WipeExercisesAction::class)->execute(new WipeExercisesData(
        adminUserId: (int) $admin->getKey(),
        wipeAll: true,
    ));

    expect($result['queued_exercise_ids'])->toBeGreaterThanOrEqual(2)
        ->and($result['queued_jobs'])->toBeGreaterThanOrEqual(1)
        ->and($result['batch_id'])->not->toBeNull();

    Bus::assertBatched(function ($batch) {
        return $batch->jobs->every(fn ($job) => $job instanceof WipeExercisesChunkJob);
    });
});

it('queues wipe matching body area filter from the library import page', function (): void {
    Bus::fake();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    ExerciseRateLimiter::clearLivewire((int) $admin->getKey(), ExerciseRateLimiter::LIBRARY_IMPORT_OPS_METHOD);

    Exercise::query()->create([
        'name' => 'Knee Drill',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'quads',
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(ExerciseLibraryImport::class)
        ->set('formWipeFilters.body_area', 'knee')
        ->call('wipeFilteredExercises')
        ->assertNotified()
        ->assertSet('exerciseLibraryQueueProgress.kind', 'wipe');

    Bus::assertBatched(function ($batch) {
        return $batch->jobs->count() >= 1
            && $batch->jobs->first() instanceof WipeExercisesChunkJob;
    });
});

it('rejects wipe while another library batch is unfinished', function (): void {
    Bus::fake();

    $admin = User::factory()->admin()->create();

    DB::table('job_batches')->insert([
        'id' => (string) Str::uuid(),
        'name' => 'exercise-library-import-'.$admin->id,
        'total_jobs' => 1,
        'pending_jobs' => 1,
        'failed_jobs' => 0,
        'failed_job_ids' => '[]',
        'options' => serialize([]),
        'cancelled_at' => null,
        'created_at' => now()->getTimestamp(),
        'finished_at' => null,
    ]);

    expect(fn () => app(WipeExercisesAction::class)->execute(new WipeExercisesData(
        adminUserId: (int) $admin->getKey(),
        wipeAll: true,
    )))->toThrow(ExerciseLibraryBatchAlreadyRunning::class);

    Bus::assertNothingBatched();
});
