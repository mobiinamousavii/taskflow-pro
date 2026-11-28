<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;

class ProjectPolicy
{
    /**
     * دیدن لیست پروژه‌ها (چون هنوز پروژه خاصی نیست، فقط پرمیشن ورک‌اسپیس چک میشه)
     */
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $user->hasWorkspacePermission($workspace, 'view_projects');
    }

    /**
     * دیدن یک پروژه خاص
     */
    public function view(User $user, Project $project): bool
    {
        //  اول: آیا کاربر عضو این پروژه هست
        if (!$project->users()->where('user_id', $user->id)->exists()) {
            return false;
        }
        //  دوم: آیا پرمیشن دیدن پروژه رو توی ورک‌اسپیس داره
        return $user->hasWorkspacePermission($project->workspace, 'view_projects');
    }

    /**
     * 
     */
    public function create(User $user, Workspace $workspace): bool
    {
        return $user->hasWorkspacePermission($workspace, 'create_projects');
    }

    /**
     * 
     */
    public function update(User $user, Project $project): bool
    {
        if (!$project->users()->where('user_id', $user->id)->exists()) {
            return false;
        }
        return $user->hasWorkspacePermission($project->workspace, 'edit_projects');
    }

    /**
     *
     */
    public function delete(User $user, Project $project): bool
    {
        if (!$project->users()->where('user_id', $user->id)->exists()) {
            return false;
        }
        return $user->hasWorkspacePermission($project->workspace, 'delete_projects');
    }

    /**
     * 
     * 
     */
    public function getmembers(User $user, Project $project): bool
    {
        if (!$project->users()->where('user_id', $user->id)->exists()) {
            return false;
        }
        return $user->hasWorkspacePermission($project->workspace, 'getmembers_projects');
    }

    /**
     * اضافه کردن عضو به پروژه
     */
    public function addmembers(User $user, Project $project): bool
    {
        if (!$project->users()->where('user_id', $user->id)->exists()) {
            return false;
        }
        return $user->hasWorkspacePermission($project->workspace, 'addmembers_projects');
    }

    /**
     * حذف عضو از پروژه
     */
    public function removemembers(User $user, Project $project): bool
    {
        if (!$project->users()->where('user_id', $user->id)->exists()) {
            return false;
        }
        return $user->hasWorkspacePermission($project->workspace, 'removemembers_projects');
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
