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
            default => 'تسک (' . $event->action . ') انجام شد',
        };

        $oldValue = [];
        $newValue = [];

        foreach ((array) $event->newvalue as $key => $value) {
            // رابطه‌ها (مثل project) و زمانو  نگه نداره
            if (is_array($value) || in_array($key, ['created_at', 'updated_at'])) {
                continue;
            }

            $old = $event->oldvalue[$key] ?? null;

            // فقط وقتی فیلد واقعاً عوض شده، ذخیره کن
            if ($old != $value) {
                $oldValue[$key] = $old;
                $newValue[$key] = $value;
            }
        }

        // در آپدیت، اگه چیزی عوض نشده، لاگ نساز
        if ($event->action === 'updated' && empty($newValue)) {
            return;
        }

        activity_log::create([
            'user_id' => Auth::id() ?? $event->task->creator_id ?? $event->task->assignee_id,
            'task_id' => $event->task->id,
            'action' => $event->action,
            'description' => $description,
            'old_value' => $event->action === 'created' ? null : $oldValue,
            'new_value' => $newValue,
        ]);
    }
}
