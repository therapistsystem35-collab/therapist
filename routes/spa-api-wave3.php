<?php

declare(strict_types=1);

use App\Core\Auth\Middleware\EnsureUserIsAdmin;
use App\Http\Controllers\Api\Admin\AdminOpsController;
use App\Http\Controllers\Api\Me\MePasswordController;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->middleware(['auth', 'throttle:api'])->group(function (): void {
    Route::put('/me/password', [MePasswordController::class, 'update'])
        ->name('api.me.password.update');

    Route::middleware([EnsureUserIsAdmin::class])
        ->prefix('admin')
        ->group(function (): void {
            Route::get('/ops/settings', [AdminOpsController::class, 'settings'])
                ->name('api.admin.ops.settings.show');
            Route::patch('/ops/settings', [AdminOpsController::class, 'updateSettings'])
                ->name('api.admin.ops.settings.update');

            Route::get('/ops/plans', [AdminOpsController::class, 'plans'])
                ->name('api.admin.ops.plans');
            Route::get('/ops/expenses', [AdminOpsController::class, 'expenses'])
                ->name('api.admin.ops.expenses');
            Route::get('/ops/leads', [AdminOpsController::class, 'leads'])
                ->name('api.admin.ops.leads');
            Route::get('/ops/contacts', [AdminOpsController::class, 'contacts'])
                ->name('api.admin.ops.contacts');
            Route::get('/ops/errors', [AdminOpsController::class, 'errors'])
                ->name('api.admin.ops.errors');
            Route::delete('/ops/errors', [AdminOpsController::class, 'clearErrors'])
                ->name('api.admin.ops.errors.clear');
            Route::get('/ops/activity', [AdminOpsController::class, 'activity'])
                ->name('api.admin.ops.activity');
            Route::get('/ops/storage', [AdminOpsController::class, 'storage'])
                ->name('api.admin.ops.storage');
            Route::get('/ops/ai-usage', [AdminOpsController::class, 'aiUsage'])
                ->name('api.admin.ops.ai-usage');
            Route::get('/ops/blog', [AdminOpsController::class, 'blog'])
                ->name('api.admin.ops.blog');
            Route::get('/ops/admins', [AdminOpsController::class, 'admins'])
                ->name('api.admin.ops.admins');
            Route::post('/ops/admins', [AdminOpsController::class, 'storeAdmin'])
                ->name('api.admin.ops.admins.store');
            Route::post('/ops/broadcast', [AdminOpsController::class, 'broadcast'])
                ->name('api.admin.ops.broadcast');
        });
});
