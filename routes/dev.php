<?php

use App\Http\Controllers\Dev\RenderPreviewController;
use Illuminate\Support\Facades\Route;

/*
| Local-only developer routes, loaded by routes/web.php when app()->isLocal(). Never in production.
*/

// React mail and print templates with their registry fixture props (8-react-only-frontend-plan.md S4.5).
Route::get('/_dev/mail/{template}', [RenderPreviewController::class, 'mail'])
    ->where('template', '[A-Za-z0-9._-]+')
    ->name('dev.mail-preview');

Route::get('/_dev/print/{template}', [RenderPreviewController::class, 'print'])
    ->where('template', '[A-Za-z0-9._-]+')
    ->name('dev.print-preview');
