<?php

declare(strict_types=1);

namespace App\Http\Controllers\Spa;

use App\Core\Auth\Responses\LoginResponse;
use App\Core\Auth\Services\LoginAttemptService;
use App\Core\Spa\DTO\SpaDocumentData;
use App\Core\Spa\PortalTheme;
use App\Core\Spa\SpaDocument;
use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Actions\ShowSharedExerciseAction;
use App\Domains\PatientPortal\Enums\ActivationTokenStatus;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Users\Models\User;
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

        // BookAppointment::mount() aborted when the flag was off. The cutover replaced that page
        // action, so the same refusal has to happen here or /patient-dashboard/book-appointment
        // renders the shell while booking is disabled.
        if ($request->routeIs('patient.pages.book-appointment') && ! (bool) config('booking.enabled')) {
            abort(404);
        }

        $redirect = $this->cutoverLegacyRedirect($request);

        if ($redirect !== null) {
            return $redirect;
        }

        return SpaDocument::make('app', new SpaDocumentData(
            lang: str_replace('_', '-', app()->getLocale()),
            dir: 'ltr',
            portal: $panel,
            theme: PortalTheme::for($panel, $request->user()),
            title: $panel === 'patient' ? 'TheraLink · Patient Portal' : 'TheraLink',
            bodyClass: null,
            viteEntries: ["resources/js/spa/styles/{$panel}.css", self::MAIN_ENTRY],
            favicon: 'panel',
            spa: $this->spaConfig($panel),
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

        return $this->authDocument($this->spaConfig(null, [
            ...$this->turnstileSpaConfig(),
            'login' => $this->loginBootstrap(),
        ]));
    }

    /** Guest auth screens (X1). A signed-in user goes to their panel, matching the Blade guest routes. */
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
        $direction = $locale === 'ar' ? 'rtl' : 'ltr';

        return SpaDocument::make('booking', new SpaDocumentData(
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
     * Exercise share (X5). An unknown token is the same 404 page as GET /e/{token}.
     * A valid token's page data is that URL with Accept: application/json.
     */
    public function exerciseShare(string $token, ShowSharedExerciseAction $action): Response
    {
        if ($action->execute($token) === null) {
            return $this->errorDocument(404);
        }

        return $this->publicDocument((string) config('app.name', 'TheraLink'), $this->spaConfig(null, [
            'appName' => (string) config('app.name', 'TheraLink'),
        ]));
    }

    /** HTTP error screens (X6). The real error responses stay the Blade views. */
    public function errorPage(): Response
    {
        return $this->errorDocument();
    }

    private function errorDocument(int $status = 200): Response
    {
        $user = Auth::user();

        return $this->publicDocument((string) config('app.name', 'TheraLink'), $this->spaConfig(null, [
            'appName' => (string) config('app.name', 'TheraLink'),
            'error' => [
                'authenticated' => $user instanceof User,
                'homePath' => $user instanceof User ? LoginResponse::redirectPathForUser($user) : null,
                'logoutUrl' => route('logout'),
            ],
        ]), status: $status);
    }

    /**
     * @param  array<string, mixed>  $spa
     */
    private function publicDocument(string $title, array $spa, ?string $bodyClass = null, int $status = 200): Response
    {
        return SpaDocument::make('public', new SpaDocumentData(
            lang: 'en',
            dir: 'ltr',
            portal: 'public',
            theme: null,
            title: $title,
            bodyClass: $bodyClass,
            viteEntries: ['resources/js/spa/styles/public.css', self::MAIN_ENTRY],
            favicon: 'site',
            spa: $spa,
        ), $status);
    }

    /**
     * Login and the other auth screens. Turnstile allows localhost and rejects 127.0.0.1,
     * so boot.ts moves a 127.0.0.1 visit to localhost when the app runs on localhost.
     *
     * @param  array<string, mixed>  $spa
     */
    private function authDocument(array $spa): Response
    {
        return SpaDocument::make('auth', new SpaDocumentData(
            lang: 'en',
            dir: null,
            portal: 'auth',
            theme: null,
            title: 'Login — TheraLink',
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
        ], $extra);
    }

    /**
     * Same flash and lockout the Blade login reads while rendering.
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

        return $this->authDocument($this->spaConfig(null, [
            ...$this->turnstileSpaConfig(),
            'auth' => array_merge([
                'status' => is_string(session('status')) ? session('status') : null,
                'error' => is_string(session('error')) ? session('error') : null,
                'errors' => is_object($errors) && method_exists($errors, 'getMessages') ? $errors->getMessages() : [],
                'old' => is_array($old) ? array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $old) : [],
            ], $extra),
        ]));
    }

    /**
     * @return array{turnstileEnabled: bool, turnstileSiteKey: string}
     */
    private function turnstileSpaConfig(): array
    {
        $enabled = (bool) config('services.turnstile.enabled');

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
     * Same beacon config as filament/shared/web-vitals-rum.blade.php. The shell loads the script
     * (lib/rum.ts) and re-arms it on each React route change.
     *
     * @return array{enabled: bool, endpoint: string, script: string, sample_rate: float}
     */
    private function rumConfig(): array
    {
        $path = public_path('js/filament/web-vitals-rum.js');
        $version = is_file($path) ? (string) filemtime($path) : (string) time();

        return [
            'enabled' => (bool) config('theralink.rum.enabled', true),
            'endpoint' => url('/rum/web-vitals'),
            'script' => asset('js/filament/web-vitals-rum.js').'?v='.$version,
            'sample_rate' => (float) config('theralink.rum.sample_rate', 1.0),
        ];
    }
}
