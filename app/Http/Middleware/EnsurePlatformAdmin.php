<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\System\Models\Admin;
use Symfony\Component\HttpFoundation\Response;

/**
 * 仅允许总后台管理员（store_id IS NULL 且启用中）访问
 */
class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof Admin || $user->store_id !== null || (int) $user->status !== 1) {
            return response()->json([
                'code' => 403,
                'message' => '这个功能只有总后台管理员才能操作，请切换总后台账号登录',
                'data' => null,
            ], 403);
        }

        return $next($request);
    }
}
