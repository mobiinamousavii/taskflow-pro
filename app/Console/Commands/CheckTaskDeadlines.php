<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Task;
use App\Notifications\TaskDeadlineNotification;
use App\Notifications\TaskOverdueNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

//command یه دستور اختصاصیه که خودم میسازم تا کدارو مستقیم از ترمینال یا خودکار تو بک گراند اجراکنه   
// برعکس کنترلر که وابسته به درخواست کاربره تا اجرا بشه
// کامند وابسته به کاربر و مرورگر نیست و مستقله. کدیه که مستقیم تو ترمینال اجرا میشه یا سر ساعت مشخصی خودکار صدا زده میشه
// اینجاهم برای تسک هایی که یکم مونده به تاریخ تحویل استفاده کردم
// داخل console.php هم یه زمانبندی گزاشتم
class CheckTaskDeadlines extends Command
{
    // نام دستوری که در ترمینال فراخونی میشه
    protected $signature = 'tasks:check-deadlines';

    // توضیحات کوتاه درباره کار این دستور
    protected $description = 'بررسی تسک‌های در حال انقضا و ارسال اعلان ددلاین';

    // تو کد من کش یه یادداشته: «اعلان این تسک رو قبلاً فرستادم». برای دو روز نگهش دار و بعد خودش پاک میشه.
    // public function handle()
    // {
    //     $now = Carbon::now();

    //     $upcomingTasks = Task::whereNull('completed_at')
    //         ->whereBetween('deadline', [$now, $now->copy()->addHours(24)])
    //         ->get();

    //     foreach ($upcomingTasks as $task) {
    //         if (! $task->assignee) {
    //             continue;
    //         }

    //         $key = 'deadline-sent-' . $task->id . '-' . $task->assignee_id . '-' . $task->deadline->timestamp;
    //         $isFirst = Cache::add($key, true, now()->addDays(2));

    //         if ($isFirst) {
    //             $task->assignee->notify(new TaskDeadlineNotification($task));
    //         }
    //     }

    //     $overdueTasks = Task::overdue()->get();

    //     foreach ($overdueTasks as $task) {
    //         if (! $task->assignee) {
    //             continue;
    //         }

    //         $key = 'overdue-sent-' . $task->id . '-' . $task->assignee_id . '-' . $task->deadline?->timestamp ?? 0;
    //         $isFirst = Cache::add($key, true, now()->addDays(30));

    //         if ($isFirst) {
    //             $task->assignee->notify(new TaskOverdueNotification($task));
    //         }
    //     }

    //     $this->info('ددلاین‌ها بررسی شد. تعداد تسک‌های Overdue: ' . $overdueTasks->count());
    // }


    public function handle()
    {
        $now = Carbon::now();

        $upcomingTasks = Task::with('assignee')
            ->whereNull('completed_at')
            ->whereBetween('deadline', [$now, $now->copy()->addHours(24)])
            ->get();

        foreach ($upcomingTasks as $task) {
            if (! $task->assignee || ! $task->deadline) {
                continue;
            }

            $key = 'deadline-sent-' . $task->id . '-' . $task->assignee_id . '-' . $task->deadline->timestamp;
            if (! Cache::add($key, true, now()->addDays(2))) {
                continue;
            }

            try {
                $task->assignee->notify(new TaskDeadlineNotification($task));
            } catch (\Throwable $e) {
                Cache::forget($key);
                report($e);
            }
        }

        $overdueTasks = Task::with('assignee')->overdue()->get();

        foreach ($overdueTasks as $task) {
            if (! $task->assignee) {
                continue;
            }

            $deadlineTs = $task->deadline?->timestamp ?? 0;
            $key = 'overdue-sent-' . $task->id . '-' . $task->assignee_id . '-' . $deadlineTs;
            if (! Cache::add($key, true, now()->addDays(30))) {
                continue;
            }

            try {
                $task->assignee->notify(new TaskOverdueNotification($task));
            } catch (\Throwable $e) {
                Cache::forget($key);
                report($e);
            }
        }

        $this->info('ددلاین‌ها بررسی شد. تعداد تسک‌های Overdue: ' . $overdueTasks->count());
    }
}
