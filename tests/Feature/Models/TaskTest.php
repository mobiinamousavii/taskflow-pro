<?php

namespace Tests\Feature\Models;

use App\Models\Attachment;
use App\Models\Checklist;
use App\Models\Comment;
use App\Models\Project;
use App\Models\project_status;
use App\Models\subtask;
use App\Models\task;
use App\Models\time_log;
use App\Models\User;
use App\Models\Workspace;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;
    private User $assignee;
    private Workspace $workspace;
    private Project $project;
    private project_status $status;

    protected function setUp(): void
    {
        parent::setUp();

        $this->creator = User::factory()->create();
        $this->assignee = User::factory()->create();

        $this->workspace = new Workspace();
        $this->workspace->forceFill([
            'name'     => 'Test Workspace',
            'owner_id' => $this->creator->id,
        ]);
        $this->workspace->save();

        $this->project = new Project();
        $this->project->forceFill([
            'workspace_id' => $this->workspace->id,
            'name'         => 'Test Project',
            'created_by'   => $this->creator->id,
            'start_date'   => now()->toDateString(),
            'deadline' => now()->addDays(10)->toDateString(),
        ]);
        $this->project->save();

        $this->status = new project_status();
        $this->status->forceFill([
            'project_id' => $this->project->id,
            'name'       => 'todo',
        ]);
        $this->status->save();
    }

    private function createTask(array $attributes = []): task
    {
        $t = new task();
        $t->forceFill(array_merge([
            'project_id'  => $this->project->id,
            'status_id'   => $this->status->id,
            'creator_id'  => $this->creator->id,
            'assignee_id' => $this->assignee->id,
            'title'       => 'Default Task Title',
            'description' => 'Default task description',
            'priority'    => 'medium',
            'start_date'  => now(),
            'deadline'    => now()->addDays(3),
        ], $attributes));
        $t->save();

        return $t;
    }

    // ACCESSORS 

    public function test_is_overdue_accessor_returns_true_when_past_deadline_and_not_completed(): void
    {
        $overdueTask = $this->createTask([
            'deadline'     => now()->subDay(),
            'completed_at' => null,
        ]);

        $completedLateTask = $this->createTask([
            'deadline'     => now()->subDay(),
            'completed_at' => now(),
        ]);

        $futureTask = $this->createTask([
            'deadline'     => now()->addDay(),
            'completed_at' => null,
        ]);

        $noDeadlineTask = $this->createTask([
            'deadline'     => null,
            'completed_at' => null,
        ]);

        $this->assertTrue($overdueTask->is_overdue);
        $this->assertFalse($completedLateTask->is_overdue);
        $this->assertFalse($futureTask->is_overdue);
        $this->assertFalse($noDeadlineTask->is_overdue);
    }

    public function test_is_blocked_accessor_depends_on_incomplete_dependencies(): void
    {
        $blocker = $this->createTask(['title' => 'Blocker Task', 'completed_at' => null]);
        $dependentTask = $this->createTask(['title' => 'Dependent Task']);

        $dependentTask->dependencies()->attach($blocker->id);

        $this->assertTrue($dependentTask->fresh()->is_blocked);

        // وقتی تسک پیش‌نیاز کامل بشه مسدود بودن برداشته میشه
        $blocker->update(['completed_at' => now()]);

        $this->assertFalse($dependentTask->fresh()->is_blocked);
    }

    //  RELATIONSHIPS

    public function test_task_belongs_to_project_status_creator_and_assignee(): void
    {
        $t = $this->createTask();
        $this->assertTrue($t->project->is($this->project));
        $this->assertTrue($t->status->is($this->status));
        $this->assertTrue($t->creator->is($this->creator));
        $this->assertTrue($t->assignee->is($this->assignee));
    }

    public function test_task_has_many_checklists_subtasks_comments_attachments_and_timelogs(): void
    {
        $t = $this->createTask();

        $checklist = new Checklist();
        $checklist->forceFill([
            'task_id' => $t->id,
            'title'   => 'Check item',
        ]);
        $checklist->save();

        $sub = new subtask();
        $sub->forceFill([
            'task_id' => $t->id,
            'title'   => 'Sub item',
        ]);
        $sub->save();

        $comment = new Comment();
        $comment->forceFill([
            'task_id' => $t->id,
            'user_id' => $this->creator->id,
            'body'    => 'A comment',
        ]);
        $comment->save();

        $attachment = new Attachment();
        $attachment->forceFill([
            'task_id'       => $t->id,
            'user_id'       => $this->creator->id,
            'original_name' => 'file.pdf',
            'file_path'     => 'attachments/file.pdf',
            'file_size'     => 100,
            'file_type'     => 'application/pdf',
        ]);
        $attachment->save();

        $log = new time_log();
        $log->forceFill([
            'task_id'   => $t->id,
            'user_id'   => $this->assignee->id,
            'minutes'   => 45,
            'logged_at' => now(),
        ]);
        $log->save();

        $this->assertCount(1, $t->checklists);
        $this->assertCount(1, $t->subtasks);
        $this->assertCount(1, $t->comments);
        $this->assertCount(1, $t->attachments);
        $this->assertCount(1, $t->timelogs);
    }

    public function test_dependencies_and_dependents_relationships_work_both_ways(): void
    {
        $prerequisite = $this->createTask(['title' => 'Prerequisite']);
        $waitingTask = $this->createTask(['title' => 'Waiting']);

        $waitingTask->dependencies()->attach($prerequisite->id);

        $this->assertTrue($waitingTask->dependencies->contains($prerequisite));
        $this->assertTrue($prerequisite->dependents->contains($waitingTask));
    }

    // SCOPES 

    public function test_search_scope_filters_by_title_or_description(): void
    {
        $matchTitle = $this->createTask(['title' => 'Login API Endpoint', 'description' => 'Auth']);
        $matchDesc = $this->createTask(['title' => 'Database', 'description' => 'Optimize login query']);
        $other = $this->createTask(['title' => 'Billing', 'description' => 'Invoice PDF']);

        $results = task::search('login')->pluck('id');

        $this->assertTrue($results->contains($matchTitle->id));
        $this->assertTrue($results->contains($matchDesc->id));
        $this->assertFalse($results->contains($other->id));
    }

    public function test_status_priority_assigned_to_and_creator_scopes(): void
    {
        $otherStatus = new project_status();
        $otherStatus->forceFill([
            'project_id' => $this->project->id,
            'name'       => 'done',
        ]);
        $otherStatus->save();

        $otherUser = User::factory()->create();

        $matching = $this->createTask([
            'status_id'   => $this->status->id,
            'priority'    => 'high',
            'assignee_id' => $this->assignee->id,
            'creator_id'  => $this->creator->id,
        ]);

        $this->createTask([
            'status_id'   => $otherStatus->id,
            'priority'    => 'low',
            'assignee_id' => $otherUser->id,
            'creator_id'  => $otherUser->id,
        ]);

        $filtered = task::where('status_id', $this->status->id)
            ->priority('high')
            ->assignedTo($this->assignee->id)
            ->creator($this->creator->id)
            ->get();

        $this->assertCount(1, $filtered);
        $this->assertTrue($filtered->first()->is($matching));
    }
    public function test_overdue_and_due_date_scopes(): void
    {
        Carbon::setTestNow('2026-12-05 10:00:00');
        $targetDate = Carbon::parse('2026-12-10');

        // تسک منقضی: گذشته، تمام‌نشده، و روزش با targetDate فرق دارد
        $overdue = $this->createTask([
            'deadline'     => now()->subDays(2),
            'completed_at' => null,
        ]);

        // تسک در روز targetDate
        $dueOnDate = $this->createTask([
            'deadline'     => $targetDate->copy()->setTime(14, 30),
            'completed_at' => null,
        ]);

        $this->assertTrue(task::overdue()->pluck('id')->contains($overdue->id));
        $this->assertFalse(task::overdue()->pluck('id')->contains($dueOnDate->id));

        $dueResults = task::dueDate($targetDate->toDateString())->pluck('id');
        $this->assertTrue($dueResults->contains($dueOnDate->id));
        $this->assertFalse($dueResults->contains($overdue->id));

        Carbon::setTestNow();
    }
}
