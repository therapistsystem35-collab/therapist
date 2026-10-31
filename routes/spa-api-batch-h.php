<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Batch H SPA JSON — isolated from spa-api.php to avoid parallel Batch G edits
|--------------------------------------------------------------------------
*/

use App\Core\Auth\Middleware\EnsureUserIsAdmin;
use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Http\Controllers\Api\Admin\AdminAnalyticsController;
use App\Http\Controllers\Api\Physio\PhysioAnalyticsController;
use App\Http\Controllers\Api\Physio\PhysioExportsController;
use App\Http\Controllers\Api\Physio\PhysioIncomeStatementController;
use App\Domains\Exports\Enums\PhysioExportType;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->middleware(['auth', 'throttle:api'])->group(function (): void {
    Route::middleware([EnsureUserIsPhysioTherapist::class])
        ->prefix('physio')
        ->group(function (): void {
            Route::get('/analytics/summary', [PhysioAnalyticsController::class, 'summary'])
                ->name('api.physio.analytics.summary');
            Route::get('/analytics/charts', [PhysioAnalyticsController::class, 'charts'])
                ->name('api.physio.analytics.charts');
            Route::get('/income-statement', PhysioIncomeStatementController::class)
                ->name('api.physio.income-statement');

            Route::post('/exports/{type}', [PhysioExportsController::class, 'store'])
                ->whereIn('type', array_column(PhysioExportType::cases(), 'value'))
                ->name('api.physio.exports.store');
            Route::get('/exports/{export}/download', [PhysioExportsController::class, 'download'])
                ->name('api.physio.exports.download');
        });

    Route::middleware([EnsureUserIsAdmin::class])
        ->prefix('admin')
        ->group(function (): void {
            Route::get('/analytics/options', [AdminAnalyticsController::class, 'options'])
                ->name('api.admin.analytics.options');
            Route::get('/analytics/sections/{section}', [AdminAnalyticsController::class, 'section'])
                ->name('api.admin.analytics.section');
            Route::post('/exports', [AdminAnalyticsController::class, 'export'])
                ->name('api.admin.exports.store');
        });
});
