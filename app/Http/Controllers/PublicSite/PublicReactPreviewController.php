<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Support\Localization\PublicLocale;
use Illuminate\Contracts\View\View;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\App;

/**
 * Batch J1 — shadow host for public React preview (Blade still production).
 */
final class PublicReactPreviewController extends Controller
{
    /** @var list<string> */
    public const PAGES = ['home', 'about', 'policies', 'contact'];

    public function __invoke(string $locale, ?string $page = null): View
    {
        $locale = PublicLocale::normalize($locale);
        $page = $page ?: 'home';
        if (! in_array($page, self::PAGES, true)) {
            abort(404);
        }

        App::setLocale($locale);
        $direction = $locale === 'ar' ? 'rtl' : 'ltr';

        view()->share([
            'locale' => $locale,
            'direction' => $direction,
        ]);

        return view('public-spa', [
            'locale' => $locale,
            'direction' => $direction,
            'page' => $page,
            'stylesheets' => self::stylesheetsFor($page),
            'boot' => [
                'locale' => $locale,
                'direction' => $direction,
                'page' => $page,
                'preview' => true,
            ],
        ]);
    }

    /**
     * Same sheets as classic Blade pages — design-locked (no react-theme).
     *
     * @return list<string> paths relative to public/
     */
    public static function stylesheetsFor(string $page): array
    {
        $shared = ['css/filament/public/home.css'];

        return match ($page) {
            'home' => [
                ...$shared,
                'css/public-home.css',
                'css/filament/public/waiting-list.css',
            ],
            'about' => [...$shared, 'css/filament/public/about.css'],
            'policies' => [...$shared, 'css/filament/public/policies.css'],
            'contact' => [
                ...$shared,
                'css/filament/public/contact.css',
                'css/public/contact-phone-picker.css',
            ],
            default => $shared,
        };
    }
}
