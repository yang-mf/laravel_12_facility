<?php

declare(strict_types=1);

namespace Modules\System\Http\Controllers;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\System\Models\Admin;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RbacController extends Controller
{
    use ApiResponse;

    public function permissions(): JsonResponse
    {
        $items = Permission::query()
            ->where('guard_name', 'sanctum')
            ->orderBy('sort')
            ->get()
            ->map(fn (Permission $p) => [
                'id' => $p->id,
                'group' => $p->group_name,
                'code' => $p->name,
                'label' => $p->display_name ?? $p->name,
            ]);

        return $this->ok($items);
    }

    public function roles(): JsonResponse
    {
        $roles = Role::query()
            ->with('permissions')
            ->where('guard_name', 'sanctum')
            ->orderBy('id')
            ->get()
            ->map(fn (Role $r) => [
                'id' => $r->id,
                'name' => $r->display_name ?? $r->name,
                'code' => $r->name,
                'scope' => $r->scope,
                'store_id' => $r->store_id,
                'description' => $r->description,
                'permissions' => $r->permissions->pluck('name')->values()->all(),
            ]);

        return $this->ok($roles);
    }

    public function storeRole(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:64'],
            'code' => ['required', 'string', 'min:2', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('roles', 'name')->where('guard_name', 'sanctum')],
            'scope' => ['required', 'in:platform,store'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ], [
            'name.required' => '请输入角色显示名称',
            'code.required' => '请输入角色编码',
            'code.regex' => '角色编码须以小写字母开头，仅含小写字母、数字和下划线',
            'code.unique' => '该角色编码已存在，请更换',
            'scope.required' => '请选择角色域',
        ]);

        $allowedGroup = $data['scope'] === 'platform' ? '总后台' : '门店端';
        $validNames = Permission::query()
            ->where('guard_name', 'sanctum')
            ->where('group_name', $allowedGroup)
            ->pluck('name')
            ->all();
        $invalidPerms = array_values(array_diff($data['permissions'], $validNames));
        if ($invalidPerms !== []) {
            return $this->fail('不允许跨端分配权限：'.implode('、', $invalidPerms), 422);
        }

        $role = Role::query()->create([
            'name' => trim($data['code']),
            'guard_name' => 'sanctum',
            'display_name' => trim($data['name']),
            'scope' => $data['scope'],
            'description' => $data['description'] ?? '',
        ]);
        $role->syncPermissions($data['permissions']);

        return $this->ok([
            'id' => $role->id,
            'name' => $role->display_name ?? $role->name,
            'code' => $role->name,
            'scope' => $role->scope,
            'store_id' => $role->store_id,
            'description' => $role->description,
            'permissions' => $role->permissions()->pluck('name')->values()->all(),
        ], '角色模板创建成功');
    }

    public function updateRole(Request $request, Role $role): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);

        $allowedGroup = $role->scope === 'platform' ? '总后台' : '门店端';
        $validNames = Permission::query()
            ->where('guard_name', 'sanctum')
            ->where('group_name', $allowedGroup)
            ->pluck('name')
            ->all();
        $invalidPerms = array_values(array_diff($data['permissions'], $validNames));
        if ($invalidPerms !== []) {
            return $this->fail('不允许跨端分配权限：'.implode('、', $invalidPerms), 422);
        }

        if ($role->name === 'super_admin' && ! in_array('rbac:manage', $data['permissions'], true)) {
            return $this->fail('超级管理员必须保留权限管理（rbac:manage）权限', 422);
        }

        if (isset($data['name'])) {
            $role->display_name = $data['name'];
        }
        if (array_key_exists('description', $data)) {
            $role->description = $data['description'];
        }
        $role->save();
        $role->syncPermissions($data['permissions']);

        return $this->ok([
            'id' => $role->id,
            'name' => $role->display_name ?? $role->name,
            'code' => $role->name,
            'permissions' => $role->permissions()->pluck('name')->values()->all(),
        ], '角色权限已更新');
    }

    public function admins(Request $request): JsonResponse
    {
        $scope = $request->query('scope');
        $query = Admin::query()->with(['primaryRole.permissions', 'store'])->orderBy('id');

        if ($scope === 'platform') {
            $query->whereNull('store_id');
        } elseif ($scope === 'store') {
            $query->whereNotNull('store_id');
        }

        return $this->ok($query->get()->map(function (Admin $a): array {
            return array_merge($a->toSafeArray(), [
                'store_name' => $a->store?->name ?? '总后台平台',
            ]);
        }));
    }

    public function storeAdmin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:64', 'regex:/^[a-zA-Z0-9_.-]+$/', Rule::unique('admins', 'username')],
            'password' => ['required', 'string', 'min:6', 'max:64'],
            'real_name' => ['required', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('scope', 'platform')],
        ]);

        $role = Role::query()->findOrFail($data['role_id']);

        $admin = Admin::query()->create([
            'store_id' => null,
            'username' => trim($data['username']),
            'password' => $data['password'],
            'real_name' => trim($data['real_name']),
            'phone' => $data['phone'] ?? null,
            'is_store_owner' => false,
            'role_id' => $role->id,
            'status' => 1,
        ]);
        $admin->syncRoles([$role->name]);

        return $this->ok($admin->fresh('primaryRole.permissions')->toSafeArray(), '系统管理员创建成功');
    }

    public function updateAdmin(Request $request, Admin $admin): JsonResponse
    {
        $data = $request->validate([
            'real_name' => ['sometimes', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role_id' => ['sometimes', 'integer', 'exists:roles,id'],
            'status' => ['sometimes', 'in:0,1'],
        ]);

        // 严禁修改 username
        unset($data['username']);

        if ($admin->username === 'admin') {
            if (isset($data['status']) && (int) $data['status'] === 0) {
                return $this->fail('默认超级管理员账号不可禁用', 422);
            }
            if (isset($data['role_id']) && (int) $data['role_id'] !== (int) $admin->role_id) {
                return $this->fail('默认超级管理员账号不可变更角色', 422);
            }
        }

        if (isset($data['status']) && (int) $data['status'] === 0 && (int) $request->user()?->id === (int) $admin->id) {
            return $this->fail('不可禁用当前正在登录的账号', 422);
        }

        if (isset($data['role_id'])) {
            $role = Role::query()->findOrFail($data['role_id']);
            $expectedScope = $admin->isPlatformAdmin() ? 'platform' : 'store';
            if ($role->scope !== $expectedScope) {
                return $this->fail('角色域与账号类型不匹配', 422);
            }
            $admin->syncRoles([$role->name]);
        }

        $admin->update($data);

        if (isset($data['status']) && (int) $data['status'] === 0) {
            $admin->tokens()->delete();
        }

        return $this->ok($admin->fresh('primaryRole.permissions')->toSafeArray(), '管理员信息已更新');
    }

    public function resetPassword(Request $request, Admin $admin): JsonResponse
    {
        $data = $request->validate([
            'new_password' => ['required', 'string', 'min:6', 'max:64'],
        ]);

        $admin->update(['password' => $data['new_password']]);
        $admin->tokens()->delete();

        return $this->ok(null, "账号「{$admin->username}」密码已重置");
    }
}
