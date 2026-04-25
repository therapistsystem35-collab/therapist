<?php

use App\Core\Auth\Responses\LoginResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Authenticated users visiting /login (guest route) redirect to their dashboard by role.
        $middleware->redirectUsersTo(function (Request $request): string {
            $path = LoginResponse::redirectPathForUser($request->user());
            return $path ?? '/login';
        });
    })
    
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
