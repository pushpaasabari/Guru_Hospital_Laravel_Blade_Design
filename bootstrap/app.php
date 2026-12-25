<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxies = env('TRUSTED_PROXIES');
        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $middleware->trustProxies(at: array_map('trim', explode(',', $trustedProxies)));
        }

        $middleware->web(append: [
            \App\Http\Middleware\EnforceSessionVersion::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \App\Http\Middleware\LogHttpActivityMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (NotFoundHttpException $exception, $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'error' => [
                        'code' => 'not_found',
                        'message' => 'The requested resource was not found.',
                    ],
                ], 404);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $exception, $request) {
            $retryAfter = max(1, (int) ($exception->getHeaders()['Retry-After'] ?? 60));
            $waitWindow = $retryAfter >= 60
                ? ceil($retryAfter / 60).' minute(s)'
                : "{$retryAfter} second(s)";
            $message = "Too many attempts. Please wait {$waitWindow} and try again.";

            if ($request->expectsJson()) {
                return response()->json([
                    'error' => [
                        'code' => 'too_many_requests',
                        'message' => $message,
                    ],
                ], 429, $exception->getHeaders());
            }

            if ($request->header('X-Inertia') && ! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
                if ($request->is('login')) {
                    return back(303)->withErrors(['email' => $message]);
                }

                if ($request->is('forgot-password*')) {
                    return back(303)->withErrors(['forgot_email' => $message]);
                }

                return back(303)->with('error', $message);
            }
        });

        $exceptions->render(function (Throwable $exception, $request) {
            if (
                $exception instanceof ValidationException
                || $exception instanceof AuthenticationException
                || $exception instanceof AuthorizationException
            ) {
                return null;
            }

            if ($request->expectsJson()) {
                $status = method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500;

                return response()->json([
                    'error' => [
                        'code' => config('app.debug') ? get_class($exception) : 'internal_error',
                        'message' => config('app.debug') ? $exception->getMessage() : 'An unexpected error occurred.',
                    ],
                ], $status);
            }
        });

        $exceptions->report(function (Throwable $exception) {
            if (! config('app.debug')) {
                logger()->error('Exception caught', [
                    'exception' => get_class($exception),
                    'message' => $exception->getMessage(),
                    'file' => $exception->getFile(),
                    'line' => $exception->getLine(),
                    'trace' => $exception->getTraceAsString(),
                ]);
            }
        });
    })->create();
