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

// این کنترلر برای ساختن ورک فلوعه شخصیه هر پروژست
// این واسه ساختن خود ستون هاست
// اضافه کردن ستونها حذف ستونها  عوض کردن اسمش
class ProjectStatusController extends Controller
{
    // لیست وضعیت‌های یک پروژه
    public function index(workspace $workspace, Project $project)
    {
        $this->authorize('viewAny', [project_status::class , $project]);
        $statuses = $project->status()->orderBy('position')->get();

        return response()->json([
            'data' => ProjectStatusIndexResource::collection($statuses),
        ]);
    }

    // اضافه کردن استاتوس جدید
    // برای پالیسی استور این فانکشن اپدیت دادم چون
    // ستون جدید بورد رو اضافه میکنه و این یکار تغییر تو پروژست نه ساختنش
    public function store(ProjectStatusRequest $request, workspace $workspace, Project $project)
    {
        $this->authorize('create', [project_status::class , $project]);
        $validated = $request->validated();

        // ترتیب: استاتوس جدید بعد از اخرین استاتوس اضافه مییشه
        $lastPosition = $project->status()->max('position') ?? 0;

        $status = $project->status()->create([
            'name'         => $validated['name'],
            'position'     => $lastPosition + 1,
            'is_completed' => $validated['is_completed'] ?? false,
        ]);

        return response()->json([
            'message' => 'وضعیت جدید اضافه شد',
            'data'    => new ProjectStatusStoreResource($status),
        ], 201);
    }

    // تغییر اسم، ترتیب یا علامت تموم شده
    public function update(Request $request, workspace $workspace, Project $project, $status)
    {
        $status = $project->status()->findOrFail($status);
        $this->authorize('update', $status);
        

        // sometimesفقد اگه این فیلد فرستاده شد چکش کن 
        $validated = $request->validate([
            'name'         => 'sometimes|required|string|max:100',
            'position'     => 'sometimes|integer|min:1',
            'is_completed' => 'sometimes|boolean',
        ]);

        DB::transaction(function () use ($status, $validated) {
            $wasCompleted = (bool) $status->is_completed;
            $status->update($validated);
            $isCompleted = (bool) $status->is_completed;

            if ($wasCompleted === $isCompleted) {
                return;
            }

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
            'data'    => new ProjectStatusUpdateResource($status->fresh()),
        ]);
    }

    // موقعی که تسک داخل ستون استاتوساست نباید استاتوس حذف شه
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
