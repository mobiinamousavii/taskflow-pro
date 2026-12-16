<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubtaskRequest;
use App\Http\Resources\Subtask\SubtaskIndexResource;
use App\Http\Resources\Subtask\SubtaskStoreResource;
use App\Http\Resources\Subtask\SubtaskUpdateResource;
use App\Models\project;
use App\Models\subtask;
use App\Models\task;
use App\Models\workspace;
use Illuminate\Http\Request;

class SubtaskController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(workspace $workspace, project $project, task $task)
    {
        $this->authorize('view', [subtask::class , $task]);
        return response()->json([
            'status' => 'success',
            'data' => SubtaskIndexResource::collection($task->subtasks),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(SubtaskRequest $request, workspace $workspace, project $project, task $task)
    {
        $this->authorize('create', [subtask::class , $task]);
        $data = $request->validated();

        $title = filled($data['title'] ?? null)
        ? $data['title']
        : (string) ($task->subtasks()->count() + 1);

        $subtasks = $task->subtasks()->create([
            'title' => $title,
            'is_complete' => false,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'ساب تسک با موفقیت ایجاد شد',
            'data' => new SubtaskStoreResource($subtasks),
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(workspace $workspace, project $project, task $task)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
   public function update(SubtaskRequest $request, workspace $workspace, project $project, task $task, subtask $subtask)
    {
        $this->authorize('update', $subtask);
        $data = $request->validated();

        $subtask->update($data);

        return response()->json([
            'status' => 'success',
            'message' => 'ساب تسک با موفقیت اپدیت شد',
            'data' => new SubtaskUpdateResource($subtask),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(workspace $workspace, project $project, task $task, subtask $subtask)
    {
        $this->authorize('delete', $subtask);
        $subtask->delete();
        return response()->json([
            'message' => 'ساب تسک با موفقیت حذف شد',
        ]);
    }
}
