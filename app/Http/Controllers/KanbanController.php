<?php

namespace App\Http\Controllers;

use App\Events\TaskActivityEvent;
use App\Http\Requests\KanbanRequest;
use App\Http\Resources\Kanban\KanbanIndexResource;
use App\Http\Resources\Kanban\KanbanUpdatePositionResource;
use App\Models\Workspace;
use App\Models\Project;
use App\Models\project_status;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class KanbanController extends Controller
{
    /**
     * دریافت اطلاعات کانبان
     * ستون‌های پروژه همراه با تسک‌های مرتب‌شده بر اساس position
     */
    public function index(Workspace $workspace, Project $project)
    {
        $this->authorize('viewAny', [project_status::class,$project]);
        $statuses = $project->status()->with([
            'task' => function ($query) use ($project) {
                $query->where('project_id', $project->id)
                    ->orderBy('position', 'asc');
            },
            'task.assignee',
            'task.creator',
            'task.status'
        ])->orderBy('position')->get();

        return response()->json([
            'status' => 'success',
            'data'   => KanbanIndexResource::collection($statuses),
        ]);
    }

    /**
     * به‌روزرسانی وضعیت و موقعیت تسک هنگام جابه‌جایی در کانبان
     */
    public function updatePosition(KanbanRequest $request, Workspace $workspace, Project $project, Task $task)
    {
        $this->authorize('update', $task);
        $validated = $request->validated();

        if ($task->is_overdue) {
            return response()->json([
                'status' => 'error',
                'message' => 'مهلت این تسک تمام شده. اول مهلت را تمدید کنید.',
            ], 422);
        }

        $newstatus = project_status::find($validated['status_id']);
        $olddata = $task->toArray();
        $targetStatusId = $validated['status_id'];
        $requestedPosition = (int) $validated['position'];

        DB::transaction(function () use ($olddata, $task, $targetStatusId, $requestedPosition, $newstatus) {
            // قفل کردن تسک و ستون‌های درگیر برای جلوگیری از تداخل درخواست‌های هم‌زمان
            $lockedTask = Task::where('id', $task->id)->lockForUpdate()->firstOrFail();
            $oldPosition = $lockedTask->position;
            $oldStatusId = $lockedTask->status_id;

            $statusIdsToLock = array_unique([$oldStatusId, $targetStatusId]);
            Task::whereIn('status_id', $statusIdsToLock)->lockForUpdate()->get();

            // تعداد کل تسک‌های ستون مقصد (بدون محاسبه خود این تسک)
            $countInTarget = Task::where('status_id', $targetStatusId)
                ->where('id', '!=', $lockedTask->id)
                ->count();

            // چون پوزیشن از صفر شروع میشه، حداکثر پوزیشن مجاز برابر با تعداد تسک‌هاست (اگه ستون خالی باشه میشه 0)
            $newPosition = min($requestedPosition, $countInTarget);

            // حالت اول: جابه‌جایی درونِ یک ستون
            if ($oldStatusId == $targetStatusId) {
                if ($oldPosition < $newPosition) {
                    // حرکت به سمت پایین
                    Task::where('status_id', $targetStatusId)
                        ->where('id', '!=', $lockedTask->id)
                        ->where('position', '>', $oldPosition)
                        ->where('position', '<=', $newPosition)
                        ->decrement('position');
                } elseif ($oldPosition > $newPosition) {
                    // حرکت به سمت بالا
                    Task::where('status_id', $targetStatusId)
                        ->where('id', '!=', $lockedTask->id)
                        ->where('position', '>=', $newPosition)
                        ->where('position', '<', $oldPosition)
                        ->increment('position');
                }
            }
            // حالت دوم: انتقال به ستونِ دیگر
            else {
                // پر کردن جای خالی در ستونِ مبدأ
                Task::where('status_id', $oldStatusId)
                    ->where('id', '!=', $lockedTask->id)
                    ->where('position', '>', $oldPosition)
                    ->decrement('position');

                // باز کردن جا در ستونِ مقصد، از پوزیشن جدید به بعد
                Task::where('status_id', $targetStatusId)
                    ->where('position', '>=', $newPosition)
                    ->increment('position');
            }

            // آپدیت نهایی تسک جاری
            $lockedTask->update([
                'status_id' => $targetStatusId,
                'position' => $newPosition,
                'completed_at' => $newstatus->is_completed ? ($lockedTask->completed_at ?? now()) : null,
                // اگه ستون تموم شده بود و قبلا زمان تکمیل داشت همونو نگه دار
            ]);

            DB::afterCommit(function () use ($lockedTask, $olddata) {
                $newdata = $lockedTask->fresh()->toArray();
                TaskActivityEvent::dispatch($lockedTask, 'kanban_moved', $olddata, $newdata);
            });
        });

        return response()->json([
            'status' => 'success',
            'message' => 'موقعیت و وضعیت تسک با موفقیت به‌روزرسانی شد.',
            'data'    => new KanbanUpdatePositionResource($task->fresh()->load('status')),
        ]);
    }
}
