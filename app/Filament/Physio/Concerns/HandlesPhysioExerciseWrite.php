<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Exercises\Actions\DeleteExerciseAction;
use App\Domains\Exercises\Actions\UpdateExerciseAction;
use App\Domains\Exercises\Exceptions\ExerciseCannotBeDeleted;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Support\ExercisePayloadNormalizer;
use App\Domains\Users\Models\User;
use App\Filament\Concerns\MapsExerciseFormPayload;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Pages\Exercises;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Requires {@see NotifiesWithFilament} on the consuming page class.
 */
trait HandlesPhysioExerciseWrite
{
    use MapsExerciseFormPayload;

    /**
     * @return array{ok: bool, redirect?: string, message?: string, error?: string}
     */
    protected function deletePhysioExercise(int $id): array
    {
        $exercise = app(ExerciseRepository::class)->findById($id);

        if ($exercise === null) {
            $this->notifyError('Exercise not found. This exercise may have been deleted. Refresh the page.');

            return ['ok' => false, 'error' => 'Exercise not found.'];
        }

        $this->authorize('delete', $exercise);

        try {
            app(DeleteExerciseAction::class)->execute($id);
        } catch (ExerciseCannotBeDeleted $e) {
            $this->notifyError($e->getMessage());

            return ['ok' => false, 'error' => $e->getMessage()];
        } catch (ModelNotFoundException) {
            $this->notifyError('Exercise not found. Refresh the page.');

            return ['ok' => false, 'error' => 'Exercise not found. Refresh the page.'];
        } catch (Throwable $e) {
            report($e);

            $body = config('app.debug')
                ? $e->getMessage()
                : 'Something went wrong. Please try again.';

            $this->notifyError($body);

            return ['ok' => false, 'error' => $body];
        }

        $message = $exercise->name.' was removed from your library.';
        $this->notifySuccess($message);

        return [
            'ok' => true,
            'redirect' => Exercises::getUrl(panel: 'physio'),
            'message' => $message,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, exercise?: array<string, mixed>, error?: string}
     */
    protected function updatePhysioExercise(int $id, array $payload): array
    {
        $exercise = app(ExerciseRepository::class)->findById($id);

        if ($exercise === null) {
            $this->notifyError('Exercise not found. This exercise may have been deleted. Refresh the page.');

            return ['ok' => false, 'error' => 'Exercise not found.'];
        }

        $this->authorize('update', $exercise);

        $payload = $this->prepareExercisePayload($payload);

        try {
            $validated = Validator::make($payload, $this->exercisePayloadRules($exercise->only(ExerciseFormRules::CHOICE_COLUMNS)))->validate();
        } catch (ValidationException $exception) {
            $first = $exception->validator->errors()->first() ?? 'Please check the form and try again.';
            $this->notifyError($first);

            return ['ok' => false, 'error' => $first];
        }

        /** @var User $user */
        $user = auth()->user();
        $therapistUserId = (int) $user->getKey();

        $dto = ExercisePayloadNormalizer::toUpdateData(
            $validated,
            id: $id,
            userId: $user->isAdmin()
                ? ($exercise->user_id !== null ? (int) $exercise->user_id : null)
                : $therapistUserId,
            isDefault: $user->isAdmin() ? (bool) $exercise->is_default : false,
        );

        try {
            $updated = app(UpdateExerciseAction::class)->execute($dto);
        } catch (ModelNotFoundException) {
            $this->notifyError('Exercise not found. This exercise may have been deleted. Refresh the page.');

            return ['ok' => false, 'error' => 'Exercise not found.'];
        } catch (\Throwable $e) {
            report($e);

            $body = config('app.debug')
                ? $e->getMessage()
                : 'Something went wrong. Please try again.';

            $this->notifyError($body);

            return ['ok' => false, 'error' => $body];
        }

        $this->notifySuccess($updated->name.' was saved.');

        $presenterTherapistId = $user->isPhysioTherapist() ? $therapistUserId : ($updated->user_id !== null ? (int) $updated->user_id : 0);

        return [
            'ok' => true,
            'exercise' => ExerciseLibraryRowPresenter::toPhysioDetailsArray($updated, $presenterTherapistId),
        ];
    }

    /**
     * @param  array<string, mixed>  $storedChoices
     * @return array<string, mixed>
     */
    protected function exercisePayloadRules(array $storedChoices = []): array
    {
        return ExerciseFormRules::physioPayloadRules($storedChoices);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function prepareExercisePayload(array $payload): array
    {
        return $this->normalizeExerciseFormPayload($payload, mapChoicesToNull: false);
    }
}
