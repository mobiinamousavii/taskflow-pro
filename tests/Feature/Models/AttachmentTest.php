<?php

namespace Tests\Feature\Models;

use App\Models\Attachment;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttachmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_attachment_relations_are_correct()
    {
     
        $user = User::factory()->create();
        $task = Task::factory()->create();

        // ساخت فایل پیوست (فقط با ستون‌هایی که توی دیتابیس )
        $attachment = new Attachment();
        $attachment->forceFill([
            'task_id'       => $task->id,
            'user_id'       => $user->id,
            'original_name' => 'file.pdf',
            'file_path'     => 'attachments/file.pdf',
            'file_size'     => 102400,
            'file_type'     => 'application/pdf',
        ]);
        $attachment->save();

        // چک کردن روابط:
        $this->assertTrue($attachment->user->is($user));
        $this->assertTrue($attachment->task->is($task));
    }
}