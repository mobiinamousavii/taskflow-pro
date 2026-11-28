<?php

namespace Tests\Feature\Models;

use App\Models\activity_log;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Activity_logTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_log_relations_are_correct()
    {

        $user = User::factory()->create();
        $task = Task::factory()->create();

        $log = new activity_log();
        $log->forceFill([
            'task_id'    => $task->id,
            'user_id'    => $user->id,
            'description' => 'توضیحات تستی',
            'action'     => 'created',
            'old_value'  => ['status' => 'todo'],
            'new_value'  => ['status' => 'inprogress'],
        ]);
        $log->save();

        //  چک کردن روابط:
        // آیا لاگ به کاربر (کسی که عملیات رو انجام داده) وصل هست؟
        $this->assertTrue($log->user->is($user));

        // آیا لاگ به تسک وصل هست؟
        $this->assertTrue($log->task->is($task));

        //چک کردن Casts (مهم‌ترین بخش این تست):
        // آیا فیلدهای JSON به درستی به آرایه تبدیل شدن؟
        $this->assertIsArray($log->old_value);
        $this->assertIsArray($log->new_value);
        $this->assertEquals('todo', $log->old_value['status']);
    }
}
