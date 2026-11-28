<?php

namespace Tests\Feature\Models;

use App\Models\Task;
use App\Models\time_log;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimelogTest extends TestCase
{
    use RefreshDatabase;

    // تست اینکه زمان ثبت شده به درستی به یه تسک وصل میشه
    public function test_time_log_belongs_to_a_task()
    {
        $task = Task::factory()->create();
        
        $timeLog = new time_log();
        $timeLog->forceFill([
            'task_id' => $task->id,
            'user_id' => User::factory()->create()->id,
            'minutes' => 45,
            'logged_at' => now(),
        ]);
        $timeLog->save();

        // چک میکنیم آیا رابطه task درست کار میکنه
        $this->assertTrue($timeLog->task->is($task));
        $this->assertInstanceOf(Task::class, $timeLog->task);
    }

    // تست اینکه زمان ثبت شده به درستی به کاربر (کسی که زمان رو ثبت کرده) وصل میشه
    public function test_time_log_belongs_to_a_user()
    {
        $user = User::factory()->create();
        
        $timeLog = new time_log();
        $timeLog->forceFill([
            'task_id' => Task::factory()->create()->id,
            'user_id' => $user->id,
            'minutes' => 30,
            'logged_at' => now(),
        ]);
        $timeLog->save();

        // چک میکنیم آیا رابطه user درست کار میکنه
        $this->assertTrue($timeLog->user->is($user));
        $this->assertInstanceOf(User::class, $timeLog->user);
    }
}