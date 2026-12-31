<?php

declare(strict_types=1);

namespace Modules\System\Http\Controllers;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Hash;
use Modules\Store\Models\Store;
use Modules\System\Models\Admin;

/**
 * 统一账号密码登录接口（PC 总后台 / PC 门店后台 / 小程序门店账号登录共用）
 * 不使用一键获取手机号登录
 */
class AuthController extends Controller
{
    use ApiResponse;

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:64'],
            'password' => ['required', 'string', 'max:128'],
            'scope' => ['nullable', 'in:platform,store,any'],
        ]);

        $admin = Admin::query()
            ->with('primaryRole.permissions')
            ->where('username', trim($data['username']))
            ->first();

        if (! $admin || ! Hash::check($data['password'], $admin->password)) {
            return $this->fail('账号或密码错误', 401);
        }

        if ((int) $admin->status !== 1) {
            return $this->fail('该账号已被禁用，请联系管理员', 403);
        }

        $scope = $data['scope'] ?? 'any';
        if ($scope === 'platform' && ! $admin->isPlatformAdmin()) {
            return $this->fail('请使用总后台管理员账号登录', 403);
        }
        if ($scope === 'store' && $admin->isPlatformAdmin()) {
            return $this->fail('请使用门店账号登录', 403);
        }

        $store = $admin->store_id ? Store::query()->find($admin->store_id) : null;
        if ($admin->store_id && (! $store || (int) $store->status !== 1)) {
            return $this->fail('所属门店已被停用，请联系总后台处理', 403);
        }

        $admin->forceFill(['last_login_at' => now()])->save();

        $token = $admin->createToken($scope === 'platform' ? 'platform-web' : 'store-client')->plainTextToken;

        return $this->ok([
            'token' => $token,
            'admin' => $admin->toSafeArray(),
            'store' => $store?->toPublicArray(),
            'is_store_expired' => $store ? $store->isExpired() : false,
        ], '登录成功');
    }

    public function me(Request $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();
        $store = $admin->store_id ? Store::query()->find($admin->store_id) : null;

        return $this->ok([
            'admin' => $admin->toSafeArray(),
            'store' => $store?->toPublicArray(),
            'is_store_expired' => $store ? $store->isExpired() : false,
        ]);
    }

    /**
     * 修改当前登录账号的个人资料（不可修改 username）
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'real_name' => ['required', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user();
        $admin->update([
            'real_name' => trim($data['real_name']),
            'phone' => $data['phone'] ?? null,
        ]);

        return $this->ok($admin->fresh('primaryRole.permissions')->toSafeArray(), '个人资料已更新');
    }

    /**
     * 修改当前登录账号自己的密码
     */
    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'old_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:6', 'max:64'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user();

        if (! Hash::check($data['old_password'], $admin->password)) {
            return $this->fail('原密码不正确', 422);
        }

        $admin->update(['password' => $data['new_password']]);
        // 撤销除当前 Token 外的旧会话
        $currentTokenId = $admin->currentAccessToken()?->id;
        if ($currentTokenId !== null) {
            $admin->tokens()->where('id', '!=', $currentTokenId)->delete();
        }

        return $this->ok(null, '密码修改成功');
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return $this->ok(null, '已退出登录');
    }
}
