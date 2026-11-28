<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    public function viewAny(User $user, Project $project): bool
    {
        return $user->hasWorkspacePermission($project->workspace, 'view_task')
            && $project->hasMember($user);
    }


    public function create(User $user, Project $project): bool
    {
        return $user->hasWorkspacePermission($project->workspace, 'create_task')
            && $project->hasMember($user);
    }

    public function view(User $user, Task $task): bool
    {
        return $user->hasWorkspacePermission($task->project->workspace, 'view_task')
            && $task->project->hasMember($user);
    }

    // ویرایش، جابه‌جایی، و تغییر زیرمجموعه‌های تسک
    public function update(User $user, Task $task): bool
    {
        return $user->hasWorkspacePermission($task->project->workspace, 'edit_task')
            && $task->project->hasMember($user);
    }

    public function delete(User $user, Task $task): bool
    {
        return $user->hasWorkspacePermission($task->project->workspace, 'delete_task')
            && $task->project->hasMember($user);
    }
}