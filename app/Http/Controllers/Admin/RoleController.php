<?php

namespace App\Http\Controllers\Admin;

use App\Services\Export\PageTools;
use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RoleController extends Controller
{
    public function index()
    {
        return view('admin.roles.index', ['roles' => app(PageTools::class)->all(Role::withCount(['users', 'permissions'])->orderBy('name'), 'roles')]);
    }

    public function create()
    {
        return view('admin.roles.form', ['role' => new Role(), 'permissions' => Permission::orderBy('module')->orderBy('name')->get()->groupBy('module'), 'selected' => []]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:100|unique:pm_roles,name', 'description' => 'nullable|string|max:255', 'approval_limit' => 'nullable|numeric|min:0', 'permissions' => 'nullable|array', 'permissions.*' => 'exists:pm_permissions,id']);
        $role = Role::create(['name' => $data['name'], 'slug' => Str::slug($data['name']), 'description' => $data['description'] ?? null, 'approval_limit' => $data['approval_limit'] ?? null]);
        $role->permissions()->sync($data['permissions'] ?? []);
        flash_toast('success', 'Role created.');
        return redirect()->route('admin.roles.index');
    }

    public function edit(Role $role)
    {
        return view('admin.roles.form', ['role' => $role, 'permissions' => Permission::orderBy('module')->orderBy('name')->get()->groupBy('module'), 'selected' => $role->permissions->pluck('id')->all()]);
    }

    public function update(Request $request, Role $role)
    {
        $data = $request->validate(['name' => 'required|string|max:100|unique:pm_roles,name,' . $role->id, 'description' => 'nullable|string|max:255', 'approval_limit' => 'nullable|numeric|min:0', 'permissions' => 'nullable|array', 'permissions.*' => 'exists:pm_permissions,id']);
        $before = $role->permissions()->pluck('name');
        $oldLimit = $role->approval_limit;
        $role->update(['name' => $data['name'], 'description' => $data['description'] ?? null, 'approval_limit' => $data['approval_limit'] ?? null]);
        if ($role->slug !== 'super-admin') {
            $role->permissions()->sync($data['permissions'] ?? []);
        }
        $after = $role->permissions()->pluck('name');
        $role->logHistory('role_updated', 'Role ' . $role->name . ' updated', null, null, [
            'added'          => ['old' => '', 'new' => $after->diff($before)->join(', ') ?: '-'],
            'removed'        => ['old' => $before->diff($after)->join(', ') ?: '-', 'new' => ''],
            'approval_limit' => ['old' => $oldLimit ?? 'No limit', 'new' => $role->approval_limit ?? 'No limit'],
        ]);
        flash_toast('success', 'Role updated. Changes apply on the users\' next page load.');
        return redirect()->route('admin.roles.index');
    }

    public function destroy(Role $role)
    {
        if ($role->is_system) {
            flash_toast('error', 'System roles cannot be deleted.');
            return back();
        }
        $role->delete();
        flash_toast('success', 'Role deleted.');
        return back();
    }
}
