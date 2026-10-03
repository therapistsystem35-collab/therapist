<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Interface\IBookingSlugRepository;
use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Slug rules from spec 5.1 and 5.3. Pure rules plus uniqueness lookups; the
 * Actions own the transaction and the writes.
 */
final class BookingSlugService
{
    public const int MIN_LENGTH = 3;

    public const int MAX_LENGTH = 50;

    /** @var list<string> */
    public const array RESERVED = [
        'admin', 'api', 'book', 'booking', 'login', 'register', 'dashboard',
        'physio', 'patient', 'home', 'about', 'contact', 'policies', 'en', 'ar',
    ];

    public function __construct(private readonly IBookingSlugRepository $slugs) {}

    /**
     * Slug for a therapist's first save: from the name, or a random fallback when
     * the name is Arabic, too short, reserved, or every numbered variant is taken.
     */
    public function generateFor(User $therapist): string
    {
        $name = trim($therapist->fullName());

        if ($name !== '' && ! preg_match('/\p{Arabic}/u', $name)) {
            $base = Str::limit(Str::slug($name), self::MAX_LENGTH - 3, '');
            $base = trim($base, '-');

            if (strlen($base) >= self::MIN_LENGTH && ! $this->isReserved($base)) {
                foreach ([$base, ...array_map(fn (int $n): string => $base.'-'.$n, range(2, 9))] as $candidate) {
                    if (! $this->slugs->isTakenByAnother($candidate, $therapist->id)) {
                        return $candidate;
                    }
                }
            }
        }

        return $this->randomFallback();
    }

    /**
     * A new random link: "therapist-" plus 6 lowercase letters or digits.
     */
    public function randomFallback(): string
    {
        do {
            $candidate = 'therapist-'.Str::lower(Str::random(6));
        } while ($this->slugs->isTakenByAnother($candidate, null));

        return $candidate;
    }

    public function isReserved(string $slug): bool
    {
        return in_array($slug, self::RESERVED, true);
    }

    public function isValidFormat(string $slug): bool
    {
        $length = strlen($slug);

        return $length >= self::MIN_LENGTH
            && $length <= self::MAX_LENGTH
            && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1;
    }

    /**
     * Full check for a slug the therapist typed. Throws a ValidationException on
     * the `slug` key with a message that says what to do next.
     */
    public function assertUsable(string $slug, int $therapistId, ?string $currentSlug): void
    {
        if (! $this->isValidFormat($slug)) {
            throw ValidationException::withMessages([
                'slug' => 'Use 3 to 50 lowercase letters, digits or hyphens, with no hyphen at the start or end.',
            ]);
        }

        if ($slug === $currentSlug) {
            throw ValidationException::withMessages([
                'slug' => 'That is already your link. Type a different ending to change it.',
            ]);
        }

        if ($this->isReserved($slug)) {
            throw ValidationException::withMessages([
                'slug' => 'That word is reserved. Please choose a different link ending.',
            ]);
        }

        if ($this->slugs->isTakenByAnother($slug, $therapistId)) {
            throw ValidationException::withMessages([
                'slug' => 'That link is already taken. Please choose a different ending.',
            ]);
        }

        $own = $this->slugs->findHistory($slug);

        if ($own !== null && $own->therapist_id === $therapistId && ! $own->redirects()) {
            throw ValidationException::withMessages([
                'slug' => 'That link was retired by a reset and cannot be used again. Please choose a different ending.',
            ]);
        }
    }

    /**
     * Own retired redirect slug being reclaimed, if any.
     */
    public function reclaimableHistory(string $slug, int $therapistId): ?BookingSlugHistory
    {
        $entry = $this->slugs->findHistory($slug);

        return $entry !== null && $entry->therapist_id === $therapistId && $entry->redirects()
            ? $entry
            : null;
    }
}
