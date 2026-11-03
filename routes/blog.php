<?php

use App\Core\Auth\Middleware\EnsureUserIsAdmin;
use App\Http\Controllers\PublicSite\BlogController;
use App\Http\Controllers\PublicSite\BlogMediaController;
use App\Http\Controllers\PublicSite\BlogPreviewController;
use App\Http\Controllers\PublicSite\BlogSeoController;
use App\Http\Middleware\RedirectArabicBlog;
use App\Http\Middleware\ResolvePublicLocale;
use App\Http\Middleware\SetPublicLocale;
use Illuminate\Support\Facades\Route;

/*
| Blog, sitemap, llms.txt and blog media (Track C of 8-react-only-frontend-plan.md). Loaded from
| bootstrap/app.php inside the `web` middleware group, like routes/web.php.
*/

Route::middleware(['web', ResolvePublicLocale::class])->group(function (): void {
    Route::any('blog', fn (): never => throw new LogicException('ResolvePublicLocale should have redirected.'));
    Route::any('blog/{slug}', fn (): never => throw new LogicException('ResolvePublicLocale should have redirected.'));
});

Route::middleware('web')->group(function (): void {
    Route::get('/sitemap.xml', [BlogSeoController::class, 'sitemap'])->name('sitemap');
    Route::get('/llms.txt', [BlogSeoController::class, 'llms'])->name('llms');
    Route::get('/media/blog/{postUuid}/{imageUuid}/{variant}.webp', BlogMediaController::class)
        ->where([
            'postUuid' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-5][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}',
            'imageUuid' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-5][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}',
            'variant' => 'hero|card',
        ])
        ->name('blog.media');

    Route::prefix('{locale}')
        ->where(['locale' => 'en|ar'])
        ->middleware([RedirectArabicBlog::class, SetPublicLocale::class])
        ->group(function (): void {
            Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
            // Before blog.show, which would take "feed" as a slug.
            Route::get('/blog/feed', [BlogSeoController::class, 'feed'])->name('blog.feed');
            Route::get('/blog/category/{slug}', [BlogController::class, 'category'])->name('blog.category');
            Route::get('/blog/{slug}', [BlogController::class, 'article'])->name('blog.show');
        });

    Route::get('/blog-preview/{post}', BlogPreviewController::class)
        ->middleware(['signed', 'auth', EnsureUserIsAdmin::class])
        ->whereUuid('post')
        ->name('blog.preview');

    Route::get('/blog-preview/{post}/open', [BlogPreviewController::class, 'open'])
        ->middleware(['auth', EnsureUserIsAdmin::class])
        ->whereUuid('post')
        ->name('blog.preview.open');
});
