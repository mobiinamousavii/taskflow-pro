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
    public function handle()
    {
        $now = Carbon::now();

        $upcomingTasks = Task::whereNull('completed_at')
            ->whereBetween('deadline', [$now, $now->copy()->addHours(24)])
            ->get();

        foreach ($upcomingTasks as $task) {
            // Cache::add فقط یک بار true می‌دهد، حتی اگر دو اجرا همزمان باشند
            $isFirst = Cache::add('deadline-sent-' . $task->id . '-' . $task->deadline->timestamp, true, now()->addDays(2));
            // کلید کش رو به تاریخ مهلت وصل میکنه تا اگه مهلت عوض شد اعلان جدید بره:

            if ($isFirst && $task->assignee) {
                $task->assignee->notify(new TaskDeadlineNotification($task));
            }
        }

        $overdueTasks = Task::overdue()->get();

        foreach ($overdueTasks as $task) {
            $isFirst = Cache::add('overdue-sent-' . $task->id, true, now()->addDays(30));

            if ($isFirst && $task->assignee) {
                $task->assignee->notify(new TaskOverdueNotification($task));
            }
        }

        $this->info('ددلاین‌ها بررسی شد. تعداد تسک‌های Overdue: ' . $overdueTasks->count());
    }
}
