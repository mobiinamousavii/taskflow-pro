<?php

namespace Tests\Feature\Models;

use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Permission;
use App\Models\Project;
use App\Models\project_status;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $owner = User::factory()->create();
        $this->workspace = new Workspace();
        $this->workspace->forceFill([
            'name'     => 'Test Workspace',
            'owner_id' => $owner->id,
        ]);
        $this->workspace->save();
    }

    //  ATTRIBUTES & CASTS 

    public function test_password_and_remember_token_are_hidden_in_array_and_json(): void
    {
        $arrayData = $this->user->toArray();

        $this->assertArrayNotHasKey('password', $arrayData);
        $this->assertArrayNotHasKey('remember_token', $arrayData);
    }

    public function test_password_is_automatically_hashed(): void
    {
        $plain = 'secret-password-123';
        $u = User::factory()->create(['password' => $plain]);

        $this->assertNotSame($plain, $u->password);
        $this->assertTrue(password_verify($plain, $u->password));
    }

    //  RELATIONSHIPS

    public function test_user_workspaces_and_projects_relationships(): void
    {
        $role = new Role();
        $role->forceFill([
            'name'         => 'Member',
            'workspace_id' => $this->workspace->id,
        ]);
        $role->save();

        $this->user->workspaces()->attach($this->workspace->id, ['role_id' => $role->id]);

        $project = new Project();
        $project->forceFill([
            'workspace_id' => $this->workspace->id,
            'name'         => 'API Project',
            'created_by'   => $this->user->id,
            'start_date'   => now()->toDateString(),
            'deadline' => now()->addDays(7)->toDateString(),
        ]);
        $project->save();

        $this->user->projects()->attach($project->id , ['role_id' => $role->id]);

        $attachedWorkspace = $this->user->workspaces()->where('workspaces.id', $this->workspace->id)->first();

        $this->assertNotNull($attachedWorkspace);
        $this->assertEquals($role->id, $attachedWorkspace->pivot->role_id);
        $this->assertTrue($this->user->projects->contains($project));
    }

    public function test_user_has_many_comments_attachments_and_assigned_tasks(): void
    {
        $project = new Project();
        $project->forceFill([
            'workspace_id' => $this->workspace->id,
            'name'         => 'Task Project',
            'created_by'   => $this->user->id,
            'start_date'   => now()->toDateString(),
            'deadline' => now()->addDays(7)->toDateString(),
        ]);
        $project->save();

        $status = new project_status();
        $status->forceFill([
            'project_id' => $project->id,
            'name'       => 'todo',
        ]);
        $status->save();

        $task = new Task();
        $task->forceFill([
            'project_id'  => $project->id,
            'status_id'   => $status->id,
            'creator_id'  => $this->user->id,
            'assignee_id' => $this->user->id,
            'title'       => 'Assigned Task',
        ]);
        $task->save();

        $comment = new Comment();
        $comment->forceFill([
            'task_id' => $task->id,
            'user_id' => $this->user->id,
            'body'    => 'User comment',
        ]);
        $comment->save();

        $attachment = new Attachment();
        $attachment->forceFill([
            'task_id'       => $task->id,
            'user_id'       => $this->user->id,
            'original_name' => 'spec.pdf',
            'file_path'     => 'attachments/spec.pdf',
            'file_size'     => 256,
            'file_type'     => 'application/pdf',
        ]);
        $attachment->save();

        $this->assertCount(1, $this->user->tasks);
        $this->assertCount(1, $this->user->comment);
        $this->assertCount(1, $this->user->attachment);
    }

    // WORKSPACE PERMISSION 

    public function test_has_workspace_permission_returns_false_if_user_not_in_workspace(): void
    {
        $this->assertFalse($this->user->hasWorkspacePermission($this->workspace, 'view_projects'));
    }

    public function test_has_workspace_permission_returns_true_for_owner_role(): void
    {
        $ownerRole = new Role();
        $ownerRole->forceFill([
            'name'         => 'Owner',
            'workspace_id' => $this->workspace->id,
        ]);
        $ownerRole->save();

        $this->user->workspaces()->attach($this->workspace->id, ['role_id' => $ownerRole->id]);

        $this->assertTrue($this->user->hasWorkspacePermission($this->workspace, 'any_permission'));
    }

    public function test_has_workspace_permission_checks_singular_and_plural_slugs(): void
    {
        $editorRole = new Role();
        $editorRole->forceFill([
            'name'         => 'Editor',
            'workspace_id' => $this->workspace->id,
        ]);
        $editorRole->save();

        $permission = new Permission();
        $permission->forceFill([
            'name' => 'Manage Tasks',
            'slug' => Str::plural('manage_task'),
        ]);
        $permission->save();

        $this->user->workspaces()->attach($this->workspace->id, ['role_id' => $editorRole->id]);

        DB::table('role_permissions')->insert([
            'role_id'       => $editorRole->id,
            'permission_id' => $permission->id,
            'workspace_id'  => $this->workspace->id,
        ]);

        // هم با حالت مفرد و هم حالت جمع باید true برگردونه
        $this->assertTrue($this->user->hasWorkspacePermission($this->workspace, 'manage_task'));
        $this->assertTrue($this->user->hasWorkspacePermission($this->workspace, 'manage_tasks'));
        $this->assertFalse($this->user->hasWorkspacePermission($this->workspace, 'delete_workspace'));
    }
}
