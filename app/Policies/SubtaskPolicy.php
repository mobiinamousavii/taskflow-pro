<?php

namespace App\Policies;

use App\Models\User;
use App\Models\subtask;
use App\Models\task;
use Illuminate\Auth\Access\Response;

class SubtaskPolicy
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
    public function view(User $user, task $task): bool
    {
        $project = $task->project;
        return $user->hasWorkspacePermission($project->workspace, 'view_subtask')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user, task $task): bool
    {
        $project = $task->project;
        return $user->hasWorkspacePermission($project->workspace, 'create_subtask')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can update the model.
     */
    // public function update(User $user, subtask $subtask): bool
    // {
    //     $project = $subtask->task->project;
    //     return $user->hasWorkspacePermission($project->workspace, 'update_subtask')
    //         && $project->hasMember($user);
    // }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, subtask $subtask): bool
    {
        $project = $subtask->task->project;
        return $user->hasWorkspacePermission($project->workspace, 'delete_subtask')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, subtask $subtask): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, subtask $subtask): bool
    {
        return false;
    }
}
