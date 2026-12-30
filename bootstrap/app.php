<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
        ]);
        
        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            'permission' => \App\Http\Middleware\PermissionMiddleware::class,
            'ownership' => \App\Http\Middleware\CheckOwnershipMiddleware::class,
            'session.management' => \App\Http\Middleware\SessionManagement::class,
        ]);
        
        // Add session management to auth middleware group
        $middleware->group('auth', [
            \App\Http\Middleware\SessionManagement::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 403) {
                return null;
            }

            if ($request->header('X-Inertia')) {
                return Inertia::render('Errors/Forbidden', [
                    'message' => $e->getMessage() ?: 'Your role does not have permission for this page.',
                ])->toResponse($request)->setStatusCode(403);
            }

            return null;
        });
    })->create();
