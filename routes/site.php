<?php

use App\Http\Controllers\PublicSite\ContactController;
use App\Http\Controllers\PublicSite\HomeController;
use App\Http\Controllers\PublicSite\MarketingPageController;
use App\Http\Controllers\PublicSite\WaitingListController;
use App\Http\Middleware\ProtectContactForm;
use App\Http\Middleware\RedirectArabicBlog;
use App\Http\Middleware\ResolvePublicLocale;
use App\Http\Middleware\SetPublicLocale;
use Illuminate\Support\Facades\Route;

/*
| Marketing site (Track B of 8-react-only-frontend-plan.md). Loaded from bootstrap/app.php inside
| the `web` middleware group, like routes/web.php.
*/

Route::middleware(['web', ResolvePublicLocale::class])->group(function (): void {
    Route::any('/', fn (): never => throw new LogicException('ResolvePublicLocale should have redirected.'));
    Route::any('home', fn (): never => throw new LogicException('ResolvePublicLocale should have redirected.'));
    Route::any('about', fn (): never => throw new LogicException('ResolvePublicLocale should have redirected.'));
    Route::any('contact', fn (): never => throw new LogicException('ResolvePublicLocale should have redirected.'));
    Route::any('policies', fn (): never => throw new LogicException('ResolvePublicLocale should have redirected.'));
});

Route::middleware('web')->group(function (): void {
    Route::prefix('{locale}')
        ->where(['locale' => 'en|ar'])
        ->middleware([RedirectArabicBlog::class, SetPublicLocale::class])
        ->group(function (): void {
            Route::get('/home', HomeController::class)->name('public.home');
            Route::get('/about', [MarketingPageController::class, 'about'])->name('about');
            Route::get('/policies', [MarketingPageController::class, 'policies'])->name('policies');
            Route::get('/contact', [ContactController::class, 'show'])->name('contact.show');
            Route::post('/contact', [ContactController::class, 'store'])
                ->middleware([ProtectContactForm::class, 'throttle:contact'])
                ->name('contact.store');
        });

    Route::post('/waiting-list', [WaitingListController::class, 'store'])
        ->middleware('throttle:waiting-list')
        ->name('waiting-list.store');
    Route::get('/waiting-list/phone-countries', [HomeController::class, 'phoneCountries'])
        ->name('waiting-list.phone-countries');
});
