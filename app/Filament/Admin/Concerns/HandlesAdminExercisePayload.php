<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Support\ExercisePayloadNormalizer;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin-only exercise form helpers: creater control, prefills, and thin Domain wrappers.
 *
 * Shared field rules and payload shaping live in
 * {@see ExerciseFormRules} and {@see ExercisePayloadNormalizer}.
 */
trait HandlesAdminExercisePayload
{
    /**
     * @return array<string, mixed>
     */
    protected function adminExercisePayloadRules(): array
    {
        return ExerciseFormRules::adminPayloadRules();
    }

    /**
     * Rules for the admin "creater" control (create or edit).
     *
     * @return array<string, mixed>
     */
    protected function adminExerciseCreaterRules(bool $forUpdate = false): array
    {
        $types = $forUpdate
            ? ['me', 'therapist', 'other']
            : ['me', 'therapist'];

        return [
            'creater_type' => ['required', Rule::in($types)],
            'creater_me_user_id' => [
                'nullable',
                'integer',
            ],
            'creater_therapist_user_id' => [
                'nullable',
                'integer',
                'required_if:creater_type,therapist',
                Rule::exists('therapist_profiles', 'user_id'),
            ],
        ];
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
        $authId = auth()->id();

        if ($authId === null) {
            return null;
        }

        $authInt = (int) $authId;

        if (! array_key_exists('creater_me_user_id', $validated) || $validated['creater_me_user_id'] === null || $validated['creater_me_user_id'] === '') {
            return $authInt;
        }

        $from = (int) $validated['creater_me_user_id'];

        if ($from !== $authInt) {
            throw ValidationException::withMessages([
                'creater_me_user_id' => 'The selected user does not match your session.',
            ]);
        }

        return $authInt;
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

        $rules = $this->adminExercisePayloadRules();
        if ($hadCreaterPayload) {
            $rules = array_merge($rules, $this->adminExerciseCreaterRules(true));
        }

        $validated = Validator::make($payload, $rules)->validate();

        if ($hadCreaterPayload) {
            $resolvedUserId = match ($validated['creater_type']) {
                'me' => $this->resolveAdminCreaterUserIdForMePayload($validated),
                'therapist' => (int) $validated['creater_therapist_user_id'],
                'other' => $exercise->user_id !== null ? (int) $exercise->user_id : null,
                default => null,
            };

            if (($validated['creater_type'] ?? '') === 'therapist') {
                $validated['is_default'] = false;
            } elseif (($validated['creater_type'] ?? '') === 'me') {
                $validated['is_default'] = true;
            }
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
        $payload = ExercisePayloadNormalizer::normalize($payload, mapChoicesToNull: true);

        if (! array_key_exists('is_active', $payload)) {
            $payload['is_active'] = true;
        }
        if (! array_key_exists('is_default', $payload)) {
            $payload['is_default'] = true;
        }

        if ($withCreater) {
            if (! isset($payload['creater_type']) || ! is_string($payload['creater_type'])) {
                $payload['creater_type'] = 'me';
            } else {
                $payload['creater_type'] = strtolower(trim($payload['creater_type']));
            }

            if ($payload['creater_type'] !== 'therapist') {
                $payload['creater_therapist_user_id'] = null;
            } else {
                $tid = $payload['creater_therapist_user_id'] ?? null;
                if ($tid === '' || $tid === null) {
                    $payload['creater_therapist_user_id'] = null;
                } elseif (is_numeric($tid)) {
                    $payload['creater_therapist_user_id'] = (int) $tid;
                }
            }

            if ($payload['creater_type'] !== 'me') {
                $payload['creater_me_user_id'] = null;
            } else {
                $mid = $payload['creater_me_user_id'] ?? null;
                if ($mid === '' || $mid === null) {
                    $payload['creater_me_user_id'] = null;
                } elseif (is_numeric($mid)) {
                    $payload['creater_me_user_id'] = (int) $mid;
                }
            }

            if ($payload['creater_type'] === 'therapist') {
                $payload['is_default'] = false;
            } elseif ($payload['creater_type'] === 'me') {
                $payload['is_default'] = true;
            }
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
        $notSpecified = ExerciseFormRules::NOT_SPECIFIED;

        $selectOrNotSpecified = static function (?string $value) use ($notSpecified): string {
            $trimmed = trim((string) ($value ?? ''));

            return $trimmed !== '' ? $trimmed : $notSpecified;
        };

        $uid = $row['user_id'] ?? null;
        $uid = $uid === null || $uid === '' ? null : (int) $uid;

        $createrType = 'me';
        $createrTherapistUserId = '';
        $createrOtherLabel = '';

        if ($uid !== null) {
            if ($currentUserId !== null && $uid === $currentUserId) {
                $createrType = 'me';
            } elseif (in_array($uid, $therapistUserIds, true)) {
                $createrType = 'therapist';
                $createrTherapistUserId = (string) $uid;
            } else {
                $createrType = 'other';
                $createrOtherLabel = (string) ($row['creater_owner_label'] ?? 'Linked user #'.$uid);
            }
        }

        $isDefault = (bool) ($row['is_default'] ?? false);
        if ($createrType === 'me') {
            $isDefault = true;
        } elseif ($createrType === 'therapist') {
            $isDefault = false;
        }

        return [
            'name' => (string) ($row['name'] ?? ''),
            'desc' => (string) ($row['desc'] ?? ''),
            'instructions' => (string) ($row['instructions'] ?? ''),
            'video_url' => (string) ($row['video_url'] ?? ''),
            'target_munscle' => $selectOrNotSpecified(isset($row['target_munscle']) ? (string) $row['target_munscle'] : null),
            'body_area' => $selectOrNotSpecified(isset($row['body_area']) ? (string) $row['body_area'] : null),
            'difficulety_klevel' => $selectOrNotSpecified(isset($row['difficulety_klevel']) ? (string) $row['difficulety_klevel'] : null),
            'equipment_needed' => (string) ($row['equipment_needed'] ?? ''),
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
        $notSpecified = ExerciseFormRules::NOT_SPECIFIED;

        return [
            'name' => '',
            'desc' => '',
            'instructions' => '',
            'video_url' => '',
            'target_munscle' => $notSpecified,
            'body_area' => $notSpecified,
            'difficulety_klevel' => $notSpecified,
            'equipment_needed' => '',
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
        return ExerciseFormRules::limitsForView();
    }
}
