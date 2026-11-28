<?php

namespace Tests\Feature\Models;

use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChecklistTest extends TestCase
{
    use RefreshDatabase;

    public function test_checklist_relations_and_progress_are_correct()
    {
        // ساخت تسک و کاربر
        $user = User::factory()->create();
        $task = Task::factory()->create();

        // ساخت چک‌لیست
        $checklist = new Checklist();
        $checklist->forceFill([
            'task_id' => $task->id,
            'title'   => 'چک‌لیست تستی',
        ]);
        $checklist->save();

        // ساخت سه آیتم برای چک‌لیست (۲ تای اول تکمیل شده، یکی نه)
        $item1 = new ChecklistItem();
        $item1->forceFill(['checklist_id' => $checklist->id, 'title' => 'آیتم ۱', 'is_completed' => true])->save();

        $item2 = new ChecklistItem();
        $item2->forceFill(['checklist_id' => $checklist->id, 'title' => 'آیتم ۲', 'is_completed' => true])->save();

        $item3 = new ChecklistItem();
        $item3->forceFill(['checklist_id' => $checklist->id, 'title' => 'آیتم ۳', 'is_completed' => false])->save();

        // چک کردن روابط:
        // آیا چک‌لیست به تسک وصل هست؟
        $this->assertTrue($checklist->task->is($task)); 
        
        // آیا چک‌لیست ۳ تا آیتم داره؟
        $this->assertCount(3, $checklist->items);

        // چک کردن درصد پیشرفت (Progress):
        // چون ۲ تا از ۳ تا آیتم تکمیل شدن، باید بشه ۶۷ درصد
        $this->assertEquals(67, $checklist->progress);
    }
}