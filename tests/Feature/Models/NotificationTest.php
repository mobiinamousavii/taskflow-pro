<?php

namespace Tests\Feature\Models;

use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_receive_and_read_notification()
    {
        config(['queue.default' => 'sync']);
        Mail::fake();

        $user = User::factory()->create();

        $user->notify(new TaskAssignedNotification(
            Task::factory()->create()
        ));

        $user->unsetRelation('notifications');

        $this->assertCount(1, $user->notifications);

        $notification = $user->notifications->first();

        $this->assertNull($notification->read_at);

        $notification->markAsRead();

        $this->assertNotNull($notification->fresh()->read_at);
    }
}