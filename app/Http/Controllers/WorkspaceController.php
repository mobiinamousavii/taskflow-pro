<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddWorkspaceMemberRequest;
use App\Http\Requests\StoreRoleWorkspaceRequest;
use App\Http\Requests\WorkspaceRequest;
use App\Http\Resources\RoleResource;
use App\Http\Resources\UserResource;
use App\Http\Resources\Workspace\WorkspaceIndexResource;
use App\Http\Resources\Workspace\WorkspaceMemberResource;
use App\Http\Resources\Workspace\WorkspaceRoleResource;
use App\Http\Resources\Workspace\WorkspaceShowResource;
use App\Http\Resources\Workspace\WorkspaceStoreResource;
use App\Http\Resources\Workspace\WorkspaceStoreRoleResource;
use App\Http\Resources\Workspace\WorkspaceUpdateResource;
use App\Http\Resources\WorkspaceResource;
use App\Models\Role;
use App\Models\User;
use App\Models\Workspace;
use App\Models\Permission;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkspaceController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Workspace::class, 'workspace');
    }
    use AuthorizesRequests;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $workspaces = $request->user()->workspaces()->withCount('projects')->get();

        return response()->json([
            'status' => 'success',
            'data' => WorkspaceIndexResource::collection($workspaces),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(WorkspaceRequest $request): JsonResponse
    {
        $validated = $request->validated();

        return DB::transaction(function () use ($request, $validated) {
            $workspace = Workspace::create([
                'owner_id' => Auth::id(),
                'name' => $validated['name'] ?? 'ورک اسپیس جدید',
                'description' => $validated['description'] ?? null,
            ]);

            $ownerRole = Role::firstOrCreate(
                [
                    'workspace_id' => $workspace->id,
                    'name' => 'owner',
                ],
                [
                    'label' => 'مالک ورک‌اسپیس',
                ]
            );

            $workspace->users()->attach(Auth::id(), [
                'role_id' => $ownerRole->id
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'ورک اسپیس با موفقیت ایجاد شد',
                'workspace' => new WorkspaceStoreResource($workspace->load('roles')),
            ]);
        });
    }

    /**
     * Display the specified resource.
     */
    public function show(Workspace $workspace): JsonResponse
    {
        $this->authorize('view', $workspace);
        return response()->json([
            'status' => 'success',
            'data' => new WorkspaceShowResource($workspace),
        ]);
    }
    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(WorkspaceRequest $request, Workspace $workspace): JsonResponse
    {
        $this->authorize('update', $workspace);
        $validated = $request->validated();

        $workspace->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'ورک‌اسپیس با موفقیت به‌روزرسانی شد.',
            'data' => new WorkspaceUpdateResource($workspace),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Workspace $workspace): JsonResponse
    {
        $this->authorize('delete', $workspace);
        $workspace->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'ورک‌اسپیس با موفقیت حذف شد.'
        ]);
    }

    /**
     * لیست اعضای ورک‌اسپیس
     */
    public function members(Workspace $workspace): JsonResponse
    {
        $this->authorize('view', $workspace);
        return response()->json([
            'status' => 'success',
            'data' => WorkspaceMemberResource::collection($workspace->users),
        ]);
    }

    /**
     *  اضافه کردن عضو به ورک‌اسپیس
     */
    public function addmember(AddWorkspaceMemberRequest $request, Workspace $workspace): JsonResponse
    {
        $this->authorize('addMember', $workspace);
        $validated = $request->validated();

        $userToAdd = User::where('email', $validated['email'])->first();

        if ($workspace->users()->where('user_id', $userToAdd->id)->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'این کاربر قبلاً عضو ورک‌اسپیس شده است.'
            ], 422);
        }

        $role = Role::where('workspace_id', $workspace->id)
            ->where('id', $validated['role_id'])
            ->first();

        if (!$role) {
            return response()->json([
                'status' => 'error',
                'message' => 'رول مشخص شده برای این ورک اسپیس معتبر نیست',
            ], 422);
        }

        $workspace->users()->attach($userToAdd->id, [
            'role_id' => $role->id
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'کاربر با موفقیت اضافه شد.'
        ]);
    }

    /**
     * گرفتن لیست نقش‌های تعریف‌شده در این ورک‌اسپیس
     */
    public function roles(Workspace $workspace): JsonResponse
    {
        $this->authorize('manageRoles', $workspace);
        $roles = Role::where('workspace_id', $workspace->id)->with('permissions')->get();

        return response()->json([
            'status' => 'success',
            'data' => WorkspaceRoleResource::collection($roles),
        ]);
    }

    /**
     * ایجاد رول توسط اونر هر ورک اسپیس برای همون ورک اسپیس
     */
    public function storeRole(StoreRoleWorkspaceRequest $request, Workspace $workspace): JsonResponse
    {
        $this->authorize('manageRoles', $workspace);
        $validated = $request->validated();

        return DB::transaction(function () use ($validated, $workspace) {
            $role = Role::create([
                'workspace_id' => $workspace->id,
                'name' => $validated['name'],
                'label' => $validated['label'] ?? $validated['name'],
            ]);

            $rolePermissions = [];
            foreach ($validated['permissions'] ?? [] as $permissionId) {
                $rolePermissions[] = [
                    'workspace_id' => $workspace->id,
                    'role_id' => $role->id,
                    'permission_id' => $permissionId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            if (!empty($rolePermissions)) {
                DB::table('role_permissions')->insert($rolePermissions);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'نقش جدید با موفقیت در این ورک‌اسپیس ساخته شد.',
                'data' => new WorkspaceStoreRoleResource($role->load('permissions')),
            ]);
        });
    }
}
