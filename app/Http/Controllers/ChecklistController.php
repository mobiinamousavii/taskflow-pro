<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChecklistRequest;
use App\Http\Resources\Checklist\ChecklistStoreResource;
use App\Http\Resources\Checklist\ChecklistUpdateResource;
use App\Models\Checklist;
use App\Models\project;
use App\Models\Task;
use App\Models\workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ChecklistController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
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
    public function store(ChecklistRequest $request, workspace $workspace, project $project, Task $task)
    {
        $this->authorize('create', [Checklist::class , $task]);
        $data = $request->validated();
        $checklist = $task->checklists()->create([
            'title' => $data['title'],
            // 'task_id'=>$task->id,
            'is_complete' => false,
        ]);
        return response()->json([
            'message' => 'چک لیست با موفقیت ایجاد شد',
            'data' => new ChecklistStoreResource($checklist),
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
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
    public function update(ChecklistRequest $request, workspace $workspace, project $project, Task $task, Checklist $checklist)
    {
        $this->authorize('update', $checklist);
        $data = $request->validated();
        $checklist->update($data);

        return response()->json([
            'message' => 'چک لیست با موفقیت اپدیت شد',
            'data' => new ChecklistUpdateResource($checklist),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(workspace $workspace, project $project, Task $task, Checklist $checklist)
    {
        $this->authorize('delete', $checklist);
        $checklist->delete();
        return response()->json([
            'message' => 'چک لیست با موفقیت حذف شد',
        ]);
    }
}
