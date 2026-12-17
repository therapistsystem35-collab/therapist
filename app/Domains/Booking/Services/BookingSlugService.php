<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Repositories\BookingSlugRepository;
use App\Domains\Users\Models\User;
use Closure;
use Illuminate\Support\Str;

/**
 * Rules for the public booking link (HUS-81, spec 5.3): the therapist's name in Latin letters, then random
 * digits, like rana-haddad-48213907. The digits make it impossible to guess; the name makes it readable.
 * A name with non-Latin letters (Arabic) or with too few letters gets a fixed Latin word instead.
 * Pure rules plus uniqueness lookups; the Actions own the transaction and the writes.
 */
final class BookingSlugService
{
    /** @var Closure(int): string */
    private readonly Closure $drawDigits;

    /**
     * @param  (Closure(int): string)|null  $drawDigits  digit source, swapped only by tests
     */
    public function __construct(private readonly BookingSlugRepository $slugs, ?Closure $drawDigits = null)
    {
        $this->drawDigits = $drawDigits ?? static function (int $count): string {
            $digits = '';

            for ($i = 0; $i < $count; $i++) {
                $digits .= (string) random_int(0, 9);
            }

            return $digits;
        };
    }

    /**
     * A new unused link for this therapist. Checked against live and retired links of every therapist,
     * case insensitively.
     */
    public function generateFor(User $therapist): string
    {
        $name = $this->namePart($therapist);

        do {
            $candidate = $name.'-'.($this->drawDigits)($this->digitCount());
        } while ($this->slugs->isTakenByAnother($candidate, null));

        return $candidate;
    }

    /** Whether a link is already in the name-and-digits format (any case). */
    public function isCurrentFormat(string $slug): bool
    {
        return preg_match('/^[a-z]+(?:-[a-z]+)*-[0-9]{'.$this->digitCount().'}$/', strtolower($slug)) === 1;
    }

    private function namePart(User $therapist): string
    {
        $fallback = (string) config('booking.link.fallback_name');
        $name = trim((string) $therapist->first_name.' '.(string) $therapist->last_name);

        // Any letter outside the Latin script: transliterating it would give a wrong or odd name.
        if (preg_match('/(?!\p{Latin})\p{L}/u', $name) === 1) {
            return $fallback;
        }

        $slug = Str::slug(str_replace(["'", '’'], '', Str::ascii($name)));
        $slug = trim((string) preg_replace(['/[0-9]+/', '/-{2,}/'], ['', '-'], $slug), '-');
        // booking_settings.slug and booking_slug_history.slug are 50 characters: name, hyphen, digits.
        $slug = $this->cutAtWord($slug, min((int) config('booking.link.name_max'), 49 - $this->digitCount()));

        return strlen(str_replace('-', '', $slug)) < 2 ? $fallback : $slug;
    }

    /** Cuts to the limit at the last whole word that fits, or hard when the first word is too long. */
    private function cutAtWord(string $slug, int $max): string
    {
        if (strlen($slug) <= $max) {
            return $slug;
        }

        $cut = substr($slug, 0, $max + 1);
        $lastHyphen = strrpos($cut, '-');

        return $lastHyphen !== false && $lastHyphen > 0 ? substr($cut, 0, $lastHyphen) : substr($slug, 0, $max);
    }

    private function digitCount(): int
    {
        return max(6, (int) config('booking.link.digits'));
    }
}
