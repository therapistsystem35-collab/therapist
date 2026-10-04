<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * The optional medical intake of a booking (spec 7.2 step 6, 11.1 step 6). Every field optional.
 *
 * Stored encrypted on the request, never anywhere else except the three mapped fields of a patients
 * row the accept itself created. Pain area, pain level and progression never leave the request.
 */
final class BookingIntake
{
    public const int TEXT_MAX_LENGTH = 1000;

    public const int PAIN_MAX = 10;

    /** @var list<string> Body areas the patient can pick. Fixed keys, labelled in lang/*\/booking.php. */
    public const array AREAS = [
        'head', 'neck', 'shoulder_left', 'shoulder_right', 'upper_back', 'lower_back', 'chest', 'abdomen',
        'elbow_left', 'elbow_right', 'wrist_hand_left', 'wrist_hand_right', 'hip_left', 'hip_right',
        'knee_left', 'knee_right', 'ankle_foot_left', 'ankle_foot_right',
    ];

    /** @var list<string> Returning patients only (spec 7.2 step 6). */
    public const array PROGRESSION = ['better', 'same', 'worse'];

    /** @var list<string> */
    public const array TEXT_FIELDS = ['main_complaint', 'medical_history', 'allergies', 'medications'];

    /**
     * Cleans raw form input. Unknown keys, unknown areas, an out of range pain level and a progression
     * for a new patient are dropped, text is capped, and an intake with nothing in it becomes null.
     *
     * @param  array<string, mixed>|null  $raw
     * @return array<string, mixed>|null
     */
    public static function sanitize(?array $raw, bool $returning): ?array
    {
        if ($raw === null) {
            return null;
        }

        $clean = [];

        foreach (self::TEXT_FIELDS as $field) {
            $value = $raw[$field] ?? null;

            if (! is_string($value)) {
                continue;
            }

            $text = self::text($value);

            if ($text !== '') {
                $clean[$field] = $text;
            }
        }

        $areas = $raw['pain_areas'] ?? [];

        if (is_array($areas)) {
            $areas = array_values(array_unique(array_filter($areas, fn ($a): bool => is_string($a) && in_array($a, self::AREAS, true))));

            if ($areas !== []) {
                $clean['pain_areas'] = $areas;
            }
        }

        $level = $raw['pain_level'] ?? null;

        if (is_numeric($level) && (string) (int) $level === trim((string) $level) && (int) $level >= 0 && (int) $level <= self::PAIN_MAX) {
            $clean['pain_level'] = (int) $level;
        }

        $progression = $raw['progression'] ?? null;

        if ($returning && is_string($progression) && in_array($progression, self::PROGRESSION, true)) {
            $clean['progression'] = $progression;
        }

        return $clean === [] ? null : $clean;
    }

    /**
     * Free text keeps its line breaks (it ends up in a clinical note) but loses control characters,
     * trailing spaces and runs of blank lines, and is capped.
     */
    public static function text(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = str_replace("\t", ' ', $value);
        $value = (string) preg_replace('/[^\P{C}\n]+/u', '', $value);
        $value = (string) preg_replace('/[ \t]+\n/', "\n", $value);
        $value = (string) preg_replace("/\n{3,}/", "\n\n", $value);
        $value = trim($value);

        return mb_strlen($value) > self::TEXT_MAX_LENGTH ? rtrim(mb_substr($value, 0, self::TEXT_MAX_LENGTH)) : $value;
    }

    /**
     * Spec 11.1 step 6: medical history and allergies into `pmh` (allergies under a labelled line),
     * current medications into `referral_medication`, main complaint into `note`. Only what was given.
     *
     * @param  array<string, mixed>  $intake
     * @return array{pmh?: string, referral_medication?: string, note?: string}
     */
    public static function patientFields(array $intake): array
    {
        $fields = [];

        $pmh = [];
        if (! empty($intake['medical_history'])) {
            $pmh[] = (string) $intake['medical_history'];
        }
        if (! empty($intake['allergies'])) {
            $pmh[] = 'Allergies: '.$intake['allergies'];
        }
        if ($pmh !== []) {
            $fields['pmh'] = implode("\n", $pmh);
        }

        if (! empty($intake['medications'])) {
            $fields['referral_medication'] = (string) $intake['medications'];
        }

        if (! empty($intake['main_complaint'])) {
            $fields['note'] = (string) $intake['main_complaint'];
        }

        return $fields;
    }
}
