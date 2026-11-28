<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\Task;
use App\Models\User;

class CommentPolicy
{
    // ساخت کامنت: اجازه‌ی create_comment و عضو بودن در پروژه
    public function create(User $user, Task $task): bool
    {
        return $user->hasWorkspacePermission($task->project->workspace, 'create_comment')
            && $task->project->hasMember($user);
    }

    // ویرایش: فقط نویسنده، و اجازه‌ی edit_comment
    public function update(User $user, Comment $comment): bool
    {
        return $comment->user_id == $user->id
            && $user->hasWorkspacePermission($comment->task->project->workspace, 'edit_comment');
    }

    // حذف: نویسنده، یا کسی که delete_comment داره
    public function delete(User $user, Comment $comment): bool
    {
        return $comment->user_id == $user->id
            || $user->hasWorkspacePermission($comment->task->project->workspace, 'delete_comment');
    }
}