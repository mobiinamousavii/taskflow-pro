<?php

use App\Http\Controllers\Activity_logController;
use App\Http\Controllers\Api\ApiAuthController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\ChecklistController;
use App\Http\Controllers\ChecklistItemController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvitationPageController;
use App\Http\Controllers\KanbanController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectExportController;
use App\Http\Controllers\ProjectStatusController;
use App\Http\Controllers\SubtaskController;
use App\Http\Controllers\Task_DependenciesController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\Time_logController;
use App\Http\Controllers\Workspace_InvitationController;
use App\Http\Controllers\WorkspaceController;
use App\Models\Checklist;
use App\Models\task_dependencies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// middleware('throttle:5,2') این برای تلاش های مکرره ینی هروقت بیش از حد تلاش کرد تو 5 دقیقه 2 دقیقه ارور داره
Route::post('/login', [ApiAuthController::class, 'login'])->middleware('throttle:5,2');
Route::post('/register', [ApiAuthController::class, 'register']);
// Route::get('/invitations/{token}', [InvitationPageController::class, 'show']);
// Route::post('/invitations/{token}/accept', [InvitationPageController::class, 'accept']);
// Route::post('/invitations/{token}/reject', [InvitationPageController::class, 'reject']);

Route::prefix('v1')->middleware(['auth:sanctum'])->as('api.')->group(function () {
    Route::get('/invitations/{token}', [Workspace_InvitationController::class, 'show']);
    Route::post('/invitations/{token}/accept', [Workspace_InvitationController::class, 'accept']);
    Route::post('/invitations/{token}/reject', [Workspace_InvitationController::class, 'reject']);
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread', [NotificationController::class, 'unread']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    Route::get('/dashboard/personal', [DashboardController::class, 'personaldashboard']);
    Route::get('/workspaces', [WorkspaceController::class, 'index']);
    Route::post('/workspaces', [WorkspaceController::class, 'store']);
});

// scopebindings برای اینکه مطمین شه مثلا هر تسک متعلق به پروژه خودشه
Route::prefix('v1')->middleware('auth:sanctum')->as('api.')->scopeBindings()->group(function () {
    Route::get('/user', [ApiAuthController::class, 'user']);
    Route::apiResource('workspaces', WorkspaceController::class)->except('store', 'index')->only('show', 'destroy', 'update');
    Route::get('workspaces/{workspace}/members', [WorkspaceController::class, 'members']);
    Route::post('workspaces/{workspace}/members', [WorkspaceController::class, 'addmember']);
    // مدیریت نقش‌های داینامیک این ورک‌اسپیس
    Route::get('/workspaces/{workspace}/roles', [WorkspaceController::class, 'roles']);
    Route::post('/workspaces/{workspace}/roles', [WorkspaceController::class, 'storeRole']);

    // روت اختصاص پرمیشن به رول در ورک‌اسپیس
    Route::post('workspaces/{workspace}/roles/{role}/permissions', [RolePermissionController::class, 'syncPermissions']);
    Route::patch('workspaces/{workspace}/roles/{role}/permissions', [RolePermissionController::class, 'syncPermissions']);

    Route::post('workspaces/{workspace}/invitations', [Workspace_InvitationController::class, 'store']);
    Route::delete('/workspaces/{workspace}/invitations/{invitation}', [Workspace_InvitationController::class, 'destroy']);

    Route::apiResource('workspaces.projects', ProjectController::class)->only('show', 'store', 'update', 'destroy', 'index');
    Route::get('/workspaces/{workspace}/projects/{project}/members', [ProjectController::class, 'getmembers']);
    Route::post('/workspaces/{workspace}/projects/{project}/members', [ProjectController::class, 'addmembers']);
    Route::delete('/workspaces/{workspace}/projects/{project}/members', [ProjectController::class, 'removemembers']);
    Route::apiResource('workspaces.projects.statuses', ProjectStatusController::class)->only('index', 'store', 'update', 'destroy');

    Route::apiResource('workspaces.projects.tasks', TaskController::class)->only('index', 'show', 'store', 'update', 'destroy');
    Route::post('/workspaces/{workspace}/projects/{project}/tasks/{task}/dependencies', [Task_DependenciesController::class, 'store']);
    Route::delete('/workspaces/{workspace}/projects/{project}/tasks/{task}/dependencies/{dependency}', [Task_DependenciesController::class, 'destroy']);
    Route::get('/workspaces/{workspace}/projects/{project}/tasks/{task}/activities', [Activity_logController::class, 'index']);

    Route::apiResource('workspaces.projects.tasks.checklists', ChecklistController::class)->only('store', 'update', 'destroy');
    // Route::post('/workspaces/{workspace}/projects/{project}/tasks/{task}/checklists/{checklist}/checklist_item', [ChecklistController::class, 'updatestatus']);
    Route::post('/workspaces/{workspace}/projects/{project}/tasks/{task}/checklists/{checklist}/items', [ChecklistItemController::class, 'store']);
    Route::delete('/workspaces/{workspace}/projects/{project}/tasks/{task}/checklists/{checklist}/items/{item}', [ChecklistItemController::class, 'destroy']);
    Route::patch('/workspaces/{workspace}/projects/{project}/tasks/{task}/checklists/{checklist}/items/{item}/tik', [ChecklistItemController::class, 'tik']);

    Route::apiResource('workspaces.projects.tasks.subtasks', SubtaskController::class)->only('index', 'store', 'destroy', 'update');

    Route::apiResource('workspaces.projects.tasks.comments', CommentController::class)->only('store', 'destroy', 'update', 'index');

    Route::apiResource('workspaces.projects.tasks.attachments', AttachmentController::class)->only('index', 'store', 'destroy');
    Route::get('/workspaces/{workspace}/projects/{project}/tasks/{task}/attachments/{attachment}/download', [AttachmentController::class, 'download']);

    Route::apiResource('workspaces.projects.tasks.time_logs', Time_logController::class)->only('index', 'store', 'destroy');

    // برای نمایش بورد کانبان و تسک‌های مرتب‌شده
    Route::get('/workspaces/{workspace}/projects/{project}/kanban', [KanbanController::class, 'index'])->name('projects.kanban');
    // برای آپدیت موقعیت و وضعیت تسک (جابه‌جایی در کانبان)
    Route::patch('/workspaces/{workspace}/projects/{project}/tasks/{task}/updateposition', [KanbanController::class, 'updateposition'])->name('tasks.updateposition');

    Route::get('/workspaces/{workspace}/projects/{project}/export_csv', [ProjectExportController::class, 'exportcsv']);

    Route::get('/projects/{project}/dashboard', [DashboardController::class, 'projectdashboard']);

    Route::post('/logout', [ApiAuthController::class, 'logout']);
});
