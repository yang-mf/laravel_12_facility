<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\System\Models\Admin;
use Symfony\Component\HttpFoundation\Response;

/**
 * 校验当前后台/门店账号是否具备指定权限码（如 permission:product:price）
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if (! $user instanceof Admin) {
            return response()->json(['code' => 403, 'message' => '无操作权限', 'data' => null], 403);
        }

        // 超级管理员拥有平台全权
        if ($user->isPlatformAdmin() && $user->hasRole('super_admin')) {
            return $next($request);
        }

        $rolePerms = $user->primaryRole?->permissions()->pluck('name')->all() ?? [];
        if (! in_array($permission, $rolePerms, true) && ! $user->can($permission)) {
            return response()->json([
                'code' => 403,
                'message' => "当前角色缺少权限：{$permission}",
                'data' => null,
            ], 403);
        }

        return $next($request);
    }
}
