<?php

declare(strict_types=1);

namespace App\Http\Controllers\Spa;

use App\Core\Auth\Responses\LoginResponse;
use App\Core\Auth\Services\LoginAttemptService;
use App\Core\Render\Support\LocaleDirection;
use App\Core\Spa\DTO\SpaDocumentData;
use App\Core\Spa\PortalTheme;
use App\Core\Spa\SpaDocument;
use App\Core\Spa\SpaHost;
use App\Core\Support\EncryptedId;
use App\Domains\Booking\Presentation\BookingDocumentShell;
use App\Domains\PatientPortal\Enums\ActivationTokenStatus;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Subscriptions\Presenters\WhishReturnMessage;
use App\Domains\Users\Models\User;
use App\Support\Localization\PublicLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Host documents of the React SPA (SpaDocument, resources/js/documents/*.html).
 *
 * /{panel}-dashboard renders the app document. Report, export, and download routes stay
 * on their own controllers. Auth, booking, and public pages are the React app on their real URLs.
 * JSON clients keep the existing controllers. Role access stays on the route middleware.
 */
final class SpaController
{
    public const array PANELS = ['admin', 'physio', 'patient'];

    private const string MAIN_ENTRY = 'resources/js/spa/main.tsx';

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $panel = (string) $request->route()?->defaults['panel'];

        abort_unless(in_array($panel, self::PANELS, true), 404);

        $redirect = $this->cutoverLegacyRedirect($request);

        if ($redirect !== null) {
            return $redirect;
        }

        return SpaDocument::make(SpaHost::App, new SpaDocumentData(
            lang: str_replace('_', '-', app()->getLocale()),
            dir: LocaleDirection::for(app()->getLocale()),
            portal: $panel,
            theme: PortalTheme::for($panel, $request->user()),
            title: $panel === 'patient' ? 'TheraLink · Patient Portal' : 'TheraLink',
            bodyClass: null,
            viteEntries: ["resources/js/spa/styles/{$panel}.css", self::MAIN_ENTRY],
            favicon: 'panel',
            spa: $this->spaConfig($panel, [
                'locale' => app()->getLocale(),
                'dir' => LocaleDirection::for(app()->getLocale()),
            ]),
            document: ['favicons' => PortalTheme::favicons($panel)],
            preloadImages: [PortalTheme::versionedAsset('Images/Logo-dashboards.svg')],
        ));
    }

    /**
     * Rewrites a few legacy bookmarks on the live route: a raw integer id becomes an EncryptedId,
     * and a Whish return flash is kept for the API call.
     */
    private function cutoverLegacyRedirect(Request $request): ?RedirectResponse
    {
        $path = trim($request->path(), '/');

        if ($path === 'physio-dashboard/subscription') {
            $flash = $request->session()->get('whish_flash');

            if (is_array($flash)) {
                $request->session()->put(WhishReturnMessage::SESSION_KEY, $flash);
            }
        }

        if ($path === 'admin-dashboard/whish-pay') {
            $flash = $request->session()->get('whish_flash');

            if (is_array($flash)) {
                $request->session()->put('whish_admin_flash', $flash);
                $externalId = trim((string) ($flash['external_id'] ?? ''));

                if ($externalId !== '' && (string) $request->query('external_id', '') !== $externalId) {
                    return redirect('/admin-dashboard/whish-pay?external_id='.rawurlencode($externalId));
                }
            }
        }

        $queryRewrites = [
            'physio-dashboard/exercises/details' => ['exercise', 'exercise'],
            'admin-dashboard/exercise-details' => ['exercise_id', 'exercise'],
            'admin-dashboard/plan-details' => ['plan_id', 'plan_id'],
            'admin-dashboard/blog-posts/create' => ['translation_of', 'translation_of'],
        ];

        if (isset($queryRewrites[$path])) {
            [$from, $to] = $queryRewrites[$path];
            $redirect = $this->redirectRawIdQuery($request, $from, $to, '/'.$path);

            if ($redirect !== null) {
                return $redirect;
            }
        }

        if (preg_match('#^admin-dashboard/blog-posts/(\d+)/edit$#', $path, $match) === 1) {
            return redirect('/admin-dashboard/blog-posts/'.rawurlencode(EncryptedId::encode((int) $match[1])).'/edit');
        }

        if (preg_match('#^admin-dashboard/blog-categories/(\d+)/edit$#', $path, $match) === 1) {
            return redirect('/admin-dashboard/blog-categories/'.rawurlencode(EncryptedId::encode((int) $match[1])).'/edit');
        }

        return null;
    }

    private function redirectRawIdQuery(Request $request, string $from, string $to, string $path): ?RedirectResponse
    {
        $raw = trim((string) $request->query($from, ''));

        if ($raw === '' || ! ctype_digit($raw) || (int) $raw <= 0) {
            return null;
        }

        return redirect($path.'?'.$to.'='.rawurlencode(EncryptedId::encode((int) $raw)));
    }

    /**
     * React login. A guest gets the auth host. An already-signed-in user is sent to their panel,
     * matching GET /login.
     */
    public function login(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            $path = LoginResponse::redirectPathForUser($user);

            if ($path !== null) {
                return redirect($path);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->with('error', 'Your account does not have access to this application.');
        }

        return $this->authDocument($request, $this->spaConfig(null, [
            ...$this->turnstileSpaConfig(loginForm: true),
            'maintenanceNotice' => $this->maintenanceNotice(),
            'login' => $this->loginBootstrap(),
        ]));
    }

    /** Guest auth screens (X1). A signed-in user goes to their panel, like Laravel's guest middleware. */
    public function guestAuth(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            $path = LoginResponse::redirectPathForUser($user);

            if ($path !== null) {
                return redirect($path);
            }
        }

        return $this->authView($request, [
            'email' => is_string($request->query('email')) ? $request->query('email') : null,
            'token' => $request->route('token'),
        ]);
    }

    /** Confirm password and verify email. The route already requires auth. */
    public function signedInAuth(Request $request): Response
    {
        return $this->authView($request);
    }

    public function activate(string $token, AccountActivationService $activation): Response
    {
        $status = $activation->inspectToken($token);

        abort_if($status === ActivationTokenStatus::Invalid, 404);

        return $this->authView(request(), [
            'token' => $token,
            'activate' => match ($status) {
                ActivationTokenStatus::Valid => 'valid',
                ActivationTokenStatus::Expired => 'expired',
                ActivationTokenStatus::Consumed => 'consumed',
                ActivationTokenStatus::Invalid => 'invalid',
            },
        ]);
    }

    /**
     * Public booking and manage pages. `$payload` is the screen's BookingScreenData, embedded so the
     * first paint needs no request; later steps are the same URLs with Accept: application/json.
     *
     * @param  array<string, mixed>  $payload
     */
    public function booking(array $payload = []): Response
    {
        $locale = app()->getLocale();
        $direction = PublicLocale::direction($locale);

        return SpaDocument::make(SpaHost::Booking, new SpaDocumentData(
            lang: $locale,
            dir: $direction,
            portal: 'booking',
            theme: null,
            title: __('booking.meta_title'),
            bodyClass: null,
            viteEntries: ['resources/js/spa/styles/booking.css', self::MAIN_ENTRY],
            favicon: 'site',
            spa: $this->spaConfig(null, [
                ...$this->turnstileSpaConfig(),
                'locale' => $locale,
                'dir' => $direction,
                ...($payload !== [] ? ['booking' => $payload] : []),
            ]),
            // The fonts the first paint needs, and a static band and card so it matches the final layout.
            preloadFonts: [
                asset('fonts/manrope/manrope-latin-wght-normal.woff2'),
                ...($locale === 'ar' ? [
                    asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-arabic-400-normal.woff2'),
                    asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-arabic-700-normal.woff2'),
                ] : []),
            ],
            rootHtml: BookingDocumentShell::html($locale, $direction),
        ));
    }

    /** Appointment map and contact pages (X4). The page data is GET /map|contact/{code} as JSON. */
    public function appointmentLink(): Response
    {
        return $this->publicDocument(
            'TheraLink',
            $this->spaConfig(null),
            bodyClass: 'flex flex-col font-sans text-base leading-relaxed text-tl-text antialiased',
        );
    }

    /**
     * Exercise share (X5) of a known token; ExerciseShareController answers an unknown one with 404.
     * The page data is the same URL with Accept: application/json.
     */
    public function exerciseShare(): Response
    {
        return $this->publicDocument((string) config('app.name', 'TheraLink'), $this->spaConfig(null, [
            'appName' => (string) config('app.name', 'TheraLink'),
        ]));
    }

    /**
     * @param  array<string, mixed>  $spa
     */
    private function publicDocument(string $title, array $spa, ?string $bodyClass = null): Response
    {
        return SpaDocument::make(SpaHost::Public, new SpaDocumentData(
            lang: 'en',
            dir: 'ltr',
            portal: 'public',
            theme: null,
            title: $title,
            bodyClass: $bodyClass,
            viteEntries: ['resources/js/spa/styles/public.css', self::MAIN_ENTRY],
            favicon: 'site',
            spa: $spa,
        ));
    }

    /**
     * Login and the other auth screens. Turnstile allows localhost and rejects 127.0.0.1,
     * so boot.ts moves a 127.0.0.1 visit to localhost when the app runs on localhost.
     *
     * @param  array<string, mixed>  $spa
     */
    private function authDocument(Request $request, array $spa): Response
    {
        $locale = PublicLocale::fromCookie($request);
        $dir = LocaleDirection::for($locale);
        $spa = [...$spa, 'locale' => $locale, 'dir' => $dir];

        return SpaDocument::make(SpaHost::Auth, new SpaDocumentData(
            lang: $locale,
            dir: $dir,
            portal: 'auth',
            theme: null,
            title: 'Login | TheraLink',
            bodyClass: null,
            viteEntries: ['resources/js/spa/styles/auth.css', self::MAIN_ENTRY],
            favicon: 'site',
            spa: $spa,
            document: ['loopbackRedirect' => parse_url((string) config('app.url'), PHP_URL_HOST) === 'localhost'],
        ));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function spaConfig(?string $panel, array $extra = [], string $basename = ''): array
    {
        return array_merge([
            'panel' => $panel,
            'basename' => $basename,
            'echo' => $this->echoConfig(),
            'rum' => $this->rumConfig(),
            // The languages a user may pick (PublicLocale::supported()): the physio language menu lists them.
            'locales' => PublicLocale::supported(),
        ], $extra);
    }

    /**
     * The session flash and lockout state the React login page starts from.
     *
     * @return array{email: string, error: ?string, status: ?string, lockout: ?array{blocked: bool, seconds_remaining: int, message: string}}
     */
    private function loginBootstrap(): array
    {
        $loginLockout = session('login_lockout');
        $email = old('email', '');
        $email = is_string($email) ? $email : '';

        if (! is_array($loginLockout) && $email !== '') {
            $loginLockout = LoginAttemptService::flashDataForStatus(LoginAttemptService::isLocked($email));
        }

        $error = session('error');
        $status = session('status');

        return [
            'email' => $email,
            'error' => is_string($error) ? $error : null,
            'status' => is_string($status) ? $status : null,
            'lockout' => is_array($loginLockout) ? [
                'blocked' => (bool) ($loginLockout['blocked'] ?? false),
                'seconds_remaining' => max(0, (int) ($loginLockout['seconds_remaining'] ?? 0)),
                'message' => (string) ($loginLockout['message'] ?? ''),
            ] : null,
        ];
    }

    /**
     * Flash and old input the other auth screens read while rendering.
     *
     * @param  array<string, mixed>  $extra
     */
    private function authView(Request $request, array $extra = []): Response
    {
        $errors = session('errors');
        $old = $request->session()->getOldInput();

        return $this->authDocument($request, $this->spaConfig(null, [
            ...$this->turnstileSpaConfig(),
            'auth' => array_merge([
                'status' => is_string(session('status')) ? session('status') : null,
                'error' => is_string(session('error')) ? session('error') : null,
                'errors' => is_object($errors) && method_exists($errors, 'getMessages') ? $errors->getMessages() : [],
                'old' => is_array($old) ? array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $old) : [],
            ], $extra),
        ]));
    }

    /** The notice the login page shows while maintenance mode blocks sign-in; null when it is off. */
    private function maintenanceNotice(): ?string
    {
        $maintenance = app(MaintenanceModeService::class);

        return $maintenance->isOn() ? $maintenance->blockedMessage() : null;
    }

    /**
     * @return array{turnstileEnabled: bool, turnstileSiteKey: string}
     */
    private function turnstileSpaConfig(bool $loginForm = false): array
    {
        $enabled = (bool) config('services.turnstile.enabled')
            && (! $loginForm || app(AdminSettingService::class)->isLoginTurnstileEnabled());

        return [
            'turnstileEnabled' => $enabled,
            'turnstileSiteKey' => $enabled ? (string) config('services.turnstile.site_key') : '',
        ];
    }

    /**
     * Public Echo/Reverb client options (config broadcasting.echo).
     * Read at request time, so no VITE_REVERB_* build variables are needed.
     *
     * @return array<string, mixed>|null
     */
    private function echoConfig(): ?array
    {
        $echo = config('broadcasting.echo');

        if (! is_array($echo) || blank($echo['key'] ?? null)) {
            return null;
        }

        return $echo;
    }

    /**
     * Web-vitals beacon config. The shell loads public/js/web-vitals-rum.js (lib/rum.ts) and
     * re-arms it on each React route change.
     *
     * @return array{enabled: bool, endpoint: string, script: string, sample_rate: float}
     */
    private function rumConfig(): array
    {
        $path = public_path('js/web-vitals-rum.js');
        $version = is_file($path) ? (string) filemtime($path) : (string) time();

        return [
            'enabled' => (bool) config('theralink.rum.enabled', true),
            'endpoint' => url('/rum/web-vitals'),
            'script' => asset('js/web-vitals-rum.js').'?v='.$version,
            'sample_rate' => (float) config('theralink.rum.sample_rate', 1.0),
        ];
    }
}
