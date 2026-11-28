<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoleTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function owner_can_create_a_role_with_permissions()
    {
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->create(['owner_id' => $owner->id]);

        $perm = DB::table('permissions')->insertGetId([
            'name' => 'task-create',
            'created_at' => now(),
            'updated_at' => now()
        ]);

        $response = $this->actingAs($owner)->postJson("/api/v1/workspaces/{$workspace->id}/roles", [
            'name' => 'Developer',
            'label' => 'توسعه‌دهنده',
            'permissions' => [$perm]
        ]);

        $response->assertStatus(200);
        
        $this->assertDatabaseHas('roles', [
            'workspace_id' => $workspace->id,
            'name' => 'Developer'
        ]);
    }

    /** @test */
    public function role_name_must_be_unique_within_the_same_workspace()
    {
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->create(['owner_id' => $owner->id]);

        $perm = DB::table('permissions')->insertGetId([
            'name' => 'task-create',
            'created_at' => now(),
            'updated_at' => now()
        ]);

        Role::create([
            'workspace_id' => $workspace->id,
            'name' => 'Developer',
            'label' => 'دولوپر'
        ]);

        // تلاش برای ساخت رول دوم با همین اسم تو همون ورک‌اسپیس
        $response = $this->actingAs($owner)->postJson("/api/v1/workspaces/{$workspace->id}/roles", [
            'name' => 'Developer',
            'label' => 'تکراری',
            'permissions' => [$perm]
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name']);
    }

    /** @test */
    public function owner_can_get_list_of_workspace_roles()
    {
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->create(['owner_id' => $owner->id]);

        Role::create([
            'workspace_id' => $workspace->id,
            'name' => 'Manager',
            'label' => 'مدیر'
        ]);

        $response = $this->actingAs($owner)->getJson("/api/v1/workspaces/{$workspace->id}/roles");

        $response->assertStatus(200);
        $response->assertJsonFragment(['name' => 'Manager']);
    }

    /** @test */
    public function owner_can_sync_permissions_for_a_role()
    {
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->create(['owner_id' => $owner->id]);
        
        $role = Role::create([
            'workspace_id' => $workspace->id,
            'name' => 'Editor',
            'label' => 'ویرایشگر'
        ]);

        $newPerm = DB::table('permissions')->insertGetId([
            'name' => 'task-delete',
            'created_at' => now(),
            'updated_at' => now()
        ]);

        $response = $this->actingAs($owner)->postJson("/api/v1/workspaces/{$workspace->id}/roles/{$role->id}/permissions", [
            'permissions' => [$newPerm]
        ]);

        $response->assertStatus(200);
        
        // بررسی اینکه پرمیشن جدید تو جدول واسط ثبت شده 
        $this->assertDatabaseHas('role_permissions', [
            'workspace_id' => $workspace->id,
            'role_id' => $role->id,
            'permission_id' => $newPerm
        ]);
    }
}