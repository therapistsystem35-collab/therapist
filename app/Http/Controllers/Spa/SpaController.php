<?php

declare(strict_types=1);

namespace App\Http\Controllers\Spa;

use App\Core\Auth\Responses\LoginResponse;
use App\Core\Auth\Services\LoginAttemptService;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Host page of the React SPA.
 *
 * /next/{admin,physio} is the preview (REACT_PREVIEW). The patient panel is cut over: its Filament
 * GET routes render this same page with basename "" so /patient-dashboard is the React app.
 * /next/patient-dashboard redirects to that live URL.
 * Role access stays on the route middleware. Data comes from /api/*.
 */
final class SpaController
{
    public const array PANELS = ['admin', 'physio', 'patient'];

    public function __invoke(Request $request): View
    {
        $panel = (string) $request->route()?->defaults['panel'];
        $cutover = (bool) ($request->route()?->defaults['cutover'] ?? false);

        abort_unless(in_array($panel, self::PANELS, true), 404);

        if (! $cutover) {
            abort_unless(self::previewAllowsUser($request), 404);
        }

        return view('spa', [
            'panel' => $panel,
            'brandName' => $panel === 'patient' ? 'TheraLink · Patient Portal' : 'TheraLink',
            'spaConfig' => $this->spaConfig($panel, basename: $cutover ? '' : '/next'),
        ]);
    }

    /**
     * Point every patient-panel GET page at this controller. Report and export routes stay.
     * Runs after routing is registered (the panel routes load with Filament).
     */
    public static function cutOverPatientPanel(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            $name = (string) $route->getName();

            if (! str_starts_with($name, 'filament.patient.') || ! in_array('GET', $route->methods(), true)) {
                continue;
            }

            if (str_starts_with($name, 'filament.patient.report.') || str_starts_with($name, 'filament.patient.exports.')) {
                continue;
            }

            $route->setAction(array_merge($route->getAction(), [
                'uses' => self::class.'@__invoke',
                'controller' => self::class.'@__invoke',
            ]));
            $route->defaults('panel', 'patient');
            $route->defaults('cutover', true);
        }
    }

    /**
     * React login (migration page loop, X1). Public: guests must be able to open it even when
     * REACT_PREVIEW_EMAILS is set, otherwise those accounts could not sign in. An already-signed-in
     * user is sent to their panel, matching GET /login.
     */
    public function login(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user !== null && ! self::previewAllowsUser($request)) {
            abort(404);
        }

        if ($user instanceof User) {
            $path = LoginResponse::redirectPathForUser($user);

            if ($path !== null) {
                return redirect($path);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/next/login')->with('error', 'Your account does not have access to this application.');
        }

        return view('spa-auth', [
            'spaConfig' => $this->spaConfig(null, [
                'turnstileSiteKey' => (string) config('services.turnstile.site_key'),
                'login' => $this->loginBootstrap(),
            ]),
        ]);
    }

    /**
     * REACT_PREVIEW_EMAILS: when set, only those accounts may open /next (404 for everyone else, so the
     * preview stays invisible). Empty = every user who passes the panel's role middleware.
     */
    public static function previewAllowsUser(Request $request): bool
    {
        /** @var list<string> $emails */
        $emails = (array) config('theralink.react_preview_emails', []);

        if ($emails === []) {
            return true;
        }

        return in_array(strtolower((string) $request->user()?->email), $emails, true);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function spaConfig(?string $panel, array $extra = [], string $basename = '/next'): array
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
     * Public Echo/Reverb client options, same source as the Filament panels (config filament.broadcasting.echo).
     * Read at request time, so no VITE_REVERB_* build variables are needed.
     *
     * @return array<string, mixed>|null
     */
    private function echoConfig(): ?array
    {
        $echo = config('filament.broadcasting.echo');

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
