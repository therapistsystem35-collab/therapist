<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Support\AdminExerciseCreater;
use App\Filament\Concerns\MapsExerciseFormPayload;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Admin-only exercise form helpers: creater control, prefills, and thin Domain wrappers.
 *
 * Shared field rules and payload shaping live in
 * {@see ExerciseFormRules} and {@see MapsExerciseFormPayload}.
 */
trait HandlesAdminExercisePayload
{
    use MapsExerciseFormPayload;

    /**
     * @param  array<string, mixed>  $storedChoices
     * @return array<string, mixed>
     */
    protected function adminExercisePayloadRules(array $storedChoices = []): array
    {
        return ExerciseFormRules::adminPayloadRules($storedChoices);
    }

    /**
     * The catalog-backed values currently stored on an exercise, so an edit that leaves a
     * legacy (off-catalog) value alone still validates.
     *
     * @return array<string, mixed>
     */
    protected function adminStoredChoices(?int $exerciseId): array
    {
        if ($exerciseId === null || $exerciseId <= 0) {
            return [];
        }

        return app(ExerciseRepository::class)->findById($exerciseId)?->only(ExerciseFormRules::CHOICE_COLUMNS) ?? [];
    }

    /**
     * Rules for the admin "creater" control (create or edit).
     *
     * @return array<string, mixed>
     */
    protected function adminExerciseCreaterRules(bool $forUpdate = false): array
    {
        return AdminExerciseCreater::rules($forUpdate);
    }

    /**
     * Resolves {@see Exercise::$user_id} when creater is the logged-in admin ("me").
     *
     * @param  array<string, mixed>  $validated
     *
     * @throws ValidationException
     */
    protected function resolveAdminCreaterUserIdForMePayload(array $validated): ?int
    {
        return AdminExerciseCreater::sessionUserId($validated);
    }

    /**
     * Validates admin exercise update payload and resolves the exercise {@see Exercise::$user_id}.
     *
     * @param  array<string, mixed>  $payload
     * @return array{validated: array<string, mixed>, resolved_user_id: int|null}
     *
     * @throws ValidationException
     */
    protected function validateAdminExerciseUpdatePayload(Exercise $exercise, array $payload): array
    {
        $hadCreaterPayload = array_key_exists('creater_type', $payload);
        $payload = $this->prepareAdminExercisePayload($payload, $hadCreaterPayload);

        $rules = $this->adminExercisePayloadRules($exercise->only(ExerciseFormRules::CHOICE_COLUMNS));
        if ($hadCreaterPayload) {
            $rules = array_merge($rules, $this->adminExerciseCreaterRules(true));
        }

        $validated = Validator::make($payload, $rules)->validate();

        if ($hadCreaterPayload) {
            $resolved = AdminExerciseCreater::resolve(
                $validated,
                $exercise->user_id !== null ? (int) $exercise->user_id : null,
            );
            $validated = $resolved['validated'];
            $resolvedUserId = $resolved['user_id'];
        } else {
            $resolvedUserId = $exercise->user_id !== null ? (int) $exercise->user_id : null;
        }

        return [
            'validated' => $validated,
            'resolved_user_id' => $resolvedUserId,
        ];
    }

    /**
     * Trim strings, map empty / "Not specified" to null, normalize booleans and creater fields.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function prepareAdminExercisePayload(array $payload, bool $withCreater = true): array
    {
        $payload = $this->normalizeExerciseFormPayload($payload, mapChoicesToNull: true);

        if (! array_key_exists('is_active', $payload)) {
            $payload['is_active'] = true;
        }
        if (! array_key_exists('is_default', $payload)) {
            $payload['is_default'] = true;
        }

        if ($withCreater) {
            $payload = AdminExerciseCreater::prepare($payload);
        }

        return $payload;
    }

    /**
     * Maps an admin library card row to Livewire {@see editData} for Pattern A modals.
     *
     * @param  array<string, mixed>  $row
     * @param  list<int>  $therapistUserIds
     * @return array<string, mixed>
     */
    protected function editDataFromLibraryRow(array $row, ?int $currentUserId, array $therapistUserIds): array
    {
        $clinical = $this->clinicalFieldsFromLibraryRow($row, useNotSpecifiedPlaceholder: true);

        $uid = $row['user_id'] ?? null;
        $uid = $uid === null || $uid === '' ? null : (int) $uid;
        $creater = AdminExerciseCreater::classify($uid, $currentUserId, $therapistUserIds, (bool) ($row['is_default'] ?? false));
        $createrType = $creater['type'];
        $createrTherapistUserId = $creater['therapist_user_id'] !== null ? (string) $creater['therapist_user_id'] : '';
        $createrOtherLabel = $createrType === 'other'
            ? (string) ($row['creater_owner_label'] ?? 'Linked user #'.$uid)
            : '';
        $isDefault = $creater['is_default'];

        return [
            ...$clinical,
            'creater_type' => $createrType,
            'creater_therapist_user_id' => $createrTherapistUserId,
            'creater_other_label' => $createrOtherLabel,
            'is_active' => (bool) ($row['is_active'] ?? true),
            'is_default' => $isDefault,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultAdminExerciseCreateData(): array
    {
        return [
            ...$this->defaultClinicalExerciseFormData(),
            'creater_type' => 'me',
            'creater_therapist_user_id' => '',
            'creater_other_label' => '',
            'is_active' => true,
            'is_default' => true,
        ];
    }

    /**
     * @return array<string, int|string>
     */
    protected function adminExerciseFormLimitsForView(): array
    {
        return $this->exerciseFormLimitsForView();
    }
}
