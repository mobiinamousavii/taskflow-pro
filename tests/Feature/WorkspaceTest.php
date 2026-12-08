<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsWorkspace;
use Tests\TestCase;

class WorkspaceTest extends TestCase
{
    use RefreshDatabase, BuildsWorkspace;

    // ساخت کاربر عادی  با پرمیشن مشخص در ورک‌اسپیس
    protected function memberWithPermission(Workspace $workspace, string $permissionName): User
    {
        $user = User::factory()->create();

        $permission = Permission::firstOrCreate(
            ['name' => $permissionName],
            ['slug' => $permissionName]
        );

        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $role->permissions()->attach($permission->id, ['workspace_id' => $workspace->id]);
        $workspace->users()->attach($user->id, ['role_id' => $role->id]);

        return $user;
    }

    // ساخت کاربر عضو بدون پرمیشن
    protected function memberWithoutPermission(Workspace $workspace): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $workspace->users()->attach($user->id, ['role_id' => $role->id]);

        return $user;
    }

    // 1. index: لیست ورک‌اسپیس‌های خود کاربر (بدون نمایش ورک‌اسپیس بقیه)
    public function test_user_gets_only_their_own_workspaces(): void
    {
        $user = User::factory()->create();
        $myWorkspace = Workspace::factory()->create();
        $role = Role::factory()->create(['workspace_id' => $myWorkspace->id]);
        $myWorkspace->users()->attach($user->id, ['role_id' => $role->id]);

        // ورک‌اسپیس دیگه ای که این کاربر عضوش نیست
        Workspace::factory()->create();

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/workspaces')
            ->assertStatus(200)
            ->assertJson(['status' => 'success'])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $myWorkspace->id);
    }

    // 2. store: ساخت ورک‌اسپیس و ثبت سازنده با نقش owner
    public function test_user_can_create_workspace_and_is_attached_as_owner(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);
        $this->postJson('/api/v1/workspaces', [
            'name' => 'پروژه جدید من',
            'description' => 'توضیحات تست',
        ])->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('workspaces', [
            'name' => 'پروژه جدید من',
            'description' => 'توضیحات تست',
            'owner_id' => $user->id,
        ]);

        $workspace = Workspace::where('name', 'پروژه جدید من')->first();
        $ownerRole = Role::where('workspace_id', $workspace->id)->where('name', 'owner')->first();

        $this->assertNotNull($ownerRole);
        $this->assertDatabaseHas('workspace_users', [
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'role_id' => $ownerRole->id,
        ]);
    }

    // 3. store: وقتی name ارسال نشه اسم دیفالت گذاشته میشه
    public function test_create_workspace_uses_default_name_when_name_is_missing(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);
        $this->postJson('/api/v1/workspaces', [
            'description' => 'بدون نام',
        ])->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('workspaces', [
            'name' => 'ورک اسپیس جدید',
            'description' => 'بدون نام',
            'owner_id' => $user->id,
        ]);
    }

    // 4. show: دیدن ورک‌اسپیس با پرمیشن، بدون پرمیشن و غیرعضو
    public function test_show_workspace_permissions(): void
    {
        $workspace = Workspace::factory()->create();
        $authorized = $this->memberWithPermission($workspace, 'view_workspaces');
        $unauthorized = $this->memberWithoutPermission($workspace);
        $stranger = User::factory()->create();

        Sanctum::actingAs($authorized);
        $this->getJson("/api/v1/workspaces/{$workspace->id}")
            ->assertStatus(200)
            ->assertJson(['status' => 'success']);

        Sanctum::actingAs($unauthorized);
        $this->getJson("/api/v1/workspaces/{$workspace->id}")->assertStatus(403);

        Sanctum::actingAs($stranger);
        $this->getJson("/api/v1/workspaces/{$workspace->id}")->assertStatus(403);
    }

    // 5. update: ویرایش ورک‌اسپیس با پرمیشن، بدون پرمیشن و غیرعضو
    public function test_update_workspace_permissions(): void
    {
        $workspace = Workspace::factory()->create();
        $authorized = $this->memberWithPermission($workspace, 'edit_workspaces');
        $unauthorized = $this->memberWithoutPermission($workspace);
        $stranger = User::factory()->create();

        Sanctum::actingAs($authorized);
        $this->putJson("/api/v1/workspaces/{$workspace->id}", ['name' => 'اسم جدید'])
            ->assertStatus(200)
            ->assertJson(['status' => 'success']);
        $this->assertDatabaseHas('workspaces', ['id' => $workspace->id, 'name' => 'اسم جدید']);

        Sanctum::actingAs($unauthorized);
        $this->putJson("/api/v1/workspaces/{$workspace->id}", ['name' => 'اسم هک شده'])
            ->assertStatus(403);

        Sanctum::actingAs($stranger);
        $this->putJson("/api/v1/workspaces/{$workspace->id}", ['name' => 'اسم هک شده'])
            ->assertStatus(403);
    }

    // 6. destroy: حذف ورک‌اسپیس با پرمیشن، بدون پرمیشن و غیرعضو
    public function test_delete_workspace_permissions(): void
    {
        $workspace = Workspace::factory()->create();
        $authorized = $this->memberWithPermission($workspace, 'delete_workspaces');
        $unauthorized = $this->memberWithoutPermission($workspace);
        $stranger = User::factory()->create();

        Sanctum::actingAs($unauthorized);
        $this->deleteJson("/api/v1/workspaces/{$workspace->id}")->assertStatus(403);

        Sanctum::actingAs($stranger);
        $this->deleteJson("/api/v1/workspaces/{$workspace->id}")->assertStatus(403);

        Sanctum::actingAs($authorized);
        $this->deleteJson("/api/v1/workspaces/{$workspace->id}")
            ->assertStatus(200)
            ->assertJson(['status' => 'success']);
        $this->assertDatabaseMissing('workspaces', ['id' => $workspace->id]);
    }

    // 7. members: لیست اعضای ورک‌اسپیس
    public function test_view_workspace_members_permissions(): void
    {
        $workspace = Workspace::factory()->create();
        $authorized = $this->memberWithPermission($workspace, 'view_workspaces');
        $unauthorized = $this->memberWithoutPermission($workspace);
        $stranger = User::factory()->create();

        Sanctum::actingAs($authorized);
        $this->getJson("/api/v1/workspaces/{$workspace->id}/members")
            ->assertStatus(200)
            ->assertJsonStructure(['status', 'data']);

        Sanctum::actingAs($unauthorized);
        $this->getJson("/api/v1/workspaces/{$workspace->id}/members")->assertStatus(403);

        Sanctum::actingAs($stranger);
        $this->getJson("/api/v1/workspaces/{$workspace->id}/members")->assertStatus(403);
    }

    // 8. addmember: افزودن عضو با role_id و بررسی خطاها
    public function test_add_member_to_workspace_and_validations(): void
    {
        $workspace = Workspace::factory()->create();
        $otherWorkspace = Workspace::factory()->create();

        $admin = $this->memberWithPermission($workspace, 'add_member');
        $unauthorized = $this->memberWithoutPermission($workspace);
        $stranger = User::factory()->create();

        $role = Role::factory()->create(['workspace_id' => $workspace->id, 'name' => 'member']);
        $otherRole = Role::factory()->create(['workspace_id' => $otherWorkspace->id]);
        $userToAdd = User::factory()->create();

        // کاربر بدون پرمیشن و غیرعضو نباید بتونن عضو اضافه کنن
        Sanctum::actingAs($unauthorized);
        $this->postJson("/api/v1/workspaces/{$workspace->id}/members", [
            'email' => $userToAdd->email,
            'role_id' => $role->id,
        ])->assertStatus(403);

        Sanctum::actingAs($stranger);
        $this->postJson("/api/v1/workspaces/{$workspace->id}/members", [
            'email' => $userToAdd->email,
            'role_id' => $role->id,
        ])->assertStatus(403);

        // افزودن موفق توسط کاربر دارای پرمیشن
        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/workspaces/{$workspace->id}/members", [
            'email' => $userToAdd->email,
            'role_id' => $role->id,
        ])->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('workspace_users', [
            'workspace_id' => $workspace->id,
            'user_id' => $userToAdd->id,
            'role_id' => $role->id,
        ]);

        // عضو تکراری
        $this->postJson("/api/v1/workspaces/{$workspace->id}/members", [
            'email' => $userToAdd->email,
            'role_id' => $role->id,
        ])->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'message' => 'این کاربر قبلاً عضو ورک‌اسپیس شده است.',
            ]);

        // رول متعلق به ورک‌اسپیس دیگه
        $anotherUser = User::factory()->create();
        $this->postJson("/api/v1/workspaces/{$workspace->id}/members", [
            'email' => $anotherUser->email,
            'role_id' => $otherRole->id,
        ])->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'message' => 'رول مشخص شده برای این ورک اسپیس معتبر نیست',
            ]);
    }

    // 9. roles: مشاهده لیست نقش‌های ورک‌اسپیس
    public function test_view_workspace_roles_permissions(): void
    {
        $workspace = Workspace::factory()->create();
        $admin = $this->memberWithPermission($workspace, 'manage_roles');
        $unauthorized = $this->memberWithoutPermission($workspace);
        $stranger = User::factory()->create();

        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/workspaces/{$workspace->id}/roles")
            ->assertStatus(200)
            ->assertJsonStructure(['status', 'data']);

        Sanctum::actingAs($unauthorized);
        $this->getJson("/api/v1/workspaces/{$workspace->id}/roles")->assertStatus(403);

        Sanctum::actingAs($stranger);
        $this->getJson("/api/v1/workspaces/{$workspace->id}/roles")->assertStatus(403);
    }

    // 10. storeRole: ساخت نقش جدید، جلوگیری از تکرار و بررسی پرمیشن
    public function test_store_role_in_workspace_and_validations(): void
    {
        $workspace = Workspace::factory()->create();
        $admin = $this->memberWithPermission($workspace, 'manage_roles');
        $unauthorized = $this->memberWithoutPermission($workspace);
        $permission = Permission::firstOrCreate(['name' => 'task-create'], ['slug' => 'task-create']);

        Sanctum::actingAs($unauthorized);
        $this->postJson("/api/v1/workspaces/{$workspace->id}/roles", [
            'name' => 'hacker_role',
            'permissions' => [$permission->id],
        ])->assertStatus(403);

        Sanctum::actingAs($admin);

        // ساخت موفق
        $this->postJson("/api/v1/workspaces/{$workspace->id}/roles", [
            'name' => 'project_manager',
            'label' => 'مدیر پروژه',
            'permissions' => [$permission->id],
        ])->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $role = Role::where('workspace_id', $workspace->id)->where('name', 'project_manager')->first();
        $this->assertNotNull($role);
        $this->assertDatabaseHas('role_permissions', [
            'workspace_id' => $workspace->id,
            'role_id' => $role->id,
            'permission_id' => $permission->id,
        ]);

        // نام تکراری در همین ورک‌اسپیس
        $this->postJson("/api/v1/workspaces/{$workspace->id}/roles", [
            'name' => 'project_manager',
            'permissions' => [$permission->id],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['name']);

        // بدون پرمیشن
        $this->postJson("/api/v1/workspaces/{$workspace->id}/roles", [
            'name' => 'no_perm_role',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['permissions']);
    }

    // 11. syncPermissions: جایگزین شدن پرمیشن‌های جدید به جای قبلی
    public function test_sync_permissions_replaces_old_permissions_for_role_in_workspace(): void
    {
        $workspace = Workspace::factory()->create();
        $admin = $this->memberWithPermission($workspace, 'manage_roles');
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);

        $oldPermission = Permission::firstOrCreate(['name' => 'old-perm'], ['slug' => 'old-perm']);
        $newPermission = Permission::firstOrCreate(['name' => 'new-perm'], ['slug' => 'new-perm']);

        DB::table('role_permissions')->insert([
            'workspace_id' => $workspace->id,
            'role_id' => $role->id,
            'permission_id' => $oldPermission->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/workspaces/{$workspace->id}/roles/{$role->id}/permissions", [
            'permissions' => [$newPermission->id],
        ])->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('role_permissions', [
            'workspace_id' => $workspace->id,
            'role_id' => $role->id,
            'permission_id' => $newPermission->id,
        ]);

        $this->assertDatabaseMissing('role_permissions', [
            'workspace_id' => $workspace->id,
            'role_id' => $role->id,
            'permission_id' => $oldPermission->id,
        ]);
    }
}