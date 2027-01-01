<?php

declare(strict_types=1);

namespace Modules\Store\Http\Controllers;

use App\Support\ApiResponse;
use App\Support\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Store\Models\Store;
use Modules\System\Models\Admin;
use Spatie\Permission\Models\Role;

class StorePortalController extends Controller
{
    use ApiResponse;

    public function profile(): JsonResponse
    {
        $store = Store::query()->findOrFail(StoreContext::id());

        return $this->ok($store->toPublicArray());
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $store = Store::query()->findOrFail(StoreContext::id());

        $data = $request->validate([
            'logo' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:50'],
            'contact_phone' => ['required', 'string', 'max:30'],
            'contact_wechat' => ['nullable', 'string', 'max:64'],
            'province' => ['nullable', 'string', 'max:50'],
            'city' => ['nullable', 'string', 'max:50'],
            'district' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'business_hours' => ['nullable', 'string', 'max:100'],
            'watermark_enabled' => ['nullable', 'boolean'],
            'watermark_text' => ['nullable', 'string', 'max:50'],
        ], [
            'contact_phone.required' => '请填写联系电话，方便客户联系门店',
            'latitude.numeric' => '地图纬度请填写有效数字',
            'longitude.numeric' => '地图经度请填写有效数字',
        ]);

        // 防止 ConvertEmptyStringsToNull 将 NOT NULL DEFAULT '' 列写成 null
        foreach (['province', 'city', 'district', 'address', 'watermark_text', 'business_hours'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === null) {
                $data[$field] = $field === 'business_hours' ? '10:00-21:00' : '';
            }
        }

        // 门店端不可自行修改 skip_audit、expires_at、status、code
        $store->update($data);

        return $this->ok($store->fresh()->toPublicArray(), '店铺资料已保存');
    }

    public function roles(): JsonResponse
    {
        $roles = Role::query()
            ->where('guard_name', 'sanctum')
            ->where('scope', 'store')
            ->orderBy('id')
            ->get()
            ->map(fn (Role $r) => [
                'id' => $r->id,
                'name' => $r->display_name ?? $r->name,
                'code' => $r->name,
                'description' => $r->description,
            ]);

        return $this->ok($roles);
    }

    public function staff(): JsonResponse
    {
        $staff = Admin::query()
            ->with('primaryRole.permissions')
            ->where('store_id', StoreContext::id())
            ->orderByDesc('is_store_owner')
            ->orderBy('id')
            ->get()
            ->map(fn (Admin $a) => $a->toSafeArray());

        return $this->ok($staff);
    }

    public function storeStaff(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:64', 'regex:/^[a-zA-Z0-9_.-]+$/', Rule::unique('admins', 'username')],
            'password' => ['required', 'string', 'min:6', 'max:64'],
            'real_name' => ['required', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('scope', 'store')],
        ], [
            'username.required' => '请填写员工登录账号',
            'username.min' => '登录账号至少需要 3 位字符',
            'username.regex' => '登录账号只能包含字母、数字、下划线或点号',
            'username.unique' => '这个登录账号已经被使用了，请换一个账号名',
            'password.required' => '请设置初始登录密码',
            'password.min' => '初始密码至少需要 6 位',
            'real_name.required' => '请填写员工姓名',
            'role_id.required' => '请选择员工角色',
            'role_id.exists' => '选择的员工角色不存在，请刷新页面重新选择',
        ]);

        $role = Role::query()->findOrFail($data['role_id']);

        $staff = Admin::query()->create([
            'store_id' => StoreContext::id(),
            'username' => trim($data['username']),
            'password' => $data['password'],
            'real_name' => trim($data['real_name']),
            'phone' => $data['phone'] ?? null,
            'is_store_owner' => false,
            'role_id' => $role->id,
            'status' => 1,
        ]);
        $staff->syncRoles([$role->name]);

        return $this->ok($staff->fresh('primaryRole.permissions')->toSafeArray(), '员工账号创建成功');
    }

    public function updateStaff(Request $request, int $id): JsonResponse
    {
        $admin = Admin::query()
            ->where('store_id', StoreContext::id())
            ->findOrFail($id);

        $data = $request->validate([
            'real_name' => ['sometimes', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role_id' => ['sometimes', 'integer', Rule::exists('roles', 'id')->where('scope', 'store')],
            'status' => ['sometimes', 'in:0,1'],
        ], [
            'role_id.exists' => '选择的员工角色不存在，请刷新页面重新选择',
        ]);

        unset($data['username']);

        if ($admin->is_store_owner && isset($data['status']) && (int) $data['status'] === 0) {
            return $this->fail('店长主账号受保护，不能禁用；如需调整请联系平台管理员', 422);
        }
        if ($admin->is_store_owner && isset($data['role_id']) && (int) $data['role_id'] !== (int) $admin->role_id) {
            return $this->fail('店长主账号受保护，不能修改角色；如需调整请联系平台管理员', 422);
        }

        if (isset($data['role_id'])) {
            $role = Role::query()->findOrFail($data['role_id']);
            $admin->syncRoles([$role->name]);
        }

        $admin->update($data);

        if (isset($data['status']) && (int) $data['status'] === 0) {
            $admin->tokens()->delete();
        }

        return $this->ok($admin->fresh('primaryRole.permissions')->toSafeArray(), '员工信息已更新');
    }

    public function resetStaffPassword(Request $request, int $id): JsonResponse
    {
        $admin = Admin::query()
            ->where('store_id', StoreContext::id())
            ->findOrFail($id);

        $data = $request->validate([
            'new_password' => ['required', 'string', 'min:6', 'max:64'],
        ], [
            'new_password.required' => '请填写新的登录密码',
            'new_password.min' => '新密码太短了，至少需要 6 位',
            'new_password.max' => '新密码太长了，请控制在 64 位以内',
        ]);

        $admin->update(['password' => $data['new_password']]);
        $admin->tokens()->delete();

        return $this->ok(null, "员工「{$admin->username}」密码已重置");
    }
}
