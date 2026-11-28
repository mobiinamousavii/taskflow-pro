<?php

namespace Tests\Feature\Models;

use App\Models\notification;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_receive_and_read_notification()
    {
        $user = User::factory()->create();

        //ارسال یک نوتیفیکیشن فیک برای کاربر
        $user->notify(new TaskAssignedNotification(
            Task::factory()->create()
        ));

        //چک میکنیم آیا نوتیفیکیشن توی دیتابیس ذخیره شده
        $this->assertCount(1, $user->notifications);
        
        $notification = $user->notifications->first();
        
        //چک میکنیم آیا نوتیفیکیشن خونده نشده
        $this->assertNull($notification->read_at);

        // خوندن نوتیفیکیشن (Mark as read)
        $notification->markAsRead();

        // چک میکنیم آیا زمان خونده شدنش ثبت شد
        $this->assertNotNull($notification->fresh()->read_at);
    }
}