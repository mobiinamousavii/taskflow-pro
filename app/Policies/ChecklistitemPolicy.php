<?php

namespace App\Policies;

use App\Models\User;
use App\Models\checklistitem;
use App\Models\task;
use Illuminate\Auth\Access\Response;

class ChecklistitemPolicy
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
    public function view(User $user, checklistitem $checklistitem): bool
    {
        return false;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user , task $task): bool
    {
           $project = $task->project;
        return $user->hasWorkspacePermission($project->workspace, 'create_checklist_item')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can update the model.
     */
    // تیک زدن یا ویرایش ایتم
    public function update(User $user, checklistitem $item): bool
    {
        $project = $item->checklist->task->project;
        return $user->hasWorkspacePermission($project->workspace, 'edit_checklist_item')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, checklistitem $item): bool
    {
        $project = $item->checklist->task->project;
        return $user->hasWorkspacePermission($project->workspace, 'delete_checklist_item')
            && $project->hasMember($user);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, checklistitem $checklistitem): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, checklistitem $checklistitem): bool
    {
        return false;
    }
}
