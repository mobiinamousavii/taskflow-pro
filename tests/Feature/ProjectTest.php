<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Project;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Concerns\BuildsWorkspace;

class ProjectTest extends TestCase
{
    use RefreshDatabase, BuildsWorkspace;


    public function test_owner_sees_own_projects_in_workspace(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $this->makeProject($workspace, $owner, 'Alpha');
        Sanctum::actingAs($owner);

        $this->getJson("/api/v1/workspaces/{$workspace->id}/projects")
            ->assertSuccessful()
            ->assertJsonCount(1, 'data');
    }

    public function test_project_not_visible_to_user_outside_it(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $this->makeProject($workspace, $owner, 'Alpha');
        $outsider = $this->makeMember($workspace, ['view_projects']);
        Sanctum::actingAs($outsider);

        $this->getJson("/api/v1/workspaces/{$workspace->id}/projects")
            ->assertSuccessful()
            ->assertJsonCount(0, 'data');
    }


    public function test_owner_can_create_project_in_workspace(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/workspaces/{$workspace->id}/projects", [
            'name' => 'پروژه تستی اول',
            'description' => 'توضیحات پروژه تستی',
            'start_date' => now()->toDateString(),
            'deadline' => now()->addDays(10)->toDateString(),
        ]);

        $response->assertSuccessful()
            ->assertJson([
                'message' => 'پروژه با موفقیت ایجاد شد.',
            ]);

        $this->assertDatabaseHas('projects', [
            'workspace_id' => $workspace->id,
            'name' => 'پروژه تستی اول',
        ]);
    }

    public function test_project_creation_generates_default_statuses(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        Sanctum::actingAs($owner);

        $this->postJson("/api/v1/workspaces/{$workspace->id}/projects", [
            'name' => 'پروژه بررسی ستون‌ها',
            'start_date' => now()->toDateString(),
            'deadline' => now()->addDays(5)->toDateString(),
        ])->assertSuccessful();

        $project = Project::where('name', 'پروژه بررسی ستون‌ها')->firstOrFail();

        foreach (['backlog', 'todo', 'inprogress', 'review', 'done'] as $statusName) {
            $this->assertDatabaseHas('project_statuses', [
                'project_id' => $project->id,
                'name' => $statusName,
            ]);
        }
    }

    public function test_user_with_permission_can_create_project(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $member = $this->makeMember($workspace, ['create_projects']);
        Sanctum::actingAs($member);

        $this->postJson("/api/v1/workspaces/{$workspace->id}/projects", [
            'name' => 'پروژه تست',
            'start_date' => now()->toDateString(),
            'deadline' => now()->addDays(5)->toDateString(),
        ])->assertSuccessful();

        $project = Project::where('name', 'پروژه تست')->firstOrFail();

        $this->assertDatabaseHas('project_users', [
            'project_id' => $project->id,
            'user_id' => $member->id,
        ]);
    }

    public function test_user_without_permission_cannot_create_project(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $member = $this->makeMember($workspace, ['view_projects']);
        Sanctum::actingAs($member);

        $this->postJson("/api/v1/workspaces/{$workspace->id}/projects", [
            'name' => 'پروژه غیرمجاز',
            'start_date' => now()->toDateString(),
            'deadline' => now()->addDays(5)->toDateString(),
        ])->assertStatus(403);

        $this->assertDatabaseMissing('projects', [
            'workspace_id' => $workspace->id,
            'name' => 'پروژه غیرمجاز',
        ]);
    }

    public function test_cannot_create_project_with_duplicate_name_in_workspace(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        Sanctum::actingAs($owner);

        Project::factory()->create([
            'workspace_id' => $workspace->id,
            'name' => 'پروژه تکراری',
        ]);

        $response = $this->postJson("/api/v1/workspaces/{$workspace->id}/projects", [
            'name' => 'پروژه تکراری',
            'start_date' => now()->toDateString(),
            'deadline' => now()->addDays(5)->toDateString(),
        ]);

        $response->assertStatus(422);
    }

    public function test_deadline_must_be_after_start_date(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        Sanctum::actingAs($owner);

        $this->postJson("/api/v1/workspaces/{$workspace->id}/projects", [
            'name' => 'پروژه',
            'start_date' => now()->addDays(5)->toDateString(),
            'deadline' => now()->toDateString(),
        ])->assertJsonValidationErrors(['deadline']);
    }
}
