<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportRawRowData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportRowData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Cell text to lead values for one row of the lead file.
 *
 * Contact rules (a lead needs a phone, an Instagram handle or an email):
 * - The phone cell may hold several numbers and fax numbers (TherapistLeadPhoneList): the primary
 *   one is stored, the rest go to the notes. A fax is stored only when nothing else is there,
 *   with a warning.
 * - Phone empty: the WhatsApp column is used as the phone when it holds a wa.me or
 *   api.whatsapp.com link (or plain digits). The WhatsApp column is never stored otherwise.
 * - Any contact (phone, Instagram or email) present but not usable: with another valid contact
 *   the row is imported without it and with a warning; without one the row is invalid.
 * - Email is optional in the file; a mailto: link gives its address.
 *
 * Other fields never make a row invalid: an unusable website, followers, found date, type or
 * source is stored as empty. A region that mentions Instagram is a scraping artefact and is
 * stored as empty; an empty region is then looked up from the city in
 * therapist_leads.import.town_regions. The file's Status column is ignored (imported leads start
 * Not contacted).
 *
 * Directory lists (an Address column and no Source column): the city is the first " - " part of
 * the address, the address goes to the notes, the source is Directory. In any file a "(MOF# ...)"
 * registration in the name is moved to the notes.
 *
 * Notes are built in this order, one per line: the file's Notes, Address, Registration, other
 * numbers, fax numbers, phone text that is not a number.
 */
final class TherapistLeadRowNormalizer
{
    public const string REASON_NAME_MISSING = 'Name is missing';

    public const string REASON_NAME_TOO_LONG = 'Name is longer than 255 characters';

    public const string REASON_NO_CONTACT = 'No phone number, Instagram handle or email';

    public const string REASON_PHONE_INVALID = 'Phone number is not valid';

    public const string REASON_INSTAGRAM_INVALID = 'Instagram handle is not valid';

    public const string REASON_EMAIL_INVALID = 'Email address is not valid';

    public const string WARNING_PHONE_DROPPED = 'Phone number is not valid and was left out';

    public const string WARNING_INSTAGRAM_DROPPED = 'Instagram handle is not valid and was left out';

    public const string WARNING_EMAIL_DROPPED = 'Email address is not valid and was left out';

    public const string WARNING_FAX_USED = 'Only a fax number was found, so it was saved as the phone';

    private const int NAME_MAX_LENGTH = 255;

    private const int CITY_REGION_MAX_LENGTH = 120;

    private const int EXTERNAL_ID_MAX_LENGTH = 64;

    private const int FOLLOWERS_MAX = 2147483647;

    /** Same limit as the notes field in TherapistLeadRules. */
    private const int NOTES_MAX_LENGTH = 5000;

    /** A parenthetical holding a Ministry of Finance registration, as in "S.A.L(MOF#3133866)". */
    private const string MOF_PATTERN = '/\s*\(([^()]*\bMOF\b[^()]*)\)/iu';

    public function __construct(
        private readonly TherapistLeadPhone $leadPhone,
        private readonly TherapistLeadPhoneList $phoneList,
    ) {}

    public function normalize(TherapistLeadImportRawRowData $raw): TherapistLeadImportRowData
    {
        [$name, $registrations] = $this->splitRegistration($raw->cell('name'));
        $warnings = [];
        $invalidReason = null;

        $phoneText = $raw->cell('phone') ?? $this->phoneFromWhatsApp($raw->cell('whatsapp'));
        $phones = $this->phoneList->parse($phoneText);
        $phone = $phones->primary;
        $instagramText = $raw->cell('instagram');
        $instagram = TherapistLeadInstagramHandle::normalize($instagramText);
        $emailText = $raw->cell('email');
        $email = TherapistLeadEmail::normalize($emailText);

        if ($name === null) {
            $invalidReason = self::REASON_NAME_MISSING;
        } elseif (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            $invalidReason = self::REASON_NAME_TOO_LONG;
        } elseif ($phone === null && $instagram === null && $email === null) {
            $invalidReason = match (true) {
                $phoneText !== null => self::REASON_PHONE_INVALID,
                $instagramText !== null => self::REASON_INSTAGRAM_INVALID,
                $emailText !== null => self::REASON_EMAIL_INVALID,
                default => self::REASON_NO_CONTACT,
            };
        } else {
            if ($phoneText !== null && $phone === null) {
                $warnings[] = self::WARNING_PHONE_DROPPED;
            }

            if ($phones->faxUsedAsPrimary) {
                $warnings[] = self::WARNING_FAX_USED;
            }

            if ($instagramText !== null && $instagram === null) {
                $warnings[] = self::WARNING_INSTAGRAM_DROPPED;
            }

            if ($emailText !== null && $email === null) {
                $warnings[] = self::WARNING_EMAIL_DROPPED;
            }
        }

        $region = $this->limited($raw->cell('region'), self::CITY_REGION_MAX_LENGTH);

        if ($region !== null && mb_stripos($region, 'instagram') !== false) {
            $region = null;
        }

        $address = $raw->cell('address');
        $city = $this->limited($raw->cell('city') ?? $this->cityFromAddress($address), self::CITY_REGION_MAX_LENGTH);
        $region ??= $this->regionForCity($city);

        $source = TherapistLeadSource::fromFileLabel($raw->cell('source'));

        if ($source === null && array_key_exists('address', $raw->cells) && ! array_key_exists('source', $raw->cells)) {
            $source = TherapistLeadSource::Directory;
        }

        $notes = $this->notes([
            $raw->cell('notes'),
            $address === null ? null : 'Address: '.$address,
            $registrations === [] ? null : 'Registration: '.implode(', ', $registrations),
            $phones->others === [] ? null : 'Other numbers: '.implode(', ', $phones->others),
            $phones->fax === [] ? null : 'Fax: '.implode(', ', $phones->fax),
            $phones->unparsed === [] || ! $phones->hasNumbers() ? null : 'Phone text not recognised: '.implode('; ', $phones->unparsed),
        ]);

        return new TherapistLeadImportRowData(
            rowNumber: $raw->rowNumber,
            name: $name,
            phone: $phone,
            phoneDigits: $phone === null ? null : $this->leadPhone->digits($phone),
            instagramHandle: $instagram,
            type: TherapistLeadType::fromFileLabel($raw->cell('type')),
            city: $city,
            region: $region,
            website: TherapistLeadWebsite::normalize($raw->cell('website')),
            followers: $this->followers($raw->cell('followers')),
            foundAt: $this->foundDate($raw->cell('found')),
            source: $source,
            notes: $notes,
            externalId: $this->limited($raw->cell('external_id'), self::EXTERNAL_ID_MAX_LENGTH),
            invalidReason: $invalidReason,
            warnings: $invalidReason === null ? $warnings : [],
            email: $email,
        );
    }

