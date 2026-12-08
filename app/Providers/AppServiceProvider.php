<?php

namespace App\Providers;

use App\Events\TaskActivityEvent;
use App\Listeners\LogTaskActivityListener;
use App\Models\Attachment;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\Comment;
use App\Models\project;
use App\Models\project_status;
use App\Models\subtask;
use App\Models\task;
use App\Models\task_dependencies;
use App\Models\time_log;
use App\Models\workspace;
use App\Observers\TaskObserver;
use App\Policies\AttachmentPolicy;
use App\Policies\ChecklistitemPolicy;
use App\Policies\ChecklistPolicy;
use App\Policies\CommentPolicy;
use App\Policies\ProjectPolicy;
use App\Policies\ProjectstatusPolicy;
use App\Policies\SubtaskPolicy;
use App\Policies\Task_dependencyPolicy;
use App\Policies\TaskPolicy;
use App\Policies\Time_logPolicy;
use App\Policies\WorkspacePolicy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(workspace::class, WorkspacePolicy::class);
        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(project::class, ProjectPolicy::class);
        Gate::policy(Comment::class, CommentPolicy::class);
        Gate::policy(Attachment::class, AttachmentPolicy::class);
        Gate::policy(subtask::class, SubtaskPolicy::class);
        Gate::policy(Checklist::class, ChecklistPolicy::class);
        Gate::policy(ChecklistItem::class, ChecklistitemPolicy::class);
        Gate::policy(time_log::class, Time_logPolicy::class);
        Gate::policy(task_dependencies::class, Task_dependencyPolicy::class);
        Gate::policy(project_status::class, ProjectstatusPolicy::class);
    }
}
