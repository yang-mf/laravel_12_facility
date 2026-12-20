<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Store\Models\Store;
use Modules\System\Models\Admin;
use Symfony\Component\HttpFoundation\Response;

/**
 * 校验门店是否启用且未到期；到期后门店与员工禁止操作商品与写入数据
 */
class EnsureStoreActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof Admin || $user->store_id === null) {
            return response()->json(['code' => 403, 'message' => '门店上下文缺失', 'data' => null], 403);
        }

        $store = Store::query()->find($user->store_id);
        if (! $store || (int) $store->status !== 1) {
            return response()->json([
                'code' => 403,
                'message' => '该门店已被停用，请联系总后台处理',
                'data' => null,
            ], 403);
        }

        if ($store->isExpired()) {
            return response()->json([
                'code' => 403,
                'message' => '门店有效期已到期，暂停商品操作，请联系总后台延期续费',
                'data' => ['is_expired' => true, 'expires_at' => $store->expires_at?->toISOString()],
            ], 403);
        }

        return $next($request);
    }
}
