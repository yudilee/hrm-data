<?php

declare(strict_types=1);

use App\Http\Middleware\CheckRole;
use App\Http\Middleware\CheckTokenIpAllowlist;
use App\Http\Middleware\EnsureArchiveNotFrozen;
use App\Http\Middleware\LogApiAccess;
use App\Http\Middleware\UpdateSessionActivity;
use App\Http\Middleware\VerifyOdooSignature;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxiesEnv = getenv('TRUSTED_PROXIES');
        $trustedProxies = ($trustedProxiesEnv !== false && trim($trustedProxiesEnv) !== '')
            ? array_map('trim', explode(',', $trustedProxiesEnv))
            : ['127.0.0.1', '192.168.99.12'];
        $middleware->trustProxies(at: $trustedProxies);

        $middleware->alias([
            'role' => CheckRole::class,
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'api.log' => LogApiAccess::class,
            'api.ip-allowlist' => CheckTokenIpAllowlist::class,
            'archive.writable' => EnsureArchiveNotFrozen::class,
            'odoo.signature' => VerifyOdooSignature::class,
        ]);

        $middleware->web(append: [
            UpdateSessionActivity::class,
        ]);

        $middleware->api(append: [
            LogApiAccess::class,
            CheckTokenIpAllowlist::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => 'not_found',
                    'message' => 'The requested resource was not found.',
                ], 404);
            }
        });

        $exceptions->render(function (HttpException $e, Request $request) {
            if ($request->is('api/*') || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => 'http_error',
                    'message' => $e->getMessage() ?: 'An error occurred.',
                ], $e->getStatusCode());
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => 'unauthenticated',
                    'message' => 'Unauthenticated.',
                ], 401);
            }
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($e instanceof AuthenticationException || $e instanceof AuthorizationException || $e instanceof ValidationException || $e instanceof HttpException) {
                return null;
            }

            if ($request->is('api/*') || $request->wantsJson()) {
                Log::error('API exception', [
                    'error' => $e->getMessage(),
                    'path' => $request->path(),
                ]);

                return response()->json([
                    'success' => false,
                    'error' => 'server_error',
                    'message' => app()->isProduction() ? 'An unexpected error occurred.' : $e->getMessage(),
                ], 500);
            }
        });
    })->create();

// ─── Rate Limiter — per-token override ────────────────────────────────────────
RateLimiter::for('api', function (Request $request) {
    $user = $request->user();
    $token = $user?->currentAccessToken();
    $limit = $token?->rate_limit
        ?? ($user?->role === 'admin' ? 300 : 60);

    return Limit::perMinute($limit)
        ->by($user?->id ?: $request->ip());
});
