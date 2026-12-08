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

    // متد کمکی برای ساخت رول و پرمیشن
    protected function createUserWithPermission($workspace, $permissionName)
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

    // لیست ورک اسپیس های کاربران
    public function test_user_can_get_list_of_their_workspaces()
    {
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create(['owner_id' => $user->id]);
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $workspace->users()->attach($user->id, ['role_id' => $role->id]);

        Sanctum::actingAs($user);
        $response = $this->getJson('/api/v1/workspaces');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => [
                    '*' => ['id', 'name', 'projects_count'],
                ],
            ]);
    }

    // استور ورک اسپیس و اینکه نقش مالک درست اجرا میشه یا نه
    public function test_user_can_create_workspace_and_assigned_as_owner()
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);
        $response = $this->postJson('/api/v1/workspaces', [
            'name' => 'پروژه جدید من',
            'description' => 'توضیحات تست',
        ]);

        $response->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('workspaces', [
            'name' => 'پروژه جدید من',
            'owner_id' => $user->id,
        ]);

        $workspace = Workspace::where('name', 'پروژه جدید من')->first();
        $this->assertDatabaseHas('roles', [
            'workspace_id' => $workspace->id,
            'name' => 'owner',
        ]);
    }

    // وقتی اسم فرستاده نشه، اسم پیش‌فرض «ورک اسپیس جدید» ثبت میشه
    public function test_create_workspace_uses_default_name_when_name_is_missing()
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);
        $response = $this->postJson('/api/v1/workspaces', [
            'description' => 'بدون نام',
        ]);

        $response->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('workspaces', [
            'name' => 'ورک اسپیس جدید',
            'description' => 'بدون نام',
            'owner_id' => $user->id,
        ]);
    }

    // کاربر این پرمیشنو داره
    public function test_user_with_permission_can_view_workspace()
    {
        $workspace = Workspace::factory()->create();
        $user = $this->createUserWithPermission($workspace, 'view_workspaces');

        Sanctum::actingAs($user);
        $response = $this->getJson("/api/v1/workspaces/{$workspace->id}");

        $response->assertStatus(200);
    }

    // کاربر عضو ورک اسپیسه ولی این پرمیشنو نداره
    public function test_user_without_permission_cannot_view_workspace()
    {
        $workspace = Workspace::factory()->create();
        $user = User::factory()->create();
        $workspace->users()->attach($user->id, ['role_id' => Role::factory()->create(['workspace_id' => $workspace->id])->id]);

        Sanctum::actingAs($user);
        $response = $this->getJson("/api/v1/workspaces/{$workspace->id}");

        $response->assertStatus(403);
    }

    public function test_user_with_permission_can_update_workspace()
    {
        $workspace = Workspace::factory()->create();
        $user = $this->createUserWithPermission($workspace, 'edit_workspaces');

        Sanctum::actingAs($user);
        $response = $this->putJson("/api/v1/workspaces/{$workspace->id}", [
            'name' => 'اسم جدید',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('workspaces', ['id' => $workspace->id, 'name' => 'اسم جدید']);
    }

    public function test_user_without_permission_cannot_update_workspace()
    {
        $workspace = Workspace::factory()->create();
        $user = User::factory()->create();
        $workspace->users()->attach($user->id, ['role_id' => Role::factory()->create(['workspace_id' => $workspace->id])->id]);

        Sanctum::actingAs($user);
        $response = $this->putJson("/api/v1/workspaces/{$workspace->id}", [
            'name' => 'اسم هک شده',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('workspaces', ['id' => $workspace->id, 'name' => 'اسم هک شده']);
    }

    public function test_user_with_permission_can_delete_workspace()
    {
        $workspace = Workspace::factory()->create();
        $user = $this->createUserWithPermission($workspace, 'delete_workspaces');

        Sanctum::actingAs($user);
        $response = $this->deleteJson("/api/v1/workspaces/{$workspace->id}");

        $response->assertStatus(200);
        $this->assertDatabaseMissing('workspaces', ['id' => $workspace->id]);
    }

    public function test_user_without_permission_cannot_delete_workspace()
    {
        $workspace = Workspace::factory()->create();
        $user = User::factory()->create();
        $workspace->users()->attach($user->id, ['role_id' => Role::factory()->create(['workspace_id' => $workspace->id])->id]);

        Sanctum::actingAs($user);
        $response = $this->deleteJson("/api/v1/workspaces/{$workspace->id}");

        $response->assertStatus(403);
        $this->assertDatabaseHas('workspaces', ['id' => $workspace->id]);
    }

    // کاربر با پرمیشن لیست اعضارو ببینه
    public function test_authorized_user_can_view_workspace_members()
    {
        $workspace = Workspace::factory()->create();
        $user = $this->createUserWithPermission($workspace, 'view_workspaces');

        Sanctum::actingAs($user);
        $response = $this->getJson("/api/v1/workspaces/{$workspace->id}/members");

        $response->assertStatus(200)
            ->assertJsonStructure(['status', 'data']);
    }

    // کاربر با پرمیشن بتونه عضو بیاره داخل ورک اسپیس
    public function test_user_with_permission_can_add_member_to_workspace()
    {
        $workspace = Workspace::factory()->create();
        $admin = $this->createUserWithPermission($workspace, 'add_member');

        $role = Role::factory()->create(['workspace_id' => $workspace->id, 'name' => 'member']);
        $userToAdd = User::factory()->create();

        Sanctum::actingAs($admin);
        $response = $this->postJson("/api/v1/workspaces/{$workspace->id}/members", [
            'email' => $userToAdd->email,
            'role_id' => $role->id,
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('workspace_users', [
            'workspace_id' => $workspace->id,
            'user_id' => $userToAdd->id,
            'role_id' => $role->id,
        ]);
    }

    public function test_user_without_permission_cannot_add_member_to_workspace()
    {
        $workspace = Workspace::factory()->create();
        $normalUser = User::factory()->create();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $workspace->users()->attach($normalUser->id, ['role_id' => $role->id]);
        $userToAdd = User::factory()->create();

        Sanctum::actingAs($normalUser);
        $response = $this->postJson("/api/v1/workspaces/{$workspace->id}/members", [
            'email' => $userToAdd->email,
            'role_id' => $role->id,
        ]);

        $response->assertStatus(403);
    }

    // اگه رول فرستاده شده داخل ورک اسپیس نباشه
    public function test_user_cannot_add_invalid_role_to_workspace()
    {
        $workspace = Workspace::factory()->create();
        $otherWorkspace = Workspace::factory()->create();
        $admin = $this->createUserWithPermission($workspace, 'add_member');
        $otherRole = Role::factory()->create(['workspace_id' => $otherWorkspace->id]);
        $userToAdd = User::factory()->create();

        Sanctum::actingAs($admin);
        $response = $this->postJson("/api/v1/workspaces/{$workspace->id}/members", [
            'email' => $userToAdd->email,
            'role_id' => $otherRole->id,
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'message' => 'رول مشخص شده برای این ورک اسپیس معتبر نیست',
            ]);
    }

    // کاربری که عضوه دوباره بخاد عضو شه
    public function test_user_cannot_add_duplicate_member_to_workspace()
    {
        $workspace = Workspace::factory()->create();
        $admin = $this->createUserWithPermission($workspace, 'add_member');
        $role = Role::factory()->create(['workspace_id' => $workspace->id, 'name' => 'member']);
        $existingMember = User::factory()->create();
        $workspace->users()->attach($existingMember->id, ['role_id' => $role->id]);

        Sanctum::actingAs($admin);
        $response = $this->postJson("/api/v1/workspaces/{$workspace->id}/members", [
            'email' => $existingMember->email,
            'role_id' => $role->id,
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'message' => 'این کاربر قبلاً عضو ورک‌اسپیس شده است.',
            ]);
    }

    public function test_authorized_user_can_view_workspace_roles()
    {
        $workspace = Workspace::factory()->create();
        $admin = $this->createUserWithPermission($workspace, 'manage_roles');

        Sanctum::actingAs($admin);
        $response = $this->getJson("/api/v1/workspaces/{$workspace->id}/roles");

        $response->assertStatus(200)
            ->assertJsonStructure(['status', 'data']);
    }

    // کاربر بدونه پرمیشن نتونه لیست رولارو ببینه
    public function test_unauthorized_user_cannot_view_workspace_roles()
    {
        $workspace = Workspace::factory()->create();
        $normalUser = User::factory()->create();
        $workspace->users()->attach($normalUser->id, ['role_id' => Role::factory()->create(['workspace_id' => $workspace->id])->id]);

        Sanctum::actingAs($normalUser);
        $response = $this->getJson("/api/v1/workspaces/{$workspace->id}/roles");

        $response->assertStatus(403);
    }

    // با پرمیشن نقش جدید بسازه
    public function test_user_with_permission_can_store_role_in_workspace()
    {
        $workspace = Workspace::factory()->create();
        $admin = $this->createUserWithPermission($workspace, 'manage_roles');

        $permission = Permission::firstOrCreate(['name' => 'task-create'], ['slug' => 'task-create']);

        Sanctum::actingAs($admin);
        $response = $this->postJson("/api/v1/workspaces/{$workspace->id}/roles", [
            'name' => 'project_manager',
            'label' => 'مدیر پروژه',
            'permissions' => [$permission->id],
        ]);

        $response->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('roles', [
            'workspace_id' => $workspace->id,
            'name' => 'project_manager',
            'label' => 'مدیر پروژه',
        ]);

        $role = Role::where('workspace_id', $workspace->id)->where('name', 'project_manager')->first();
        $this->assertDatabaseHas('role_permissions', [
            'workspace_id' => $workspace->id,
            'role_id' => $role->id,
            'permission_id' => $permission->id,
        ]);
    }

    public function test_user_without_permission_cannot_store_role_in_workspace()
    {
        $workspace = Workspace::factory()->create();
        $normalUser = User::factory()->create();
        $workspace->users()->attach($normalUser->id, ['role_id' => Role::factory()->create(['workspace_id' => $workspace->id])->id]);
        $permission = Permission::firstOrCreate(['name' => 'task-create'], ['slug' => 'task-create']);

        Sanctum::actingAs($normalUser);
        $response = $this->postJson("/api/v1/workspaces/{$workspace->id}/roles", [
            'name' => 'hacker_role',
            'permissions' => [$permission->id],
        ]);

        $response->assertStatus(403);
    }

    // ساختن رول تکراری تو ورک اسپیس
    public function test_user_cannot_create_duplicate_role_in_same_workspace()
    {
        $workspace = Workspace::factory()->create();
        $admin = $this->createUserWithPermission($workspace, 'manage_roles');

        $permission = Permission::firstOrCreate(['name' => 'task-create'], ['slug' => 'task-create']);

        Role::create([
            'workspace_id' => $workspace->id,
            'name' => 'tester',
            'label' => 'تستر',
        ]);

        Sanctum::actingAs($admin);
        $response = $this->postJson("/api/v1/workspaces/{$workspace->id}/roles", [
            'name' => 'tester',
            'label' => 'تستر',
            'permissions' => [$permission->id],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    // اگه ساختن رول بدون پرمیشن باشه خطای ولیدیت میگیره
    public function test_store_role_fails_validation_without_permissions()
    {
        $workspace = Workspace::factory()->create();
        $admin = $this->createUserWithPermission($workspace, 'manage_roles');

        Sanctum::actingAs($admin);
        $response = $this->postJson("/api/v1/workspaces/{$workspace->id}/roles", [
            'name' => 'no_perm_role',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['permissions']);
    }

    // اینا مربوط به رول کنترلر و رول پرمیشن کنترلرن
    // استور و ایندکس رول
    public function test_role_controller_can_store_and_list_workspace_roles()
    {
        $workspace = Workspace::factory()->create();
        $user = $this->createUserWithPermission($workspace, 'manage_roles');
        $permission = Permission::firstOrCreate(['name' => 'task-view'], ['slug' => 'task-view']);

        Sanctum::actingAs($user);
        $storeResponse = $this->postJson("/api/v1/workspaces/{$workspace->id}/roles", [
            'name' => 'viewer_role',
            'label' => 'مشاهده‌گر',
            'permissions' => [$permission->id],
        ]);

        $storeResponse->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('roles', [
            'workspace_id' => $workspace->id,
            'name' => 'viewer_role',
        ]);

        $role = Role::where('workspace_id', $workspace->id)->where('name', 'viewer_role')->first();
        $this->assertDatabaseHas('role_permissions', [
            'workspace_id' => $workspace->id,
            'role_id' => $role->id,
            'permission_id' => $permission->id,
        ]);

        $indexResponse = $this->getJson("/api/v1/workspaces/{$workspace->id}/roles");
        $indexResponse->assertStatus(200)
            ->assertJson(['status' => 'success']);
    }

    // تست جایگزین شدن پرمیشن های جدید بجای قبلی
    public function test_sync_permissions_replaces_old_permissions_for_role_in_workspace(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $admin = $this->makeMember($workspace, ['manage_roles']);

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

        $this->postJson(
            "/api/v1/workspaces/{$workspace->id}/roles/{$role->id}/permissions",
            ['permissions' => [$newPermission->id]]
        )->assertStatus(200)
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