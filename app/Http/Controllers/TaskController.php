<?php

namespace App\Http\Controllers;

use App\Events\TaskActivityEvent;
use App\Http\Requests\TaskRequest;
use App\Http\Resources\Task\TaskDestroyResource;
use App\Http\Resources\Task\TaskIndexResource;
use App\Http\Resources\Task\TaskShowResource;
use App\Http\Resources\Task\TaskStoreResource;
use App\Http\Resources\Task\TaskUpdateResource;
use App\Models\Project;
use App\Models\project as ModelsProject;
use App\Models\project_status;
use App\Models\Task;
use App\Models\task as ModelsTask;
use App\Models\workspace;
use App\Notifications\TaskAssignedNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request, workspace $workspace, Project $project)
    {
        $this->authorize('viewAny', [Task::class, $project]);
        $query = $project->tasks()->with(['assignee', 'creator', 'status', 'dependencies']);

        //  کنترلر فقط با یه  خط برای هرکدوم، کار فیلترو  به اسکوپ‌های مدل میسپاره:

        // جستجو بر اساس توضیحات یا عنوان
        if ($request->filled('search')) {
            $query->search($request->input('search'));
        }

        if ($request->filled('status_id')) {
            $query->status($request->input('status_id'));
        }

        if ($request->filled('priority')) {
            $query->priority($request->input('priority'));
        }

        if ($request->filled('assignee_id')) {
            $query->assignedTo($request->input('assignee_id'));
        }

        if ($request->filled('creator_id')) {
            $query->creator($request->input('creator_id'));
        }

        if ($request->filled('due_date')) {
            $query->dueDate($request->input('due_date'));
        }

        if ($request->boolean('overdue')) {
            $query->overdue();
        }

        if ($request->has('has_attachment')) {
            $query->hasAttachment($request->input('has_attachment'));
        }

        $tasks = $query->latest()->paginate(8)->withQueryString();

        // اینجاها با api resource
        return TaskIndexResource::collection($tasks)
            ->additional(['status' => 'success'])
            ->response();
    }
    /**
     * Store a newly created resource in storage.
     */
    public function store(TaskRequest $request, workspace $workspace, Project $project)
    {
        $this->authorize('create', [Task::class, $project]);
        $data = $request->validated();
        $data['creator_id'] = Auth::id();
        $data['project_id'] = $project->id;

        $task = DB::transaction(function () use (&$data) {
            // قفل ستون مقصد
            project_status::where('id', $data['status_id'])->lockForUpdate()->first();

            $existsAnyTask = Task::where('status_id', $data['status_id'])->exists();

            if (!$existsAnyTask) {
                $data['position'] = 0;
            } else {
                $lastPosition = Task::where('status_id', $data['status_id'])->max('position');
                $data['position'] = $lastPosition + 1;
            }

            $status = project_status::find($data['status_id']);
            if ($status && $status->is_completed) {
                $data['completed_at'] = now();
            }

            $createdTask = Task::create($data);
            if (empty($createdTask->title)) {
                $createdTask->update([
                    'title' => 'تسک شماره ' . $createdTask->id
                ]);
            }

            return $createdTask;
        });

        TaskActivityEvent::dispatch($task, 'created', [], $task->toArray());

        if ($task->assignee) {
            $task->assignee->notify(new TaskAssignedNotification($task));
        }

        return response()->json([
            'message' => 'تسک با موفقیت ایجاد شد',
            'data' => new TaskStoreResource($task->load(['assignee', 'creator', 'status'])),
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(workspace $workspace, Project $project, Task $task)
    {
        $this->authorize('view', $task);
        $task->load(['assignee', 'creator', 'status', 'dependencies']);

        return response()->json([
            'status' => 'success',
            'data' => new TaskShowResource($task),
        ]);
    }

    /**
     * Display the specified resource.
     */
    /**
     * Update the specified resource in storage.
     */
    public function update(TaskRequest $request, workspace $workspace, Project $project, Task $task)
    {
        $this->authorize('update', $task);

        $oldAssigneeId = $task->assignee_id;
        $olddata = $task->toArray();

        if ($task->is_overdue) {
            if (!$request->filled('deadline')) {
                return response()->json(['message' => 'مهلت این تسک تمام شده. مهلت جدید را بفرستید.'], 422);
            }

            if (now()->gt($request->deadline)) {
                return response()->json(['message' => 'مهلت جدید باید در آینده باشد.'], 422);
            }
        }

        $requestedStatusId = $request->input('status_id');
        if ($requestedStatusId !== null && (int) $requestedStatusId !== (int) $task->status_id) {
            return response()->json([
                'message' => 'برای تغییر ستون از درگ کردن استفاده کنید.',
            ], 422);
        }

        $validatedData = $request->validated();
        unset($validatedData['status_id'], $validatedData['position'], $validatedData['completed_at']);

        $task->update($validatedData);

        TaskActivityEvent::dispatch($task, 'updated', $olddata, $task->fresh()->toArray());

        if ($task->assignee && $task->assignee_id != $oldAssigneeId) {
            $task->assignee->notify(new TaskAssignedNotification($task));
        }

        return response()->json([
            'message' => 'تسک با موفقیت به روزرسانی شد',
            'data' => new TaskUpdateResource($task->fresh()),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(workspace $workspace, Project $project, Task $task)
    {
        $this->authorize('delete', $task);

        $statusId = $task->status_id;
        $deletedPosition = $task->position;

        DB::transaction(function () use ($task, $statusId, $deletedPosition) {
            project_status::where('id', $statusId)->lockForUpdate()->first();

            $task->delete();

            Task::where('status_id', $statusId)
                ->where('position', '>', $deletedPosition)
                ->decrement('position');
        });

        return response()->json([
            'message' => 'تسک با موفقیت حذف شد',
            'data' => new TaskDestroyResource($task),
        ]);
    }
}
