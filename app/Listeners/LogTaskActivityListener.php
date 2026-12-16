<?php

namespace App\Listeners;

use App\Events\TaskActivityEvent;
use App\Models\activity_log;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Auth;

class LogTaskActivityListener
{
    /**
     * Create the event listener.
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     */
    public function handle(TaskActivityEvent $event): void
    {
        $description = match ($event->action) {
            'created' => 'تسک توسط کاربر ایجاد شد',
            'updated' => 'تسک توسط کاربر آپدیت شد',
            'deleted' => 'تسک توسط کاربر حذف شد',
            default   => "تسک ({$event->action}) انجام شد",
        };

        activity_log::create([
            'user_id'     => Auth::id() ?? $event->task->creator_id ?? $event->task->assignee_id,
            'task_id'     => $event->task->id,
            'action'      => $event->action,
            'description' => $description,
            'old_value'   => $event->oldvalue,
            'new_value'   => $event->newvalue,
        ]);
    }
}
