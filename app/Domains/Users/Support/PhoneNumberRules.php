<?php

declare(strict_types=1);

namespace App\Domains\Users\Support;

use Closure;

/**
 * Shared phone validation for every panel form.
 *
 * Lebanon (+961): 7 or 8 subscriber digits after dropping a national trunk 0.
 * Landlines and the 03 mobile prefix are 7 digits (03 720 545 → +9613720545);
 * 70/71/76/78/79/81 mobiles are 8 digits. Other countries use a loose E.164 shape check.
 */
final class PhoneNumberRules
{
    public const string E164_PATTERN = '/^\+[1-9]\d{6,14}$/';

    public const string LEBANON_DIAL = '961';

    public const int LEBANON_LOCAL_MIN_LENGTH = 7;

    public const int LEBANON_LOCAL_MAX_LENGTH = 8;

    public const int LEBANON_LOCAL_LENGTH = self::LEBANON_LOCAL_MAX_LENGTH;

    public const int E164_MAX_DIGITS = 15;

    public static function isValid(?string $phone): bool
    {
        $trimmed = trim((string) ($phone ?? ''));

        if ($trimmed === '') {
            return false;
        }

        // Keep the normalizer's display padding, but do not let a seven-digit
        // bare local value become valid merely because it was padded to eight.
        $rawDigits = self::digitsForValidation($trimmed);
        if (! str_starts_with($trimmed, '+') && strlen($rawDigits) === 7) {
            return false;
        }

        $formatted = app(PhoneE164Normalizer::class)->format($trimmed);

        if (! is_string($formatted) || trim($formatted) === '') {
            return false;
        }

        if (preg_match('/^\d{8}$/', $formatted) === 1) {
            return true;
        }

        if (preg_match(self::E164_PATTERN, $formatted) !== 1) {
            return false;
        }

        if (! self::isLebanonE164($formatted)) {
            return preg_match(self::E164_PATTERN, $formatted) === 1;
        }

        $local = self::localDigitsAfterDial($formatted, self::LEBANON_DIAL);
        $length = strlen($local);

        if ($length === self::LEBANON_LOCAL_MIN_LENGTH) {
            return str_starts_with($local, '3');
        }

        return $length === self::LEBANON_LOCAL_MAX_LENGTH;
    }

    /**
     * Drop a single national trunk 0 after +961 so 03 720 545 stores as +9613720545.
     */
    public static function stripLebanonTrunkZero(string $e164): string
    {
        $trimmed = trim($e164);
        $prefix = '+'.self::LEBANON_DIAL;

        if (! str_starts_with($trimmed, $prefix)) {
            return $trimmed;
        }

        $local = substr($trimmed, strlen($prefix));

        if ($local !== '' && $local[0] === '0') {
            return $prefix.substr($local, 1);
        }

        return $trimmed;
    }

    public static function isLebanonE164(string $phone): bool
    {
        $trimmed = trim($phone);

        return str_starts_with($trimmed, '+'.self::LEBANON_DIAL)
            && ctype_digit(substr($trimmed, 1));
    }

    /**
     * A +961 number with a 7 digit national part not starting with 3 is a landline (no WhatsApp).
     * 03 mobiles (7 digits) and 8 digit mobiles stay valid.
     */
    public static function isLebanonLandline(string $e164): bool
    {
        if (! self::isLebanonE164($e164)) {
            return false;
        }

        $national = substr(trim($e164), strlen('+'.self::LEBANON_DIAL));

        return strlen($national) === 7 && $national[0] !== '3';
    }

    /**
     * Laravel attribute rule — no-ops on blank so `nullable` / `required` stay authoritative.
     */
    public static function validationRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null) {
                return;
            }

            if (! is_string($value)) {
                $fail(self::invalidMessage());

                return;
            }

            $trimmed = trim($value);

            if ($trimmed === '') {
                return;
            }

            if (self::isValid($trimmed)) {
                return;
            }

            if (self::isLebanonE164($trimmed) || str_starts_with($trimmed, '+'.self::LEBANON_DIAL)) {
                $fail(self::lebanonMessage());

                return;
            }

            $fail(self::invalidMessage());
        };
    }

    /**
     * @return list<mixed>
     */
    public static function required(): array
    {
        return ['required', 'string', self::validationRule()];
    }

    /**
     * @return list<mixed>
     */
    public static function optional(): array
    {
        return ['nullable', 'string', self::validationRule()];
    }

    public static function invalidMessage(): string
    {
        return 'Phone must be a valid Lebanese number (8 digits, e.g. 03123456 or +96171110001), or a valid international format.';
    }

    public static function lebanonMessage(): string
    {
        return 'Lebanese phone numbers must have 7 or 8 digits after +961.';
    }

    public static function localDigitsAfterDial(string $e164, string $dial): string
    {
        $digits = substr($e164, 1);

        if (! str_starts_with($digits, $dial)) {
            return '';
        }

        $local = substr($digits, strlen($dial));

        if ($local !== '' && $local[0] === '0') {
            return substr($local, 1);
        }

        return $local;
    }

    private static function digitsForValidation(string $phone): string
    {
        return (string) preg_replace('/\D+/', '', $phone);
    }
}
