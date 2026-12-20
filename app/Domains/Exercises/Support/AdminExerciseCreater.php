<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin exercise "creater" decision: who owns the row, and whether it is a default.
 * The admin JSON API calls this. Encrypted ids are decoded
 * by the caller before {@see self::prepare()}.
 */
final class AdminExerciseCreater
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(bool $forUpdate = false): array
    {
        $types = $forUpdate
            ? ['me', 'therapist', 'other']
            : ['me', 'therapist'];

        return [
            'creater_type' => ['required', Rule::in($types)],
            'creater_me_user_id' => ['nullable', 'integer'],
            'creater_therapist_user_id' => [
                'nullable',
                'integer',
                'required_if:creater_type,therapist',
                Rule::exists('therapist_profiles', 'user_id'),
            ],
        ];
    }

    /**
     * The admin create / update input ready for validation: trimmed, "Not specified" mapped to null,
     * active and default on unless sent, and the creater fields resolved.
     *
     * @param  array<string, mixed>  $input
     * @param  int|null  $therapistUserId  the decoded `creater_therapist_id` of a "therapist" creater
     * @return array<string, mixed>
     */
    public static function payload(array $input, ?int $therapistUserId): array
    {
        $payload = ExercisePayloadNormalizer::normalize($input, mapChoicesToNull: true);
        $payload['is_active'] = array_key_exists('is_active', $payload) ? (bool) $payload['is_active'] : true;
        $payload['is_default'] = array_key_exists('is_default', $payload) ? (bool) $payload['is_default'] : true;

        if (strtolower(trim((string) ($payload['creater_type'] ?? 'me'))) === 'therapist') {
            $payload['creater_therapist_user_id'] = $therapistUserId;
        }

        return self::prepare($payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function prepare(array $payload): array
    {
        if (! isset($payload['creater_type']) || ! is_string($payload['creater_type'])) {
            $payload['creater_type'] = 'me';
        } else {
            $payload['creater_type'] = strtolower(trim($payload['creater_type']));
        }

        if ($payload['creater_type'] !== 'therapist') {
            $payload['creater_therapist_user_id'] = null;
        } else {
            $payload['creater_therapist_user_id'] = self::integerOrNull($payload['creater_therapist_user_id'] ?? null);
        }

        if ($payload['creater_type'] !== 'me') {
            $payload['creater_me_user_id'] = null;
        } else {
            $payload['creater_me_user_id'] = self::integerOrNull($payload['creater_me_user_id'] ?? null);
        }

        $default = self::isDefault($payload['creater_type']);
        if ($default !== null) {
            $payload['is_default'] = $default;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{validated: array<string, mixed>, user_id: int|null}
     */
    public static function resolve(array $validated, ?int $fallbackUserId = null): array
    {
        $type = (string) ($validated['creater_type'] ?? '');
        $default = self::isDefault($type);

        if ($default !== null) {
            $validated['is_default'] = $default;
        }

        $userId = match ($type) {
            'me' => self::sessionUserId($validated),
            'therapist' => (int) $validated['creater_therapist_user_id'],
            'other' => $fallbackUserId,
            default => null,
        };

        return [
            'validated' => $validated,
            'user_id' => $userId,
        ];
    }

    /**
     * @param  list<int>  $therapistUserIds
     * @return array{type: string, therapist_user_id: int|null, is_default: bool}
     */
    public static function classify(?int $ownerId, ?int $currentUserId, array $therapistUserIds, bool $storedDefault): array
    {
        $type = 'me';
        $therapistUserId = null;

        if ($ownerId !== null && ! ($currentUserId !== null && $ownerId === $currentUserId)) {
            if (in_array($ownerId, $therapistUserIds, true)) {
                $type = 'therapist';
                $therapistUserId = $ownerId;
            } else {
                $type = 'other';
            }
        }

        return [
            'type' => $type,
            'therapist_user_id' => $therapistUserId,
            'is_default' => self::isDefault($type) ?? $storedDefault,
        ];
    }

    public static function isDefault(string $type): ?bool
    {
        return match ($type) {
            'me' => true,
            'therapist' => false,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function sessionUserId(array $validated): ?int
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

    private static function integerOrNull(mixed $value): ?int
    {
        if ($value === '' || $value === null) {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }
}
