<?php

declare(strict_types=1);

namespace App\Core\ErrorPages;

use App\Core\Auth\Responses\LoginResponse;
use App\Domains\Users\Models\User;
use App\Support\Localization\PublicLocale;
use Illuminate\Http\Request;

/**
 * Everything errors.404 shows, precomputed so the page never calls auth() or the database. toProps() is its props
 * (resources/js/site/errors/notFound/schema.ts); the labels are the page's own copy (lang/{en,ar}/errors.php).
 *
 * The page links to exactly one internal page: a signed-in user's home (LoginResponse::redirectPathForUser,
 * which already sends a locked-out therapist to the subscription page), or the public home (locale-aware) for the guest version.
 * Guests, requests without a started session, and trashed, inactive or panel-less users get the guest version.
 * Only a supported locale segment is read from the path; the page never echoes the address.
 *
 * resolve() never throws: any failure, including no session, auth or database, yields the guest
 * version. The page is shown because something already went wrong, so it must not fail again.
 */
final readonly class NotFoundPageContext
{
    public function __construct(
        public bool $isGuest,
        public string $homeUrl,
        public int $stretchSeconds,
    ) {}

    /**
     * Props of the React page `errors.404`.
     *
     * @return array<string, mixed>
     */
    public function toProps(): array
    {
        return [
            'code' => '404',
            'appName' => (string) config('app.name', 'TheraLink'),
            'isGuest' => $this->isGuest,
            'homeUrl' => $this->homeUrl,
            'stretchSeconds' => $this->stretchSeconds,
            'game' => [
                'displacedCount' => max(1, min(8, (int) config('not_found_page.game_displaced_count', 6))),
                'snapDistance' => max(1, (int) config('not_found_page.game_snap_distance', 9)),
                'keyStep' => max(1, (int) config('not_found_page.game_key_step', 4)),
                'idleHintSeconds' => max(1, (int) config('not_found_page.game_idle_hint_seconds', 4)),
            ],
        ];
    }

    public static function resolve(?Request $request): self
    {
        $stretchSeconds = self::safely(self::stretchSeconds(...), 20);

        try {
            // Sign-in is session based. No started session (an unknown POST, which skips the web
            // group, or a render outside any request) means guest, whatever the guard holds.
            if ($request === null || ! $request->hasSession() || ! $request->session()->isStarted()) {
                return self::guest($stretchSeconds, $request);
            }

            $user = $request->user();

            if (! $user instanceof User || $user->trashed()) {
                return self::guest($stretchSeconds, $request);
            }

            $homePath = LoginResponse::redirectPathForUser($user);

            if ($homePath === null) {
                return self::guest($stretchSeconds, $request);
            }

            return new self(
                isGuest: false,
                homeUrl: url($homePath),
                stretchSeconds: $stretchSeconds,
            );
        } catch (\Throwable) {
            return self::guest($stretchSeconds, $request);
        }
    }

    public static function guest(int $stretchSeconds = 20, ?Request $request = null): self
    {
        return new self(
            isGuest: true,
            homeUrl: self::safely(static fn (): string => self::publicHomeUrl($request), '/'),
            stretchSeconds: $stretchSeconds,
        );
    }

    /** The locale home when the path starts with a supported locale segment, else the site root. */
    private static function publicHomeUrl(?Request $request): string
    {
        $segment = $request?->segment(1);

        if (is_string($segment) && in_array($segment, PublicLocale::SUPPORTED, true)) {
            return route('public.home', ['locale' => $segment]);
        }

        return url('/');
    }

    private static function stretchSeconds(): int
    {
        return max(5, min(120, (int) config('not_found_page.stretch_seconds', 20)));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @param  T  $fallback
     * @return T
     */
    private static function safely(callable $callback, mixed $fallback): mixed
    {
        try {
            return $callback();
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
