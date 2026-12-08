<?php

namespace App\Policies;

use App\Models\task;
use App\Models\User;
use App\Models\time_log;
use Illuminate\Auth\Access\Response;

class Time_logPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    // دیدن لیست زمان ثبت شده روی تسک
    public function viewAny(User $user, task $task): bool
    {
        $project = $task->project;
        return $user->hasWorkspacePermission($project->workspace, 'view_time_log')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, time_log $timeLog): bool
    {
        return false;
    }

    /**
     * Determine whether the user can create models.
     */
    // ثبت زمان رو تسک
    public function create(User $user, task $task): bool
    {
        $project = $task->project;
        return $user->hasWorkspacePermission($project->workspace, 'create_time_log')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, time_log $timeLog): bool
    {
        return false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    // حذف یه زمان ثبت شده
    public function delete(User $user, time_log $timeLog): bool
    {
        // dd($timeLog->task->project->workspace);
        $project = $timeLog->task->project;
        return $user->hasWorkspacePermission($project->workspace, 'delete_time_log')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, time_log $timeLog): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, time_log $timeLog): bool
    {
        return false;
    }
}
