<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Exercises\Actions\DeleteExerciseAction;
use App\Domains\Exercises\Actions\UpdateExerciseAction;
use App\Domains\Exercises\DTO\DeleteExerciseData;
use App\Domains\Exercises\DTO\UpdateExerciseData;
use App\Domains\Exercises\Exceptions\ExerciseCannotBeDeleted;
use App\Domains\Exercises\Models\Exercise;
use App\Filament\Physio\Pages\Exercises;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Domains\Users\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

trait HandlesPhysioExerciseWrite
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, exercise?: array<string, mixed>, error?: string}
     */
    /**
     * @return array{ok: bool, redirect?: string, message?: string, error?: string}
     */
    protected function deletePhysioExercise(int $id): array
    {
        $exercise = Exercise::query()->find($id);

        if ($exercise === null) {
            Notification::make()
                ->title('Exercise not found')
                ->body('This exercise may have been deleted. Refresh the page.')
                ->danger()
                ->send();

            return ['ok' => false, 'error' => 'Exercise not found.'];
        }

        $this->authorize('delete', $exercise);

        try {
            app(DeleteExerciseAction::class)->execute(new DeleteExerciseData(id: $id));
        } catch (ExerciseCannotBeDeleted $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        } catch (ModelNotFoundException) {
            return ['ok' => false, 'error' => 'Exercise not found. Refresh the page.'];
        } catch (Throwable $e) {
            report($e);

            $body = config('app.debug')
                ? $e->getMessage()
                : 'Something went wrong. Please try again.';

            Notification::make()
                ->title('Could not delete exercise')
                ->body($body)
                ->danger()
                ->send();

            return ['ok' => false, 'error' => $body];
        }

        return [
            'ok' => true,
            'redirect' => Exercises::getUrl(panel: 'physio'),
            'message' => $exercise->name.' was removed from your library.',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, exercise?: array<string, mixed>, error?: string}
     */
    protected function updatePhysioExercise(int $id, array $payload): array
    {
        $exercise = Exercise::query()->find($id);

        if ($exercise === null) {
            Notification::make()
                ->title('Exercise not found')
                ->body('This exercise may have been deleted. Refresh the page.')
                ->danger()
                ->send();

            return ['ok' => false, 'error' => 'Exercise not found.'];
        }

        $this->authorize('update', $exercise);

        $payload = $this->prepareExercisePayload($payload);

        try {
            $validated = Validator::make($payload, $this->exercisePayloadRules())->validate();
        } catch (ValidationException $exception) {
            $first = $exception->validator->errors()->first() ?? 'Please check the form and try again.';

            return ['ok' => false, 'error' => $first];
        }

        /** @var User $user */
        $user = auth()->user();
        $therapistUserId = (int) $user->getKey();

        $dto = new UpdateExerciseData(
            id: $id,
            name: trim($validated['name']),
            desc: $this->trimmedOrNull($validated['desc'] ?? null),
            instructions: $this->trimmedOrNull($validated['instructions'] ?? null),
            targetMuscle: $this->mapNotSpecifiedToNull($validated['target_munscle']),
            bodyArea: $this->mapNotSpecifiedToNull($validated['body_area']),
            difficultyLevel: $this->mapNotSpecifiedToNull($validated['difficulety_klevel']),
            equipmentNeeded: $this->trimmedOrNull($validated['equipment_needed'] ?? null),
            userId: $user->isAdmin()
                ? ($exercise->user_id !== null ? (int) $exercise->user_id : null)
                : $therapistUserId,
            isActive: (bool) $validated['is_active'],
            isDefault: $user->isAdmin() ? (bool) $exercise->is_default : false,
        );

        try {
            $updated = app(UpdateExerciseAction::class)->execute($dto);
        } catch (ModelNotFoundException) {
            Notification::make()
                ->title('Exercise not found')
                ->body('This exercise may have been deleted. Refresh the page.')
                ->danger()
                ->send();

            return ['ok' => false, 'error' => 'Exercise not found.'];
        } catch (\Throwable $e) {
            report($e);

            $body = config('app.debug')
                ? $e->getMessage()
                : 'Something went wrong. Please try again.';

            Notification::make()
                ->title('Could not update exercise')
                ->body($body)
                ->danger()
                ->send();

            return ['ok' => false, 'error' => $body];
        }

        Notification::make()
            ->title('Exercise updated')
            ->body($updated->name.' was saved.')
            ->success()
            ->send();

        $presenterTherapistId = $user->isPhysioTherapist() ? $therapistUserId : ($updated->user_id !== null ? (int) $updated->user_id : 0);

        return [
            'ok' => true,
            'exercise' => ExerciseLibraryRowPresenter::toPhysioLibraryArray($updated, $presenterTherapistId),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function exercisePayloadRules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:255'],
            'desc' => ['nullable', 'string', 'max:5000'],
            'instructions' => ['nullable', 'string', 'max:65000'],
            'target_munscle' => ['required', 'string', 'in:'.implode(',', ExerciseTargetMuscles::physioValidationValues())],
            'body_area' => ['required', 'string', 'in:'.implode(',', ExerciseBodyAreas::physioValidationValues())],
            'difficulety_klevel' => ['required', 'string', 'in:'.implode(',', ExerciseDifficultyLevels::physioValidationValues())],
            'equipment_needed' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function prepareExercisePayload(array $payload): array
    {
        foreach (['name', 'desc'] as $key) {
            if (isset($payload[$key]) && is_string($payload[$key])) {
                $payload[$key] = trim($payload[$key]);
            }
        }

        foreach (['desc', 'instructions', 'target_munscle', 'equipment_needed'] as $key) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }
            if (is_string($payload[$key]) && trim($payload[$key]) === '') {
                $payload[$key] = null;
            }
        }

        if (array_key_exists('is_active', $payload)) {
            $payload['is_active'] = filter_var($payload['is_active'], FILTER_VALIDATE_BOOLEAN);
        }

        return $payload;
    }

    protected function mapNotSpecifiedToNull(string $value): ?string
    {
        return $value === 'Not specified' ? null : $value;
    }

    protected function trimmedOrNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
