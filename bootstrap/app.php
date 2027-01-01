<?php

declare(strict_types=1);

use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureStoreAccount;
use App\Http\Middleware\EnsureStoreActive;
use App\Support\FriendlyError;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');
        $middleware->redirectGuestsTo(fn () => null);

        $middleware->alias([
            'platform.admin' => EnsurePlatformAdmin::class,
            'store.account' => EnsureStoreAccount::class,
            'store.active' => EnsureStoreActive::class,
            'perm' => EnsurePermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(function (Request $request, \Throwable $e) {
            return $request->is('api/*') || $request->expectsJson();
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => 422,
                    'message' => FriendlyError::fromValidator($e->validator),
                    'errors' => $e->errors(),
                    'data' => null,
                ], 422);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => 401,
                    'message' => FriendlyError::forStatus(401),
                    'data' => null,
                ], 401);
            }
        });

        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => 403,
                    'message' => FriendlyError::forStatus(403, $e->getMessage()),
                    'data' => null,
                ], 403);
            }
        });

        $exceptions->render(function (ModelNotFoundException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => 404,
                    'message' => '找不到要查看的记录，可能已被删除，请刷新列表后再试',
                    'data' => null,
                ], 404);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => 404,
                    'message' => FriendlyError::forStatus(404, $e->getMessage()),
                    'data' => null,
                ], 404);
            }
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => 405,
                    'message' => FriendlyError::forStatus(405),
                    'data' => null,
                ], 405);
            }
        });

        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => 413,
                    'message' => FriendlyError::forStatus(413),
                    'data' => null,
                ], 413);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => 429,
                    'message' => FriendlyError::forStatus(429),
                    'data' => null,
                ], 429);
            }
        });

        $exceptions->render(function (QueryException $e, Request $request) {
            if ($request->is('api/*')) {
                $sqlState = (string) ($e->errorInfo[0] ?? '');
                $msg = $sqlState === '23000'
                    ? '保存失败，可能是账号、编码或串号重复了，或关联内容不存在，请检查后再试'
                    : '数据保存没有成功，请稍后重试；如果一直这样请联系管理员';

                return response()->json([
                    'code' => 500,
                    'message' => $msg,
                    'data' => null,
                ], 500);
            }
        });

        $exceptions->render(function (HttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => $e->getStatusCode(),
                    'message' => FriendlyError::fromHttpException($e),
                    'data' => null,
                ], $e->getStatusCode());
            }
        });

        $exceptions->render(function (\Throwable $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => 500,
                    'message' => FriendlyError::forStatus(500),
                    'data' => null,
                ], 500);
            }
        });
    })
    ->create();
