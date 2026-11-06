<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Repositories\BookingSlugRepository;

/**
 * Rules for the booking link code (spec 5.1 and 5.3). A link is a random code like K7PQ-4X2M, never
 * derived from a name, so it cannot be guessed. Pure rules plus uniqueness lookups; the Actions own
 * the transaction and the writes.
 */
final class BookingSlugService
{
    /** Uppercase letters and digits with no lookalikes: no 0, O, 1, I or L. */
    public const string ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const int GROUP_LENGTH = 4;

    public const string FORMAT = '/^['.self::ALPHABET.']{4}-['.self::ALPHABET.']{4}$/';

    public function __construct(private readonly BookingSlugRepository $slugs) {}

    /**
     * A new unused code. Checked against live and retired links of every therapist, case insensitively.
     */
    public function generateCode(): string
    {
        do {
            $candidate = $this->randomGroup().'-'.$this->randomGroup();
        } while ($this->slugs->isTakenByAnother($candidate, null));

        return $candidate;
    }

    /** Whether a link is already in the code format (any case). */
    public function isCode(string $slug): bool
    {
        return preg_match(self::FORMAT, strtoupper($slug)) === 1;
    }

    private function randomGroup(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $group = '';

        for ($i = 0; $i < self::GROUP_LENGTH; $i++) {
            $group .= self::ALPHABET[random_int(0, $max)];
        }

        return $group;
    }
}
