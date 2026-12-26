<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddProjectMemberRequest;
use App\Http\Requests\ProjectRequest;
use App\Http\Requests\RemoveProjectMemberRequest;
use App\Http\Resources\Project\ProjectIndexResource;
use App\Http\Resources\Project\ProjectMemberResource;
use App\Http\Resources\Project\ProjectShowResource;
use App\Http\Resources\Project\ProjectStoreResource;
use App\Http\Resources\Project\ProjectUpdateResource;
use App\Models\Project;
use App\Models\project_status;
use App\Models\role;
use App\Models\Workspace;
use App\Models\workspace as ModelsWorkspace;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProjectController extends Controller
{
    //     public function __construct()
    // {
    //     $this->authorizeResource(Project::class);
    // }

    public function index(Workspace $workspace): JsonResponse
    {
        $this->authorize('viewAny', [Project::class, $workspace]);

        $projects = $workspace->projects()
            ->whereHas('users', fn($q) => $q->where('users.id', Auth::id()))
            ->get();

        return response()->json([
            'status' => 'success',
            'data'   => ProjectIndexResource::collection($projects),
        ]);
    }
    /**
     * 
     */
    public function show(Workspace $workspace, Project $project): JsonResponse
    {
        $this->authorize('view', $project);
        return response()->json([
            'status' => 'success',
            'data'   => new ProjectShowResource($project->load(['workspace', 'users'])),
        ]);
    }

    /**
     * 
     */
    // اینجا استاتوس بصورت اینام تو مایگریشنه و ربطی به  مایگریشن پروجکت استاتوس نداره
    // پروجکت استاتوس برای تسک فلو و مربوط به تسک هاست
    public function store(ProjectRequest $request, Workspace $workspace): JsonResponse
    {
        $this->authorize('create', [Project::class, $workspace]);

        $validated = $request->validated();

        $project = DB::transaction(function () use ($validated, $workspace) {
            $project = $workspace->projects()->create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'start_date' => $validated['start_date'],
                'deadline' => $validated['deadline'],
                'status' => $validated['status'] ?? 'planning',
                'created_by' => Auth::id(),
            ]);
            // فقد یه کریتد بای فرقشونه 

            $roleId = DB::table('workspace_users')
                ->where('workspace_id', $workspace->id)
                ->where('user_id', Auth::id())
                ->value('role_id');

            $project->members()->attach(Auth::id(), ['role_id' => $roleId]);

            foreach (
                [
                    ['name' => 'backlog', 'position' => 1, 'is_completed' => false, 'is_in_progress' => false],
                    ['name' => 'todo', 'position' => 2, 'is_completed' => false, 'is_in_progress' => false],
                    ['name' => 'inprogress', 'position' => 3, 'is_completed' => false, 'is_in_progress' => true],
                    ['name' => 'review', 'position' => 4, 'is_completed' => false, 'is_in_progress' => false],
                    ['name' => 'done', 'position' => 5, 'is_completed' => true,  'is_in_progress' => false],
                ] as $status
            ) {
                $project->status()->create($status);
            }

            return $project;
        });

        return response()->json([
            'message' => 'پروژه با موفقیت ایجاد شد.',
            'data'    => new ProjectStoreResource($project->load('status')),
        ], 201);
    }
    /**
     */
    public function update(ProjectRequest $request, Workspace $workspace, Project $project): JsonResponse
    {
        $this->authorize('update', $project);
        $validated = $request->validated();

        $project->update($validated);

        return response()->json([
            'message' => 'پروژه با موفقیت به‌روزرسانی شد.',
            'data'    => new ProjectUpdateResource($project->fresh()),
        ]);
    }


    /**
     *
     */
    public function destroy(Workspace $workspace, Project $project): JsonResponse
    {
        $this->authorize('delete',  $project);
        $project->delete();

        return response()->json([
            'message' => 'پروژه با موفقیت حذف شد.'
        ]);
    }

    /**
     * مدیریت و افزودن/حذف اعضای پروژه
     */
    public function getmembers(Workspace $workspace, Project $project)
    {
        // dd($project);

        $this->authorize('getmembers', $project);
        // کاربران عضو این پروژه با نقش
        $members = $project->users;
        return response()->json([
            'data' => ProjectMemberResource::collection($members),
        ]);
    }

    public function addmembers(AddProjectMemberRequest $request, Workspace $workspace, Project $project)
    {
        $this->authorize('addmembers', $project);
        $validated = $request->validated();

        $project->users()->syncWithoutDetaching([
            $validated['user_id'] => ['role_id' => $validated['role_id']]
        ]);

        return response()->json([
            'message' => 'کاربر با موفقیت به پروژه اضافه شد',
        ]);
    }

    public function removemembers(RemoveProjectMemberRequest $request, Workspace $workspace, Project $project)
    {
        $this->authorize('removemembers', $project);
        $validated = $request->validated();

        $project->users()->detach($validated['user_id']);

        return response()->json([
            'message' => 'عضو با موفقیت از پروژه حذف شد',
        ]);
    }
}
