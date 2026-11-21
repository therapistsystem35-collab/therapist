<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadContactData;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadEmailException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadInstagramException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadPhoneException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;

/**
 * Normalizes and checks the contact fields of a hand-entered lead (create and edit).
 */
final class TherapistLeadContactResolver
{
    public const string MESSAGE_CONTACT_REQUIRED = 'Enter a phone number, an Instagram handle or an email address.';

    public const string MESSAGE_PHONE_INVALID = 'Phone number must be in E.164 format.';

    public const string MESSAGE_INSTAGRAM_INVALID = 'Instagram handle is not valid.';

    public const string MESSAGE_EMAIL_INVALID = 'Email address is not valid.';

    public const string MESSAGE_WEBSITE_INVALID = 'Website must be a link starting with http:// or https://.';

    public function __construct(
        private readonly ITherapistLeadRepository $repository,
        private readonly TherapistLeadPhone $leadPhone,
    ) {}

    /**
     * @throws InvalidTherapistLeadDataException
     * @throws DuplicateTherapistLeadPhoneException
     * @throws DuplicateTherapistLeadInstagramException
     * @throws DuplicateTherapistLeadEmailException
     */
    public function resolve(?string $phone, ?string $instagramHandle, ?string $website, ?string $email = null, ?int $excludeLeadId = null): TherapistLeadContactData
    {
        $phoneText = trim((string) $phone);
        $instagramText = trim((string) $instagramHandle);
        $websiteText = trim((string) $website);
        $emailText = trim((string) $email);

        if ($phoneText === '' && $instagramText === '' && $emailText === '') {
            throw new InvalidTherapistLeadDataException(self::MESSAGE_CONTACT_REQUIRED);
        }

        $e164 = null;
        $digits = null;

        if ($phoneText !== '') {
            $e164 = $this->leadPhone->toE164($phoneText);

            if ($e164 === null) {
                throw new InvalidTherapistLeadDataException(self::MESSAGE_PHONE_INVALID);
            }

            $digits = $this->leadPhone->digits($e164);
        }

        $handle = null;

        if ($instagramText !== '') {
            $handle = TherapistLeadInstagramHandle::normalize($instagramText);

            if ($handle === null) {
                throw new InvalidTherapistLeadDataException(self::MESSAGE_INSTAGRAM_INVALID);
            }
        }

        $normalizedEmail = null;

        if ($emailText !== '') {
            $normalizedEmail = TherapistLeadEmail::normalize($emailText);

            if ($normalizedEmail === null) {
                throw new InvalidTherapistLeadDataException(self::MESSAGE_EMAIL_INVALID);
            }
        }

        $normalizedWebsite = null;

        if ($websiteText !== '') {
            $normalizedWebsite = TherapistLeadWebsite::normalize($websiteText);

            if ($normalizedWebsite === null) {
                throw new InvalidTherapistLeadDataException(self::MESSAGE_WEBSITE_INVALID);
            }
        }

        if ($digits !== null && $this->repository->existsByPhoneDigits($digits, $excludeLeadId)) {
            throw new DuplicateTherapistLeadPhoneException;
        }

        if ($handle !== null && $this->repository->existsByInstagramHandle($handle, $excludeLeadId)) {
            throw new DuplicateTherapistLeadInstagramException;
        }

        if ($normalizedEmail !== null && $this->repository->existsByEmail($normalizedEmail, $excludeLeadId)) {
            throw new DuplicateTherapistLeadEmailException;
        }

        return new TherapistLeadContactData($e164, $digits, $handle, $normalizedWebsite, $normalizedEmail);
    }
}
