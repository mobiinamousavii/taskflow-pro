<?php

namespace Tests\Concerns;

use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

trait BuildsWorkspace
{
    // مالک + ورک‌اسپیس + نقش owner
    protected function makeWorkspace(): array
    {
        $this->seed(PermissionSeeder::class);

        $owner = User::factory()->create();
        $workspace = Workspace::create([
            'owner_id' => $owner->id,
            'name' => 'ws',
            'description' => 'test workspace',
        ]);
        $role = Role::create(['workspace_id' => $workspace->id, 'name' => 'owner', 'label' => 'owner']);
        $workspace->users()->attach($owner->id, ['role_id' => $role->id]);

        return [$owner, $workspace];
    }

    // پروژه با ۵ ستون پیش‌فرض
    protected function makeProject(Workspace $workspace, User $owner): Project
    {
        $project = Project::create([
            'workspace_id' => $workspace->id,
            'name' => 'project',
            'status' => 'planning',
            'start_date' => now(),
            'deadline' => now()->addMonth(),
            'created_by' => $owner->id,
        ]);

        foreach (['backlog', 'todo', 'inprogress', 'review', 'done'] as $i => $name) {
            $project->status()->create([
                'name' => $name,
                'position' => $i + 1,
                'is_completed' => $name === 'done',
            ]);
        }

        $project->users()->attach($owner->id, ['role_id' => $workspace->users()->first()->pivot->role_id]);

        return $project;
    }

    // تسک (پیش‌فرض در اولین ستون، پوزیشن ۰)
    protected function makeTask(Project $project, User $creator, array $attrs = []): Task
    {
        return Task::create(array_merge([
            'project_id' => $project->id,
            'creator_id' => $creator->id,
            'status_id' => $project->status()->orderBy('position')->first()->id,
            'title' => 'task',
            'priority' => 'medium',
            'position' => 0,
        ], $attrs));
    }

    protected function makeMember(Workspace $workspace, array $permissions = [], ?Project $project = null): User
    {
        $user = User::factory()->create();

        $role = Role::create([
            'workspace_id' => $workspace->id,
            'name' => 'member-' . uniqid(),
            'label' => 'member',
        ]);

        if (DB::table('permissions')->count() === 0) {
            $this->seed(PermissionSeeder::class);
        }
        // اجازه‌ها را با slug پیدا کن و با workspace_id در role_permissions ثبت کن
        foreach (DB::table('permissions')->whereIn('slug', $permissions)->pluck('id') as $permissionId) {
            DB::table('role_permissions')->insert([
                'workspace_id' => $workspace->id,
                'role_id' => $role->id,
                'permission_id' => $permissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $workspace->users()->attach($user->id, ['role_id' => $role->id]);

        // اگخ پروژه داده شد، کاربر عضو پروژه هم میشه
        if ($project) {
            $project->users()->attach($user->id, ['role_id' => $role->id]);
        }

        return $user;
    }
}
