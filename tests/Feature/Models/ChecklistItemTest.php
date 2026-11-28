<?php

namespace Tests\Feature\Models;

use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChecklistItemTest extends TestCase
{
    use RefreshDatabase;

    public function test_checklist_item_relations_are_correct()
    {
        //یه تسک و یه کاربر می‌سازیم
        $user = User::factory()->create();
        $task = Task::factory()->create();

        // چون چک‌لیست فکتوری نداره، دستی می‌سازیمش
        $checklist = new Checklist();
        $checklist->forceFill([
            'task_id' => $task->id,
            'title'   => 'چک‌لیست تستی',
        ]);
        $checklist->save();

        // یه آیتم برای این چک‌لیست 
        $item = new ChecklistItem();
        $item->forceFill([
            'checklist_id' => $checklist->id,
            'title'        => 'آیتم اول',
        ]);
        $item->save();

        //آیا این آیتم به چک‌لیست درست وصل شده؟
        $this->assertTrue($item->checklist->is($checklist));
        $this->assertInstanceOf(Checklist::class, $item->checklist);
    }
}