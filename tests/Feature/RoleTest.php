<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsWorkspace;
use Tests\TestCase;

class RoleTest extends TestCase
{
    use RefreshDatabase, BuildsWorkspace;

    private function rolesUrl($workspace): string
    {
        return "/api/v1/workspaces/{$workspace->id}/roles";
    }

    private function permissionUrl($workspace, $role): string
    {
        return "/api/v1/workspaces/{$workspace->id}/roles/{$role->id}/permissions";
    }

    private function makeRole($workspace, string $name): Role
    {
        return Role::create([
            'workspace_id' => $workspace->id,
            'name' => $name,
            'label' => $name,
        ]);
    }

    private function permissionId(string $slug): int
    {
        return DB::table('permissions')->where('slug', $slug)->value('id');
    }

    // ───────── ساخت نقش (storeRole) ─────────

    public function test_owner_can_create_role_with_permissions(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        Sanctum::actingAs($owner);

        $this->postJson($this->rolesUrl($workspace), [
            'name' => 'Developer',
            'label' => 'توسعه‌دهنده',
            'permissions' => [$this->permissionId('edit_task')],
        ])->assertSuccessful();

        $this->assertDatabaseHas('roles', [
            'workspace_id' => $workspace->id,
            'name' => 'Developer',
        ]);
    }

    public function test_user_with_manage_roles_can_create_role(): void
    {
        [, $workspace] = $this->makeWorkspace();
        $admin = $this->makeMember($workspace, ['manage_roles']);
        Sanctum::actingAs($admin);

        $this->postJson($this->rolesUrl($workspace), [
            'name' => 'Reviewer',
            'label' => 'بازبین',
            'permissions' => [$this->permissionId('view_task')],
        ])->assertSuccessful();

        $this->assertDatabaseHas('roles', ['workspace_id' => $workspace->id, 'name' => 'Reviewer']);
    }

    public function test_user_without_manage_roles_cannot_create_role(): void
    {
        [, $workspace] = $this->makeWorkspace();
        $viewer = $this->makeMember($workspace, ['view_task']);
        Sanctum::actingAs($viewer);

        $this->postJson($this->rolesUrl($workspace), [
            'name' => 'Hack',
            'label' => 'hack',
            'permissions' => [$this->permissionId('view_task')],
        ])->assertForbidden();

        $this->assertDatabaseMissing('roles', ['name' => 'Hack']);
    }

    public function test_role_name_must_be_unique_within_workspace(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $this->makeRole($workspace, 'Developer');
        Sanctum::actingAs($owner);

        $this->postJson($this->rolesUrl($workspace), [
            'name' => 'Developer',
            'label' => 'تکراری',
            'permissions' => [$this->permissionId('view_task')],
        ])->assertJsonValidationErrors(['name']);
    }

    public function test_same_role_name_is_allowed_in_another_workspace(): void
    {
        [$ownerA, $workspaceA] = $this->makeWorkspace();
        $this->makeRole($workspaceA, 'Developer');

        [$ownerB, $workspaceB] = $this->makeWorkspace();
        Sanctum::actingAs($ownerB);

        $this->postJson($this->rolesUrl($workspaceB), [
            'name' => 'Developer',
            'label' => 'توسعه‌دهنده',
            'permissions' => [$this->permissionId('view_task')],
        ])->assertSuccessful();
    }

    // ───────── لیست نقش‌ها (roles) ─────────

    public function test_owner_sees_roles_of_own_workspace(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $this->makeRole($workspace, 'Manager');
        Sanctum::actingAs($owner);

        $this->getJson($this->rolesUrl($workspace))
            ->assertSuccessful()
            ->assertJsonFragment(['name' => 'Manager']);
    }
    public function test_roles_list_does_not_include_other_workspace_roles(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        [, $otherWorkspace] = $this->makeWorkspace();
        $this->makeRole($otherWorkspace, 'SecretRole');
        Sanctum::actingAs($owner);

        $this->getJson($this->rolesUrl($workspace))
            ->assertSuccessful()
            ->assertJsonMissing(['name' => 'SecretRole']);
    }

    public function test_user_outside_workspace_cannot_list_roles(): void
    {
        [, $workspace] = $this->makeWorkspace();
        $outsider = User::factory()->create();
        Sanctum::actingAs($outsider);

        $this->getJson($this->rolesUrl($workspace))->assertForbidden();
    }

    // ───────── تغییر مجوزهای نقش (syncPermissions) ─────────

    public function test_owner_can_sync_permissions_for_role(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = $this->makeRole($workspace, 'Editor');
        $newPermission = $this->permissionId('delete_task');
        Sanctum::actingAs($owner);

        $this->postJson($this->permissionUrl($workspace, $role), [
            'permissions' => [$newPermission],
        ])->assertSuccessful();

        $this->assertDatabaseHas('role_permissions', [
            'workspace_id' => $workspace->id,
            'role_id' => $role->id,
            'permission_id' => $newPermission,
        ]);
    }

    public function test_sync_replaces_old_permissions(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = $this->makeRole($workspace, 'Editor');
        $oldPermission = $this->permissionId('edit_task');
        $newPermission = $this->permissionId('delete_task');

        DB::table('role_permissions')->insert([
            'workspace_id' => $workspace->id,
            'role_id' => $role->id,
            'permission_id' => $oldPermission,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($owner);

        $this->postJson($this->permissionUrl($workspace, $role), [
            'permissions' => [$newPermission],
        ])->assertSuccessful();

        $this->assertDatabaseMissing('role_permissions', [
            'role_id' => $role->id,
            'permission_id' => $oldPermission,
        ]);
    }

    public function test_user_with_manage_roles_can_sync_permissions(): void
    {
        [, $workspace] = $this->makeWorkspace();
        $role = $this->makeRole($workspace, 'Editor');
        $admin = $this->makeMember($workspace, ['manage_roles']);
        Sanctum::actingAs($admin);

        $this->postJson($this->permissionUrl($workspace, $role), [
            'permissions' => [$this->permissionId('view_task')],
        ])->assertSuccessful();
    }

    public function test_user_without_manage_roles_cannot_sync_permissions(): void
    {
        [, $workspace] = $this->makeWorkspace();
        $role = $this->makeRole($workspace, 'Editor');
        $viewer = $this->makeMember($workspace, ['view_task']);
        $permission = $this->permissionId('delete_task');
        Sanctum::actingAs($viewer);

        $this->postJson($this->permissionUrl($workspace, $role), [
            'permissions' => [$permission],
        ])->assertForbidden();

        $this->assertDatabaseMissing('role_permissions', [
            'role_id' => $role->id,
            'permission_id' => $permission,
        ]);
    }

    public function test_role_from_another_workspace_cannot_be_synced(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        [, $otherWorkspace] = $this->makeWorkspace();
        $foreignRole = $this->makeRole($otherWorkspace, 'Foreign');
        Sanctum::actingAs($owner);

        $this->postJson($this->permissionUrl($workspace, $foreignRole), [
            'permissions' => [$this->permissionId('delete_task')],
        ])->assertNotFound();

        $this->assertDatabaseMissing('role_permissions', [
            'role_id' => $foreignRole->id,
        ]);
    }
}
