<?php

namespace Tests\Feature\Models;

use App\Models\Comment;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_comment_relations_are_correct()
    {
        $user = User::factory()->create();
        $task = Task::factory()->create();

        $comment = new Comment();
        $comment->forceFill([
            'user_id' => $user->id,
            'task_id' => $task->id,
            'body'    => 'این یک کامنت تستی است.',
        ]);
        $comment->save();

        $this->assertTrue($comment->user->is($user));
        
        $this->assertTrue($comment->task->is($task));
    }
}