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
            return response()->json([
                'code' => 403,
                'message' => '没有识别到您的所属门店，请退出后重新用门店账号登录',
                'data' => null,
            ], 403);
        }

        $store = Store::query()->find($user->store_id);
        if (! $store || (int) $store->status !== 1) {
            return response()->json([
                'code' => 403,
                'message' => '本店目前已被停用，暂时无法操作，请联系平台管理员处理',
                'data' => null,
            ], 403);
        }

        if ($store->isExpired()) {
            return response()->json([
                'code' => 403,
                'message' => '本店的服务有效期已到期，暂时无法发布或修改商品，请联系平台管理员续费延期',
                'data' => ['is_expired' => true, 'expires_at' => $store->expires_at?->toISOString()],
            ], 403);
        }

        return $next($request);
    }
}
