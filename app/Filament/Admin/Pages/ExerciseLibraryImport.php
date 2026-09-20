<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Exercises\Actions\BackfillExerciseLibraryImagesAction;
use App\Domains\Exercises\Actions\ImportExerciseLibraryAction;
use App\Domains\Exercises\DTO\BackfillExerciseLibraryImagesData;
use App\Domains\Exercises\DTO\ImportExerciseLibraryData;
use App\Domains\Exercises\Exceptions\ExerciseLibraryBatchAlreadyRunning;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Domains\Users\Models\User;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;
use UnitEnum;

class ExerciseLibraryImport extends Page
{
    protected static ?string $slug = 'exercise-library-import';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-down-tray';

    protected static string|UnitEnum|null $navigationGroup = 'Library';

    protected string $view = 'filament.admin.pages.exercise-library-import';

    protected static ?string $navigationLabel = 'Library import';

    protected static ?string $title = 'Exercise library import';

    protected static ?int $navigationSort = 14;

    /** @var array{from_source_id: string, to_source_id: string} */
    public array $formImportRange = [
        'from_source_id' => '',
        'to_source_id' => '',
    ];

    public ?string $exerciseLibraryBatchId = null;

    /**
     * @var array{
     *     active: bool,
     *     percent: int,
     *     processed: int,
     *     total: int,
     *     label: string,
     *     kind: string
     * }
     */
    public array $exerciseLibraryQueueProgress = [
        'active' => false,
        'percent' => 0,
        'processed' => 0,
        'total' => 0,
        'label' => '',
        'kind' => '',
    ];

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->authorize('create', Exercise::class);
        $this->refreshExerciseLibraryQueueProgress();
    }

    public function importExerciseLibrary(ImportExerciseLibraryAction $action): void
    {
        $this->authorize('create', Exercise::class);

        if (! $this->assertLibraryImportOpsAllowed()) {
            return;
        }

        /** @var User $user */
        $user = Auth::user();

        try {
            $result = $action->execute(new ImportExerciseLibraryData(
                adminUserId: (int) $user->getKey(),
            ));
            $this->trackExerciseLibraryBatch(
                batchId: $result['batch_id'] ?? null,
                kind: 'import',
                totalJobs: (int) $result['queued_jobs'],
            );
            $this->notifyImportQueued($result['queued_source_ids'], $result['queued_jobs']);
        } catch (ExerciseLibraryBatchAlreadyRunning $e) {
            $this->notifyLibraryBatchAlreadyRunning($e);
        } catch (Throwable $e) {
            $this->notifyImportFailed($e);
        }
    }

    public function importExerciseLibraryRange(ImportExerciseLibraryAction $action): void
    {
        $this->authorize('create', Exercise::class);

        try {
            $this->validate($this->importRangeValidationRules(), [], $this->importRangeValidationAttributes());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        if (! $this->assertLibraryImportOpsAllowed()) {
            return;
        }

        /** @var User $user */
        $user = Auth::user();

        try {
            $result = $action->execute(new ImportExerciseLibraryData(
                adminUserId: (int) $user->getKey(),
                fromSourceId: (int) $this->formImportRange['from_source_id'],
                toSourceId: (int) $this->formImportRange['to_source_id'],
            ));
            $this->resetImportRangeForm();
            $this->trackExerciseLibraryBatch(
                batchId: $result['batch_id'] ?? null,
                kind: 'import',
                totalJobs: (int) $result['queued_jobs'],
            );
            $this->notifyImportQueued($result['queued_source_ids'], $result['queued_jobs']);
            $this->dispatch('close-admin-exercise-import-range-modal');
        } catch (ExerciseLibraryBatchAlreadyRunning $e) {
            $this->notifyLibraryBatchAlreadyRunning($e);
        } catch (InvalidArgumentException $e) {
            Notification::make()
                ->title('Invalid import range')
                ->body($e->getMessage())
                ->danger()
                ->send();
        } catch (Throwable $e) {
            $this->notifyImportFailed($e);
        }
    }

    public function resetImportRangeForm(): void
    {
        $this->formImportRange = [
            'from_source_id' => '',
            'to_source_id' => '',
        ];
        $this->resetValidation([
            'formImportRange.from_source_id',
            'formImportRange.to_source_id',
        ]);
    }

    public function backfillExerciseLibraryImages(BackfillExerciseLibraryImagesAction $action): void
    {
        $this->authorize('create', Exercise::class);

        if (! $this->assertLibraryImportOpsAllowed()) {
            return;
        }

        /** @var User $user */
        $user = Auth::user();

        try {
            $result = $action->execute(new BackfillExerciseLibraryImagesData(
                adminUserId: (int) $user->getKey(),
            ));
            $this->trackExerciseLibraryBatch(
                batchId: $result['batch_id'] ?? null,
                kind: 'backfill',
                totalJobs: (int) $result['queued_jobs'],
            );
            $this->notifyBackfillQueued($result['queued_exercise_ids'], $result['queued_jobs']);
        } catch (ExerciseLibraryBatchAlreadyRunning $e) {
            $this->notifyLibraryBatchAlreadyRunning($e);
        } catch (Throwable $e) {
            $this->notifyBackfillFailed($e);
        }
    }

    public function refreshExerciseLibraryQueueProgress(): void
    {
        $row = $this->resolveExerciseLibraryBatchRow();

        if ($row === null) {
            if (
                is_string($this->exerciseLibraryBatchId)
                && $this->exerciseLibraryBatchId !== ''
                && ($this->exerciseLibraryQueueProgress['active'] ?? false)
            ) {
                return;
            }

            $this->clearExerciseLibraryQueueProgress();

            return;
        }

        $this->exerciseLibraryBatchId = (string) $row->id;

        if ($row->finished_at !== null) {
            $this->clearExerciseLibraryQueueProgress();

            return;
        }

        $total = max(0, (int) $row->total_jobs);
        $pending = max(0, (int) $row->pending_jobs);
        $processed = max(0, $total - $pending);
        $percent = $total > 0
            ? (int) min(100, max(0, (int) round(($processed / $total) * 100)))
            : 0;
        $kind = str_contains((string) $row->name, 'images-backfill') ? 'backfill' : 'import';

        $this->exerciseLibraryQueueProgress = [
            'active' => true,
            'percent' => $percent,
            'processed' => $processed,
            'total' => $total,
            'label' => $kind === 'backfill'
                ? 'Attaching missing covers'
                : 'Importing exercise library',
            'kind' => $kind,
        ];
    }

    private function trackExerciseLibraryBatch(?string $batchId, string $kind, int $totalJobs): void
    {
        if ($batchId === null || $batchId === '' || $totalJobs < 1) {
            $this->clearExerciseLibraryQueueProgress();

            return;
        }

        $this->exerciseLibraryBatchId = $batchId;
        $this->refreshExerciseLibraryQueueProgress();

        if ($this->exerciseLibraryQueueProgress['active'] ?? false) {
            return;
        }

        $this->exerciseLibraryQueueProgress = [
            'active' => true,
            'percent' => 0,
            'processed' => 0,
            'total' => $totalJobs,
            'label' => $kind === 'backfill'
                ? 'Attaching missing covers'
                : 'Importing exercise library',
            'kind' => $kind,
        ];
    }

    private function clearExerciseLibraryQueueProgress(): void
    {
        $this->exerciseLibraryBatchId = null;
        $this->exerciseLibraryQueueProgress = [
            'active' => false,
            'percent' => 0,
            'processed' => 0,
            'total' => 0,
            'label' => '',
            'kind' => '',
        ];
    }

    private function resolveExerciseLibraryBatchRow(): ?object
    {
        $userId = (int) (Auth::id() ?? 0);
        if ($userId < 1) {
            return null;
        }

        if (is_string($this->exerciseLibraryBatchId) && $this->exerciseLibraryBatchId !== '') {
            $tracked = DB::table('job_batches')
                ->where('id', $this->exerciseLibraryBatchId)
                ->first();

            if ($tracked !== null) {
                return $tracked;
            }
        }

        return DB::table('job_batches')
            ->whereNull('finished_at')
            ->where(function ($query) use ($userId): void {
                $query->where('name', 'exercise-library-import-'.$userId)
                    ->orWhere('name', 'exercise-library-images-backfill-'.$userId);
            })
            ->orderByDesc('created_at')
            ->first();
    }

    private function assertLibraryImportOpsAllowed(): bool
    {
        if (ExerciseRateLimiter::attemptLibraryImportOps()) {
            return true;
        }

        Notification::make()
            ->title('Please wait before starting another library job')
            ->body('Library import and backfill can only be queued once per minute.')
            ->danger()
            ->send();

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function importRangeValidationRules(): array
    {
        return [
            'formImportRange.from_source_id' => ['required', 'integer', 'min:1'],
            'formImportRange.to_source_id' => [
                'required',
                'integer',
                'min:1',
                'gte:formImportRange.from_source_id',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function importRangeValidationAttributes(): array
    {
        return [
            'formImportRange.from_source_id' => 'from exercise id',
            'formImportRange.to_source_id' => 'to exercise id',
        ];
    }

    private function notifyImportQueued(int $sourceIds, int $jobs): void
    {
        Notification::make()
            ->title('Exercise library import queued')
            ->body($sourceIds === 0
                ? 'No matching rows found for that selection.'
                : "Queued {$sourceIds} exercises across {$jobs} job(s). Already imported rows will be skipped.")
            ->success()
            ->send();
    }

    private function notifyImportFailed(Throwable $e): void
    {
        Log::error('Admin exercise library import failed', ['exception' => $e]);

        Notification::make()
            ->title('Import failed')
            ->body('Could not queue the exercise library import. Please try again.')
            ->danger()
            ->send();
    }

    private function notifyLibraryBatchAlreadyRunning(ExerciseLibraryBatchAlreadyRunning $e): void
    {
        Notification::make()
            ->title('Library job already running')
            ->body($e->getMessage())
            ->danger()
            ->send();
    }

    private function notifyBackfillQueued(int $exerciseIds, int $jobs): void
    {
        Notification::make()
            ->title('Missing cover backfill queued')
            ->body($exerciseIds === 0
                ? 'No imported exercises are missing cover images.'
                : "Queued cover attach for {$exerciseIds} exercise(s) across {$jobs} job(s).")
            ->success()
            ->send();
    }

    private function notifyBackfillFailed(Throwable $e): void
    {
        Log::error('Admin exercise library image backfill failed', ['exception' => $e]);

        Notification::make()
            ->title('Backfill failed')
            ->body('Could not queue the missing cover backfill. Please try again.')
            ->danger()
            ->send();
    }

    private function notifyValidationFailure(ValidationException $e): void
    {
        $messages = collect($e->errors())
            ->flatten()
            ->take(4)
            ->implode("\n");

        Notification::make()
            ->title('Please fix the invalid fields')
            ->body($messages !== '' ? $messages : null)
            ->danger()
            ->send();
    }
}
