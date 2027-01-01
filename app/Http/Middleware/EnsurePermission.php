<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\FriendlyError;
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
            return response()->json([
                'code' => 403,
                'message' => '您还没有操作权限，请先登录有效的账号',
                'data' => null,
            ], 403);
        }

        // 超级管理员拥有平台全权
        if ($user->isPlatformAdmin() && $user->hasRole('super_admin')) {
            return $next($request);
        }

        $rolePerms = $user->primaryRole?->permissions()->pluck('name')->all() ?? [];
        if (! in_array($permission, $rolePerms, true) && ! $user->can($permission)) {
            $permLabel = FriendlyError::permissionLabel($permission);

            return response()->json([
                'code' => 403,
                'message' => "您当前的账号没有「{$permLabel}」权限，如需使用请联系店长或平台管理员开通",
                'data' => null,
            ], 403);
        }

        return $next($request);
    }
}
