<?php

namespace App\Policies;

use App\Models\task;
use App\Models\User;
use App\Models\task_dependencies;
use Illuminate\Auth\Access\Response;

class Task_dependencyPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, task_dependencies $taskDependencies): bool
    {
        return false;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user, task $task): bool
    {
        $project = $task->project;
        return $user->hasWorkspacePermission($project->workspace, 'create_task')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, task_dependencies $taskDependencies): bool
    {
        return false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, task_dependencies $taskDependencies): bool
    {
        $project = $taskDependencies->task->project;
        return $user->hasWorkspacePermission($project->workspace, 'delete_task')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, task_dependencies $taskDependencies): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, task_dependencies $taskDependencies): bool
    {
        return false;
    }
}
