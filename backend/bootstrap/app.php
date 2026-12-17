<?php

use App\Exceptions\ApiConflictException;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\SetApiLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands()
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prependToGroup('api', SetApiLocale::class);

        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR |
                Request::HEADER_X_FORWARDED_PORT |
                Request::HEADER_X_FORWARDED_PROTO,
        );

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();

            if (! $request->is('api/*') || $status < 400) {
                return $response;
            }

            $message = $exception instanceof ApiConflictException
                ? $exception->getMessage()
                : match ($status) {
                    401 => 'Autentikasi diperlukan.',
                    403 => 'Anda tidak memiliki izin untuk melakukan tindakan ini.',
                    404 => 'Resource tidak ditemukan.',
                    409 => 'Permintaan tidak dapat diproses karena terjadi konflik.',
                    422 => 'Data yang dikirim tidak valid.',
                    429 => 'Terlalu banyak permintaan. Silakan coba kembali nanti.',
                    default => $status >= 500
                        ? 'Terjadi kesalahan pada server.'
                        : 'Permintaan tidak dapat diproses.',
                };

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => match (true) {
                    $exception instanceof ValidationException => $exception->errors(),
                    $exception instanceof ApiConflictException => ['code' => $exception->errorCode],
                    default => [],
                },
            ], $status);
        });
    })->create();
