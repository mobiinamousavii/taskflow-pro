<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Role_permissionRequest;
use App\Models\role;
use App\Models\workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RolePermissionController extends Controller
{
    // public function syncPermissions(Request $request, $workspaceId, $roleId)
    public function syncPermissions(Role_permissionRequest $request, workspace $workspace, role $role)
    {
        $this->authorize('manageRoles', $workspace);
        $validated = $request->validated();

        // پاک کردن پرمیشن های قبلی تو ورک اسپیس  براساس رول ایدی
        DB::table('role_permissions')
            ->where('role_id', $role->id)
            ->where('workspace_id', $workspace->id)
            ->delete();

        // اضافه کردن پرمیشن های جدید براساس رول ایدی
        $data = [];
        foreach ($validated['permissions'] as $permissionId) {
            $data[] = [
                'permission_id' => $permissionId,
                'role_id' => $role->id,
                'workspace_id' => $workspace->id,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('role_permissions')->insert($data);

        return response()->json([
            'status' => 'success',
            'message' => 'پرمیشن‌های نقش با موفقیت ثبت شد.',
        ]);
    }
}
