<?php

declare(strict_types=1);

namespace App\Http\Controllers\Spa;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Host page of the React SPA under /next/{panel-path}/… (migration Phase 1.4–1.5).
 *
 * Role access is enforced by the same middleware as the Filament panel (see routes/web.php);
 * React Router renders the page from the URL. Data comes from /api/*.
 */
final class SpaController
{
    public const array PANELS = ['admin', 'physio', 'patient'];

    public function __invoke(Request $request): View
    {
        $panel = (string) $request->route()?->defaults['panel'];

        abort_unless(in_array($panel, self::PANELS, true), 404);
        abort_unless(self::previewAllowsUser($request), 404);

        return view('spa', [
            'panel' => $panel,
            'brandName' => $panel === 'patient' ? 'TheraLink · Patient Portal' : 'TheraLink',
            'spaConfig' => [
                'panel' => $panel,
                'basename' => '/next',
                'echo' => $this->echoConfig(),
                'rum' => $this->rumConfig(),
            ],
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
