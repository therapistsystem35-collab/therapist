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
 * Contact rules (a lead needs a phone or an Instagram handle):
 * - Phone empty: the WhatsApp column is used as the phone when it holds a wa.me or
 *   api.whatsapp.com link (or plain digits). The WhatsApp column is never stored otherwise.
 * - Phone present but not a usable number: with a valid Instagram handle the row is imported
 *   with Instagram only and a warning; without one the row is invalid.
 * - Instagram present but not a profile handle: with a valid phone the row is imported with
 *   the phone only and a warning; without one the row is invalid.
 *
 * Other fields never make a row invalid: an unusable website, followers, found date, type or
 * source is stored as empty. A region that mentions Instagram is a scraping artefact and is
 * stored as empty. The file's Status column is ignored (imported leads start Not contacted).
 */
final class TherapistLeadRowNormalizer
{
    public const string REASON_NAME_MISSING = 'Name is missing';

    public const string REASON_NAME_TOO_LONG = 'Name is longer than 255 characters';

    public const string REASON_NO_CONTACT = 'No phone number or Instagram handle';

    public const string REASON_PHONE_INVALID = 'Phone number is not valid';

    public const string REASON_INSTAGRAM_INVALID = 'Instagram handle is not valid';

    public const string WARNING_PHONE_DROPPED = 'Phone number is not valid and was left out';

    public const string WARNING_INSTAGRAM_DROPPED = 'Instagram handle is not valid and was left out';

    private const int NAME_MAX_LENGTH = 255;

    private const int CITY_REGION_MAX_LENGTH = 120;

    private const int EXTERNAL_ID_MAX_LENGTH = 64;

    private const int FOLLOWERS_MAX = 2147483647;

    public function __construct(
        private readonly TherapistLeadPhone $leadPhone,
    ) {}

    public function normalize(TherapistLeadImportRawRowData $raw): TherapistLeadImportRowData
    {
        $name = $raw->cell('name');
        $warnings = [];
        $invalidReason = null;

        $phoneText = $raw->cell('phone') ?? $this->phoneFromWhatsApp($raw->cell('whatsapp'));
        $phone = $this->leadPhone->toE164($phoneText);
        $instagramText = $raw->cell('instagram');
        $instagram = TherapistLeadInstagramHandle::normalize($instagramText);

        if ($name === null) {
            $invalidReason = self::REASON_NAME_MISSING;
        } elseif (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            $invalidReason = self::REASON_NAME_TOO_LONG;
        } elseif ($phone === null && $instagram === null) {
            $invalidReason = match (true) {
                $phoneText !== null => self::REASON_PHONE_INVALID,
                $instagramText !== null => self::REASON_INSTAGRAM_INVALID,
                default => self::REASON_NO_CONTACT,
            };
        } else {
            if ($phoneText !== null && $phone === null) {
                $warnings[] = self::WARNING_PHONE_DROPPED;
            }

            if ($instagramText !== null && $instagram === null) {
                $warnings[] = self::WARNING_INSTAGRAM_DROPPED;
            }
        }

        $region = $this->limited($raw->cell('region'), self::CITY_REGION_MAX_LENGTH);

        if ($region !== null && mb_stripos($region, 'instagram') !== false) {
            $region = null;
        }

        return new TherapistLeadImportRowData(
            rowNumber: $raw->rowNumber,
            name: $name,
            phone: $phone,
            phoneDigits: $phone === null ? null : $this->leadPhone->digits($phone),
            instagramHandle: $instagram,
            type: TherapistLeadType::fromFileLabel($raw->cell('type')),
            city: $this->limited($raw->cell('city'), self::CITY_REGION_MAX_LENGTH),
            region: $region,
            website: TherapistLeadWebsite::normalize($raw->cell('website')),
            followers: $this->followers($raw->cell('followers')),
            foundAt: $this->foundDate($raw->cell('found')),
            source: TherapistLeadSource::fromFileLabel($raw->cell('source')),
            notes: $raw->cell('notes'),
            externalId: $this->limited($raw->cell('external_id'), self::EXTERNAL_ID_MAX_LENGTH),
            invalidReason: $invalidReason,
            warnings: $invalidReason === null ? $warnings : [],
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
