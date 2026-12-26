<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectStatusRequest;
use App\Http\Resources\ProjectStatus\ProjectStatusIndexResource;
use App\Http\Resources\ProjectStatus\ProjectStatusStoreResource;
use App\Http\Resources\ProjectStatus\ProjectStatusUpdateResource;
use App\Models\Project;
use App\Models\project_status;
use App\Models\Task;
use App\Models\workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// این کنترلر برای ساختن ورک فلوی شخصی هر پروژه است
// ساخت، ویرایش و حذف ستون‌های بورد
class ProjectStatusController extends Controller
{
    // لیست ستون‌های یک پروژه
    public function index(workspace $workspace, Project $project)
    {
        $this->authorize('viewAny', [project_status::class, $project]);

        $statuses = $project->status()->orderBy('position')->get();

        return response()->json([
            'data' => ProjectStatusIndexResource::collection($statuses),
        ]);
    }

    // ساخت ستون جدید
    public function store(ProjectStatusRequest $request, workspace $workspace, Project $project)
    {
        $this->authorize('create', [project_status::class, $project]);

        $validated = $request->validated();

        // ستون جدید بعد از آخرین ستون اضافه می‌شود
        $lastPosition = $project->status()->max('position') ?? 0;

        $status = $project->status()->create([
            'name' => $validated['name'],
            'position' => $lastPosition + 1,
            'is_completed' => $validated['is_completed'] ?? false,
            'is_in_progress' => $validated['is_in_progress'] ?? false,
        ]);

        // فقط یک ستون می‌تواند تمام‌شده باشد
        if ($status->is_completed) {
            $project->status()
                ->where('id', '!=', $status->id)
                ->update(['is_completed' => false]);
        }

        if (! empty($validated['is_in_progress'])) {
            $project->status()
                ->where('id', '!=', $status->id)
                ->update(['is_in_progress' => false]);
        }

        return response()->json([
            'message' => 'وضعیت جدید اضافه شد',
            'data' => new ProjectStatusStoreResource($status),
        ], 201);
    }

    // تغییر اسم، ترتیب یا تمام‌شده بودن ستون
    public function update(Request $request, workspace $workspace, Project $project, $status)
    {
        $status = $project->status()->findOrFail($status);
        $this->authorize('update', $status);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'position' => 'sometimes|integer|min:1',
            'is_completed' => 'sometimes|boolean',
            'is_in_progress' => $validated['is_in_progress'] ?? false,
        ]);

        DB::transaction(function () use ($status, $validated, $project) {
            $wasCompleted = (bool) $status->is_completed;
            $status->update($validated);
            $isCompleted = (bool) $status->is_completed;

            // اگر این ستون تمام‌شده شد، بقیه‌ی ستون‌ها تمام‌نشده شوند
            if ($isCompleted) {
                $otherIds = $project->status()
                    ->where('id', '!=', $status->id)
                    ->pluck('id');

                if (! empty($validated['is_in_progress'])) {
                    $project->status()
                        ->where('id', '!=', $status->id)
                        ->update(['is_in_progress' => false]);
                }

                $project->status()
                    ->where('id', '!=', $status->id)
                    ->update(['is_completed' => false]);

                Task::whereIn('status_id', $otherIds)
                    ->update(['completed_at' => null]);
            }

            if ($wasCompleted === $isCompleted) {
                return;
            }

            // زمان تکمیل تسک‌های این ستون را با وضعیت آن هماهنگ کن
            if ($isCompleted) {
                Task::where('status_id', $status->id)
                    ->whereNull('completed_at')
                    ->update(['completed_at' => now()]);
            } else {
                Task::where('status_id', $status->id)
                    ->update(['completed_at' => null]);
            }
        });

        return response()->json([
            'message' => 'وضعیت به‌روزرسانی شد',
            'data' => new ProjectStatusUpdateResource($status->fresh()),
        ]);
    }

    // حذف ستون (فقط وقتی خالی باشد)
    public function destroy(workspace $workspace, Project $project, $status)
    {
        $status = $project->status()->findOrFail($status);
        $this->authorize('delete', $status);
        if (Task::where('status_id', $status->id)->exists()) {
            return response()->json([
                'message' => 'این وضعیت تسک دارد. اول تسک‌ها را به وضعیت دیگری ببرید.',
            ], 422);
        }

        $status->delete();

        return response()->json(['message' => 'وضعیت حذف شد']);
    }
}