    /**
     * "1,234" -> 1234, "1.2k" -> 1200, "3M" -> 3000000. Anything else is null.
     */
    public function followers(?string $text): ?int
    {
        if ($text === null) {
            return null;
        }

        $compact = strtolower(str_replace([',', ' '], '', $text));

        if (preg_match('/^(\d+(?:\.\d+)?)([km]?)$/', $compact, $matches) !== 1) {
            return null;
        }

        $multiplier = match ($matches[2]) {
            'k' => 1000,
            'm' => 1000000,
            default => 1,
        };

        $value = (int) round((float) $matches[1] * $multiplier);

        return $value <= self::FOLLOWERS_MAX ? $value : null;
    }

    /**
     * An Excel serial date or a written date (2026-11-15, 15/11/2026, 15-11-2026, 15.11.2026,
     * 15 Nov 2026) as Y-m-d. Anything else is null.
     */
    public function foundDate(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        if (preg_match('/^\d{1,6}(\.\d+)?$/', $text) === 1) {
            $serial = (float) $text;

            if ($serial < 1 || $serial > 2958465) {
                return null;
            }

            try {
                return ExcelDate::excelToDateTimeObject($serial)->format('Y-m-d');
            } catch (Throwable) {
                return null;
            }
        }

        $datePart = preg_replace('/[ T]\d{1,2}:\d{2}(:\d{2})?$/', '', $text) ?? $text;

        foreach (['Y-m-d', 'Y-n-j', 'Y/m/d', 'Y/n/j', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'j-n-Y', 'd.m.Y', 'j.n.Y', 'j M Y', 'j F Y', 'M j, Y', 'F j, Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $datePart);

            if ($date !== false && $date->format($format) === $datePart) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /**
     * The name without "(MOF# ...)" parentheticals, and the registrations they held
     * ("MOF# 3133866"). A name that would be empty without them is kept as it was.
     *
     * @return array{0: ?string, 1: list<string>}
     */
    private function splitRegistration(?string $name): array
    {
        if ($name === null || preg_match_all(self::MOF_PATTERN, $name, $matches) < 1) {
            return [$name, []];
        }

        $stripped = trim((string) preg_replace('/ {2,}/', ' ', (string) preg_replace(self::MOF_PATTERN, '', $name)));

        if ($stripped === '') {
            return [$name, []];
        }

        $registrations = [];

        foreach ($matches[1] as $inner) {
            $registrations[] = preg_match('/\bMOF\s*#?\s*(\d+)/iu', $inner, $number) === 1
                ? 'MOF# '.$number[1]
                : trim($inner);
        }

        return [$stripped, $registrations];
    }

    /**
     * "ACHRAFIEH - SASSINE - SYOUFI ST." -> "Achrafieh".
     */
    private function cityFromAddress(?string $address): ?string
    {
        if ($address === null) {
            return null;
        }

        $first = trim((string) (preg_split('/\s+-\s+/u', $address)[0] ?? ''));

        return $first === '' ? null : mb_convert_case(mb_strtolower($first), MB_CASE_TITLE);
    }

    /**
     * Region for a known town, ignoring case and a trailing "(El)"-style article.
     */
    private function regionForCity(?string $city): ?string
    {
        if ($city === null) {
            return null;
        }

        $towns = (array) config('therapist_leads.import.town_regions', []);
        $key = mb_strtolower(trim($city));
        $region = $towns[$key] ?? $towns[trim((string) preg_replace('/\s*\([^()]*\)/u', '', $key))] ?? null;

        return is_string($region) && trim($region) !== '' ? $this->limited(trim($region), self::CITY_REGION_MAX_LENGTH) : null;
    }

    /**
     * @param  list<string|null>  $parts
     */
    private function notes(array $parts): ?string
    {
        $notes = implode("\n", array_values(array_filter($parts, static fn (?string $part): bool => $part !== null && $part !== '')));

        return $notes === '' ? null : mb_substr($notes, 0, self::NOTES_MAX_LENGTH);
    }

    private function phoneFromWhatsApp(?string $whatsapp): ?string
    {
        if ($whatsapp === null) {
            return null;
        }

        if (preg_match('~wa\.me/\+?(\d{7,15})~i', $whatsapp, $matches) === 1
            || preg_match('~whatsapp\.com/send/?\?(?:.*&)?phone=\+?(\d{7,15})~i', $whatsapp, $matches) === 1) {
            return '+'.$matches[1];
        }

        return preg_match('/^\+?[\d\s\-().]{7,20}$/', $whatsapp) === 1 ? $whatsapp : null;
    }

    private function limited(?string $text, int $maxLength): ?string
    {
        return $text === null ? null : mb_substr($text, 0, $maxLength);
    }
}
