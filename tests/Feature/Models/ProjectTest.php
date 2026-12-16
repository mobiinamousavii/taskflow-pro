<?php

namespace Tests\Feature\Models;

use App\Models\project;
use App\Models\project_status;
use App\Models\Task;
use App\Models\User;
use App\Models\workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    private User $workspaceOwner;
    private User $projectCreator;
    private workspace $workspace;
    private project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspaceOwner = User::factory()->create();
        $this->projectCreator = User::factory()->create();

        $this->workspace = new workspace();
        $this->workspace->forceFill([
            'name'     => 'Main Workspace',
            'owner_id' => $this->workspaceOwner->id,
        ]);
        $this->workspace->save();

        $this->project = new project();
        $this->project->forceFill([
            'workspace_id' => $this->workspace->id,
            'name'         => 'Core Platform',
            'created_by'   => $this->projectCreator->id,
            'start_date'   => '2026-11-01',
            'deadline'     => '2026-12-15',
        ]);
        $this->project->save();
    }

    // RELATIONSHIPS

    public function test_project_belongs_to_workspace(): void
    {
        $this->assertTrue($this->project->workspace->is($this->workspace));
    }

    public function test_project_has_many_statuses(): void
    {
        $status = new project_status();
        $status->forceFill([
            'project_id' => $this->project->id,
            'name'       => 'todo',
        ]);
        $status->save();

        $this->assertCount(1, $this->project->status);
        $this->assertTrue($this->project->status->first()->is($status));
    }

    public function test_project_has_many_tasks(): void
    {
        $status = new project_status();
        $status->forceFill([
            'project_id' => $this->project->id,
            'name'       => 'todo',
        ]);
        $status->save();

        $task = new Task();
        $task->forceFill([
            'project_id' => $this->project->id,
            'status_id'  => $status->id,
            'creator_id' => $this->projectCreator->id,
            'title'      => 'Setup Auth',
        ]);
        $task->save();

        $this->assertCount(1, $this->project->tasks);
        $this->assertTrue($this->project->tasks->first()->is($task));
    }

    public function test_project_members_and_users_include_pivot_role_and_timestamps(): void
    {
        $member = User::factory()->create();
        $roleId = DB::table('roles')->insertGetId([
            'workspace_id' => $this->workspace->id,
            'name' => 'member_role',
            'label' => 'member role',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->project->users()->attach($member->id, ['role_id' => $roleId]);

        $attachedMember = $this->project->members()->where('users.id', $member->id)->first();
        $attachedUser = $this->project->users()->where('users.id', $member->id)->first();

        $this->assertNotNull($attachedMember);
        $this->assertNotNull($attachedUser);
        $this->assertEquals($roleId, $attachedMember->pivot->role_id);
        $this->assertNotNull($attachedMember->pivot->created_at);
    }

    // CASTS

    public function test_start_date_and_deadline_are_cast_to_carbon_dates(): void
    {
        $this->assertInstanceOf(Carbon::class, $this->project->start_date);
        $this->assertInstanceOf(Carbon::class, $this->project->deadline);
        $this->assertSame('2026-11-01', $this->project->start_date->toDateString());
        $this->assertSame('2026-12-15', $this->project->deadline->toDateString());
    }

    //  HAS MEMBER

    public function test_has_member_returns_true_for_workspace_owner_and_project_attached_creator(): void
    {
        $this->assertTrue($this->project->hasMember($this->workspaceOwner));
        $this->assertFalse($this->project->hasMember($this->projectCreator));

        $roleId = DB::table('roles')->insertGetId([
            'workspace_id' => $this->project->workspace_id,
            'name' => 'creator_role',
            'label' => 'Creator Role',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->project->users()->attach($this->projectCreator->id, ['role_id' => $roleId]);
        $this->assertTrue($this->project->fresh()->hasMember($this->projectCreator));
    }
    public function test_has_member_returns_true_for_attached_project_user(): void
    {
        $member = User::factory()->create();
        $roleId = DB::table('roles')->insertGetId([
            'workspace_id' => $this->workspace->id,
            'name' => 'member_role',
            'label' => 'member role',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->project->users()->attach($member->id, ['role_id' => $roleId]);

        $this->assertTrue($this->project->hasMember($member));
    }

    public function test_has_member_returns_false_for_unrelated_user(): void
    {
        $stranger = User::factory()->create();

        $this->assertFalse($this->project->hasMember($stranger));
    }
}
