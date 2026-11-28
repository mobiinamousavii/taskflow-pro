<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\Task;
use App\Models\User;

class AttachmentPolicy
{
    // آپلود: اجازه‌ی create_attachment و عضو بودن در پروژه‌ی تسک
    public function create(User $user, Task $task): bool
    {
        return $user->hasWorkspacePermission($task->project->workspace, 'create_attachment')
            && $task->project->hasMember($user);
    }

    // حذف: آپلودکننده، یا کسی که delete_attachment دارد (و عضو پروژه است)
    public function delete(User $user, Attachment $attachment): bool
    {
        $project = $attachment->task->project;

        $isUploader = $attachment->user_id == $user->id;
        $canDelete = $user->hasWorkspacePermission($project->workspace, 'delete_attachment');

        return ($isUploader || $canDelete) && $project->hasMember($user);
    }

    // دانلود: اجازه‌ی download_attachment و عضو بودن در پروژه
    public function download(User $user, Attachment $attachment): bool
    {
        $project = $attachment->task->project;

        return $user->hasWorkspacePermission($project->workspace, 'download_attachment')
            && $project->hasMember($user);
    }
}
