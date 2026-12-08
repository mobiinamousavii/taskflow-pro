<?php

namespace App\Http\Controllers;

use App\Events\TaskActivityEvent;
use App\Http\Requests\TaskRequest;
use App\Http\Resources\Task\TaskIndexResource;
use App\Http\Resources\Task\TaskShowResource;
use App\Http\Resources\Task\TaskStoreResource;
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
        $query = $project->tasks()->with(['assignee', 'creator', 'status']);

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
        return response()->json([
            'status' => 'success',
            'data' => TaskIndexResource::collection($tasks),
        ]);
    }
    /**
     * Store a newly created resource in storage.
     */
    public function store(TaskRequest $request, workspace $workspace,  Project $project)
    {
        $this->authorize('create', [Task::class, $project]);
        $data = $request->validated();
        $data['creator_id'] = Auth::id();
        $data['project_id'] = $project->id;

        $task = DB::transaction(function () use (&$data) {
            // قفل کردن ستون مقصد تا ساخت هم‌زمان تسک پوزیشن تکراری نسازه
            project_status::where('id', $data['status_id'])->lockForUpdate()->first();

            // بررسی اینکه تو این ستون اصلاً تسکی وجود داره یا نه
            $existsAnyTask = Task::where('status_id', $data['status_id'])->exists();

            if (!$existsAnyTask) {
                // اگه ستون کاملاً خالیه  اولین تسک حتماً پوزیشنش 0 باشه
                $data['position'] = 0;
            } else {
                // اگه تسک وجود داره بزرگ‌ترین پوزیشن رو پیدا کن و یک واحد بهش اضافه کن
                $lastPosition = Task::where('status_id', $data['status_id'])->max('position');
                $data['position'] = $lastPosition + 1;
            }

            // اگه ستون، ستونِ تمومشده بود، زمان تکمیل ثبت بشه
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

        // اگه تسک جدید شامل (assignee) بود، به اون اعلان بده
        if ($task->assignee) {
            $task->assignee->notify(new TaskAssignedNotification($task));
        }

        return response()->json([
            'message' => 'تسک با موفقیت ایجاد شد',
            'data' =>new TaskStoreResource($task->load(['assignee', 'creator', 'status'])),
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(workspace $workspace, Project $project, Task $task)
    {
        $this->authorize('view', $task);
        $task->load(['assignee', 'creator', 'status']);

        return response()->json([
            'status' => 'success',
            'data' => new TaskShowResource($task),
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function update(TaskRequest $request, workspace $workspace,  Project $project, Task $task)
    {
        $this->authorize('update', $task);
        // ثبت اطلاعات جدید و قبلی برای ثبت لاگ
        $oldAssigneeId = $task->assignee_id;
        // ذخیره ایدی مسئول قبلی برای مقایسه
        $olddata = $task->toArray();

        if ($task->is_overdue) {

            // اگر اوردو هست اما تاریخ نفرستاده
            if (!$request->filled('deadline')) {
                return response()->json(['message' => 'مهلت این تسک تمام شده. مهلت جدید را بفرستید.']);
            }
            // اگر تاریخ جدید فرستاده اما هنوز تو گذشته‌ست
            // gt برای مقایسه دوتا تاریخ استفاده میشه 
            if (now()->gt($request->deadline)) {
                return response()->json(['message' => 'مهلت جدید باید در آینده باشد.']);
            }
        }

        $validatedData = $request->validated();
        // اگه ستون عوض شد، جای خالی ستون مبدأ پر شه و تسک بره آخر ستون جدید
        if (isset($validatedData['status_id']) && (int) $validatedData['status_id'] !== (int) $task->status_id) {
            $oldStatusId = $task->status_id;
            $oldPosition = $task->position;
            $targetStatusId = (int) $validatedData['status_id'];
            $newstatus = project_status::find($targetStatusId);

            DB::transaction(function () use ($task, $oldStatusId, $oldPosition, $targetStatusId, $newstatus, &$validatedData) {
                $lockedTask = Task::where('id', $task->id)->lockForUpdate()->firstOrFail();
                // قفل کردن خودِ ستون‌های مبدأ و مقصد تا حتی اگر ستونی خالی باشد هم تداخل هم‌زمان رخ ندهد
                project_status::whereIn('id', array_unique([$oldStatusId, $targetStatusId]))->lockForUpdate()->get();
                Task::whereIn('status_id', array_unique([$oldStatusId, $targetStatusId]))->lockForUpdate()->get();

                // پر کردن جای خالی در ستون مبدأ
                Task::where('status_id', $oldStatusId)
                    ->where('id', '!=', $lockedTask->id)
                    ->where('position', '>', $oldPosition)
                    ->decrement('position');

                // قرار گرفتن در انتهای ستون مقصد و تنظیم زمان تکمیل بدون از دست رفتن تاریخ قبلی
                $lastPosition = Task::where('status_id', $targetStatusId)
                    ->where('id', '!=', $lockedTask->id)
                    ->max('position');

                $validatedData['position'] = is_null($lastPosition) ? 0 : ((int) $lastPosition + 1);
                $validatedData['completed_at'] = ($newstatus && $newstatus->is_completed)
                    ? ($lockedTask->completed_at ?? now())
                    : null;
            });
        }

        $task->update($validatedData);

        // $newdata = $task->fresh()->toArray();
        TaskActivityEvent::dispatch($task, 'updated', $olddata, $task->fresh()->toArray());

        // ارسال اعلان در صورت تغییر یا تعیین مسئول جدید
        if ($task->assignee && $task->assignee_id != $oldAssigneeId) {
            $task->assignee->notify(new TaskAssignedNotification($task));
        }

        return response()->json([
            'message' => 'تسک با موفقیت به روزرسانی شد',
            'data' => $task->fresh(),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(workspace $workspace, Project $project, Task $task)
    {
        // dd('test');
        $this->authorize('delete', $task);

        $statusId = $task->status_id;
        $deletedPosition = $task->position;

        DB::transaction(function () use ($task, $statusId, $deletedPosition) {
            $task->delete();

            // فشرده‌سازی پوزیشن تسک‌های بعدی در همون ستون تا جای خالی نمونه
            Task::where('status_id', $statusId)
                ->where('position', '>', $deletedPosition)
                ->decrement('position');
        });

        return response()->json([
            'message' => 'تسک با موفقیت حذف شد',
            'data' => $task,
        ]);
    }
}
