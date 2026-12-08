<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RoleRequest;
use App\Http\Resources\Role\RoleIndexResource;
use App\Http\Resources\Role\RoleStoreResource;
use App\Models\Workspace;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RoleController extends Controller
{
    /**
     * ساختن رول جدید توسط اونر
     */
    public function store(RoleRequest $request, Workspace $workspace)
    {
        $validated = $request->validated();

        return DB::transaction(function () use ($validated, $workspace) {
            $role = Role::create([
                'workspace_id' => $workspace->id,
                'name' => $validated['name'],
                'label' => $validated['label'] ?? $validated['name'],
            ]);

            $rolePermissions = array_map(function ($permissionId) use ($workspace, $role) {
                return [
                    'workspace_id' => $workspace->id,
                    'role_id' => $role->id,
                    'permission_id' => $permissionId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }, $validated['permissions']);

            DB::table('role_permissions')->insert($rolePermissions);

            return response()->json([
                'status' => 'success',
                'message' => 'نقش با موفقیت ساخته شد و پرمیشن‌ها تخصیص یافتند.',
                'data'    => new RoleStoreResource($role->load('permissions')),
            ], 201);
        });
    }

    /**
     * همه نقش های ورک اسپیس
     */
    public function index(Workspace $workspace)
    {
        $roles = Role::where('workspace_id', $workspace->id)->get();

        return response()->json([
            'status' => 'success',
            'data'  => RoleIndexResource::collection($roles),
        ]);
    }
}
