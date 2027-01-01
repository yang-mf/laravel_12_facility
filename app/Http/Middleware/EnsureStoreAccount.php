<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\StoreContext;
use Closure;
use Illuminate\Http\Request;
use Modules\System\Models\Admin;
use Symfony\Component\HttpFoundation\Response;

/**
 * 仅允许门店账号（店长/员工）访问，并注入当前门店上下文实现强隔离
 */
class EnsureStoreAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof Admin || $user->store_id === null || (int) $user->status !== 1) {
            return response()->json([
                'code' => 403,
                'message' => '请先退出，并使用启用中的门店账号登录后再操作',
                'data' => null,
            ], 403);
        }

        StoreContext::set((int) $user->store_id);

        try {
            return $next($request);
        } finally {
            StoreContext::clear();
        }
    }
}
