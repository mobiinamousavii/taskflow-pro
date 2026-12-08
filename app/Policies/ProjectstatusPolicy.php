<?php

namespace App\Policies;

use App\Models\project;
use App\Models\User;
use App\Models\project_status;
use Illuminate\Auth\Access\Response;

class ProjectstatusPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user, project $project): bool
    {
        return $user->hasWorkspacePermission($project->workspace, 'view_project')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can view the model.
     */
    // public function view(User $user): bool
    // {
    //     //
    // }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user, project $project): bool
    {
        return $user->hasWorkspacePermission($project->workspace, 'edit_project')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, project_status $projectStatus): bool
    {
        $project = $projectStatus->project;
        return $user->hasWorkspacePermission($project->workspace, 'edit_project')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, project_status $projectStatus): bool
    {
        $project = $projectStatus->project;
        return $user->hasWorkspacePermission($project->workspace, 'edit_project')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, project_status $projectStatus): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, project_status $projectStatus): bool
    {
        return false;
    }
}
