<?php

namespace App\Policies;

use App\Models\User;
use App\Models\checklist;
use App\Models\task;
use Illuminate\Auth\Access\Response;

class ChecklistPolicy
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
    public function view(User $user, checklist $checklist): bool
    {
        return false;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user, task $task): bool
    {
        $project = $task->project;
        return $user->hasWorkspacePermission($project->workspace, 'create_checklist')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, checklist $checklist): bool
    {
        $project = $checklist->task->project;
        return $user->hasWorkspacePermission($project->workspace, 'edit_checklist')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, checklist $checklist): bool
    {
        $project = $checklist->task->project;
        return $user->hasWorkspacePermission($project->workspace, 'delete_checklist')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, checklist $checklist): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, checklist $checklist): bool
    {
        return false;
    }
}
