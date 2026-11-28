<?php

namespace Tests\Feature\Models;

use App\Models\subtask;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubtaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_subtask_relations_are_correct()
    {
        $task = Task::factory()->create();
        
    
        $subtask = new subtask();
        $subtask->forceFill([
            'task_id' => $task->id,
            'title'   => 'ساب‌تسک تستی',
        ]);
        $subtask->save();

    
        $this->assertTrue($subtask->task->is($task));
        $this->assertCount(1, $task->subtasks);
    }
}