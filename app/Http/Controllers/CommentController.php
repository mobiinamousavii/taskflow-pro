<?php

namespace App\Http\Controllers;

use App\Http\Requests\CommentRequest;
use App\Http\Resources\Comment\CommentIndexResource;
use App\Http\Resources\Comment\CommentStoreResource;
use App\Http\Resources\Comment\CommentUpdateResource;
use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\Workspace;
use App\Notifications\NewCommentNotification;
use App\Notifications\UserMentionedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CommentController extends Controller
{

    public function index(Workspace $workspace, Project $project, Task $task): JsonResponse
    {
        $this->authorize('view', $task);

        return response()->json([
            'status' => 'success',
            'data'   => CommentIndexResource::collection(
                $task->comments()->with('user:id,name')->latest()->get()
            ),
        ]);
    }
    // ساخت کامنت برای یک تسک
    public function store(CommentRequest $request, Workspace $workspace, Project $project, Task $task): JsonResponse
    {
        $this->authorize('create', [Comment::class, $task]);

        $validated = $request->validated();

        // متن را برای امنیت (XSS) تبدیل به متن ساده می‌کنیم
        $comment = $task->comments()->create([
            'user_id' => Auth::id(),
            'body'    => htmlspecialchars($validated['body'], ENT_QUOTES, 'UTF-8'),
        ]);

        // اگر تسک مسئول دارد و نویسنده خود مسئول نیست، به مسئول اعلان بده
        if ($task->assignee_id && $task->assignee_id != Auth::id()) {
            $task->assignee->notify(new NewCommentNotification($comment, $task));
        }

        // منشن‌ها: فقط کاربرانی که عضو همین پروژه‌اند، با نام کاربری
        preg_match_all('/@([\p{L}\p{N}_]+)/u', $validated['body'], $matches);

        if (!empty($matches[1])) {
            $mentionedUsers = $project->users()->whereIn('username', $matches[1])->get();

            foreach ($mentionedUsers as $user) {
                // خودش را منشن کرده؟ اعلان نمی‌خواهد
                if ($user->id != Auth::id()) {
                    $user->notify(new UserMentionedNotification(Auth::user(), $task));
                }
            }
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'کامنت با موفقیت ثبت شد.',
            'data'    => new CommentStoreResource($comment->load('user:id,name')),
        ]);
    }

    // ویرایش کامنت (فقط نویسنده)
    public function update(CommentRequest $request, Workspace $workspace, Project $project, Task $task, Comment $comment): JsonResponse
    {
        abort_if($comment->task_id !== $task->id, 404, 'کامنت مورد نظر یافت نشد.');
        $this->authorize('update', $comment);

        $validated = $request->validated();

        $comment->update([
            'body' => htmlspecialchars($validated['body'], ENT_QUOTES, 'UTF-8'),
        ]);

        return response()->json([
            'status'  => 'success',
            'message' => 'کامنت با موفقیت ویرایش شد.',
            'data'    => new CommentUpdateResource($comment->load('user:id,name')),
        ]);
    }

    // حذف کامنت (نویسنده یا کسی که اجازه دارد)
    public function destroy(Workspace $workspace, Project $project, Task $task, Comment $comment): JsonResponse
    {
        abort_if($comment->task_id !== $task->id, 404, 'کامنت مورد نظر یافت نشد.');
        $this->authorize('delete', $comment);

        $comment->delete();

        return response()->json([
            'status'  => 'success',
            'message' => 'کامنت با موفقیت حذف شد',
        ]);
    }
}
