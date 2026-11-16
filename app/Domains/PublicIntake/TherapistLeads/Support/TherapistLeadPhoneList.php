<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadPhoneListData;
use App\Domains\Users\Support\PhoneNumberRules;

/**
 * Splits a phone cell that may hold several numbers, as in directory exports:
 * "01/334872 - 03/731930 ; 81/818001 / Fax:01/334872".
 *
 * - A cell without "fax" that parses as one number is that number alone (the weekly file).
 * - Otherwise the cell is split on ";", ",", "|", and on "-" or "/" only when surrounded by
 *   spaces, so "01/334872" stays one number.
 * - A segment starting with "Fax" (optionally "Fax:" or "Fax.") and every segment after it is a fax.
 * - Primary: the first non-fax mobile (any number that is not a Lebanese landline), else the
 *   first non-fax landline, else the first fax (faxUsedAsPrimary).
 */
final class TherapistLeadPhoneList
{
    private const string SPLIT_PATTERN = '/\s*[;,|]\s*|\s+[-\/]\s+/u';

    private const string FAX_PREFIX_PATTERN = '/^fax\s*[:.]?\s*/iu';

    public function __construct(
        private readonly TherapistLeadPhone $leadPhone,
    ) {}

    public function parse(?string $text): TherapistLeadPhoneListData
    {
        $trimmed = trim((string) $text);

        if ($trimmed === '') {
            return new TherapistLeadPhoneListData(null);
        }

        if (mb_stripos($trimmed, 'fax') === false) {
            $single = $this->leadPhone->toE164($trimmed);

            if ($single !== null) {
                return new TherapistLeadPhoneListData($single);
            }
        }

        $segments = preg_split(self::SPLIT_PATTERN, $trimmed) ?: [$trimmed];
        $numbers = [];
        $fax = [];
        $unparsed = [];
        $inFax = false;

        foreach ($segments as $segment) {
            $segment = trim($segment);

            if ($segment === '') {
                continue;
            }

            $numberText = $segment;

            if (preg_match(self::FAX_PREFIX_PATTERN, $segment) === 1) {
                $inFax = true;
                $numberText = (string) preg_replace(self::FAX_PREFIX_PATTERN, '', $segment);
            }

            $e164 = $this->leadPhone->toE164($numberText);

            if ($e164 === null) {
                $unparsed[] = $segment;
            } elseif ($inFax) {
                $fax[] = $e164;
            } else {
                $numbers[] = $e164;
            }
        }

        $primary = $this->firstMobile($numbers) ?? ($numbers[0] ?? null);
        $faxUsedAsPrimary = false;

        if ($primary === null && $fax !== []) {
            $primary = $fax[0];
            $faxUsedAsPrimary = true;
        }

        return new TherapistLeadPhoneListData(
            primary: $primary,
            others: $this->without($numbers, $primary),
            fax: $this->without($fax, $primary),
            unparsed: $unparsed,
            faxUsedAsPrimary: $faxUsedAsPrimary,
        );
    }

    /**
     * @param  list<string>  $numbers
     */
    private function firstMobile(array $numbers): ?string
    {
        foreach ($numbers as $number) {
            if (! PhoneNumberRules::isLebanonLandline($number)) {
                return $number;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $numbers
     * @return list<string>
     */
    private function without(array $numbers, ?string $primary): array
    {
        return array_values(array_unique(array_filter(
            $numbers,
            static fn (string $number): bool => $number !== $primary,
        )));
    }
}
