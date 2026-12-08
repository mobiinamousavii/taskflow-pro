<?php

namespace App\Http\Controllers;

use App\Http\Requests\Task_dependenciesRequest;
use App\Http\Resources\TaskDependency\TaskDependencyStoreResource;
use App\Models\project;
use App\Models\task;
use App\Models\task_dependencies;
use App\Models\workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class Task_DependenciesController extends Controller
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
    public function store(Task_dependenciesRequest $request, workspace $workspace, project $project, task $task)
    {
        $this->authorize('create', [task_dependencies::class, $task]);

        $data = $request->validated();

        $task->dependencies()->attach((int) $data['depends_on_task_id']);

        $dependencies = DB::table('task_dependencies')
            ->where('task_id', $task->id)
            ->get();

        return response()->json([
            'status' => 'success',
            'message' => 'وابستگی با موفقیت ثبت شد',
            'data'    => TaskDependencyStoreResource::collection($dependencies),
        ], 201);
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
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(workspace $workspace, project $project, task $task, int $dependency)
    {
        $record = task_dependencies::where('id', $dependency)
            ->where('task_id', $task->id)
            ->firstOrFail();
        // $this->authorize('delete', $dependency);
        $this->authorize('delete', $record);
        // اگه بخام بر اساس تسک ایدی پاک کنم
        // $task->dependencies()->detach($dependency);

        // اگه بخام بر اساس ردیف خود وابستگی پاکش کنم
        // DB::table('task_dependencies')
        //     ->where('id', $dependency)
        //     ->where('task_id', $task->id)
        //     ->delete();

        DB::table('task_dependencies')
            ->where('id', $record->id)
            ->delete();
        return response()->json([
            'message' => 'وابستگی تسک با موفقیت حذف شد',
        ]);
    }
}
