<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;

class ProjectPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $user->hasWorkspacePermission($workspace, 'view_projects');
    }

    public function view(User $user, Project $project): bool
    {
        return $user->hasWorkspacePermission($project->workspace, 'view_projects')
            && $project->hasMember($user);
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $user->hasWorkspacePermission($workspace, 'create_projects');
    }

    public function update(User $user, Project $project): bool
    {
        return $user->hasWorkspacePermission($project->workspace, 'edit_projects')
            && $project->hasMember($user);
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->hasWorkspacePermission($project->workspace, 'delete_projects')
            && $project->hasMember($user);
    }

    public function getmembers(User $user, Project $project): bool
    {
        return $user->hasWorkspacePermission($project->workspace, 'getmembers_projects')
            && $project->hasMember($user);
    }

    public function addmembers(User $user, Project $project): bool
    {
        return $user->hasWorkspacePermission($project->workspace, 'addmembers_projects')
            && $project->hasMember($user);
    }

    public function removemembers(User $user, Project $project): bool
    {
        return $user->hasWorkspacePermission($project->workspace, 'removemembers_projects')
            && $project->hasMember($user);
    }

    public function export(User $user, Project $project): bool
    {
        return $user->hasWorkspacePermission($project->workspace, 'export_csv')
            && $project->hasMember($user);
    }

    public function restore(User $user, Project $project): bool
    {
        return false;
    }

    public function forceDelete(User $user, Project $project): bool
    {
        return false;
    }
}