<?php

namespace Tests\Feature;

use App\Events\TaskActivityEvent;
use App\Models\Task;
use App\Notifications\TaskAssignedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsWorkspace;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase, BuildsWorkspace;

    protected $user;
    protected $workspace;
    protected $project;
    protected $status;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->user, $this->workspace] = $this->makeWorkspace();
        $this->project = $this->makeProject($this->workspace, $this->user);
        $this->status = $this->project->status()->orderBy('position')->first();
    }

    private function tasksUrl(): string
    {
        return "/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/tasks";
    }

    // لیست و فیلترا

    public function test_user_can_get_tasks_list_with_filters(): void
    {
        $otherUser = $this->makeMember($this->workspace, ['view_task'], $this->project);

        $otherStatus = $this->project->status()->where('name', 'todo')->first();

        $this->makeTask($this->project, $this->user, [
            'status_id' => $this->status->id,
            'assignee_id' => $this->user->id,
            'priority' => 'high',
            'title' => 'تسک مهم داشبورد',
            'deadline' => now()->addDays(5),
        ]);
        $this->makeTask($this->project, $this->user, [
            'status_id' => $this->status->id,
            'assignee_id' => $this->user->id,
            'priority' => 'high',
            'title' => 'تسک مهم دوم',
            'deadline' => now()->addDays(6),
        ]);
        $this->makeTask($this->project, $otherUser, [
            'status_id' => $otherStatus->id,
            'assignee_id' => $otherUser->id,
            'creator_id' => $otherUser->id,
            'priority' => 'low',
            'title' => 'تسک معمولی گزارش',
            'deadline' => now()->subDays(2),
        ]);

        $this->actingAs($this->user)
            ->getJson($this->tasksUrl() . '?priority=high')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data.data');

        $this->actingAs($this->user)
            ->getJson($this->tasksUrl() . "?status_id={$otherStatus->id}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data');

        $this->actingAs($this->user)
            ->getJson($this->tasksUrl() . "?assignee_id={$otherUser->id}&creator_id={$otherUser->id}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data');

        $this->actingAs($this->user)
            ->getJson($this->tasksUrl() . '?search=داشبورد')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data');

        $this->actingAs($this->user)
            ->getJson($this->tasksUrl() . '?overdue=1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data');
    }

    // کریت

    public function test_user_can_create_task_and_position_is_calculated(): void
    {
        $this->actingAs($this->user)
            ->postJson($this->tasksUrl(), [
                'title' => 'اولین تسک',
                'status_id' => $this->status->id,
                'priority' => 'medium',
                'deadline' => now()->addDays(3)->toDateTimeString(),
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.position', 0)
            ->assertJsonPath('data.creator_id', $this->user->id);

        $this->actingAs($this->user)
            ->postJson($this->tasksUrl(), [
                'title' => 'دومین تسک',
                'status_id' => $this->status->id,
                'priority' => 'low',
                'deadline' => now()->addDays(3)->toDateTimeString(),
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.position', 1);
    }
    public function test_default_title_is_generated_when_title_is_empty(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson($this->tasksUrl(), [
                'title' => '',
                'status_id' => $this->status->id,
                'priority' => 'medium',
            ]);

        $response->assertStatus(200);

        $task = Task::findOrFail($response->json('data.id'));
        $this->assertEquals('تسک شماره ' . $task->id, $task->title);
    }

    public function test_notification_is_sent_to_assignee_when_task_is_created(): void
    {
        Notification::fake();
        Event::fake();

        $assignee = $this->makeMember($this->workspace, ['view_task'], $this->project);

        $this->actingAs($this->user)
            ->postJson($this->tasksUrl(), [
                'title' => 'تسک با مسئول',
                'status_id' => $this->status->id,
                'assignee_id' => $assignee->id,
                'priority' => 'high',
                'deadline' => now()->addDays(4)->toDateTimeString(),
            ])
            ->assertStatus(200);

        Notification::assertSentTo([$assignee], TaskAssignedNotification::class);
        Event::assertDispatched(TaskActivityEvent::class);
    }

    public function test_task_with_assignee_outside_project_is_rejected(): void
    {
        $outsider = $this->makeMember($this->workspace, ['view_task']);

        $this->actingAs($this->user)
            ->postJson($this->tasksUrl(), [
                'title' => 'تسک با مسئول غیرعضو',
                'status_id' => $this->status->id,
                'assignee_id' => $outsider->id,
                'priority' => 'high',
            ])
            ->assertJsonValidationErrors(['assignee_id']);
    }

    public function test_completed_at_is_set_when_task_is_created_in_done_column(): void
    {
        $done = $this->project->status()->where('name', 'done')->first();

        $response = $this->actingAs($this->user)
            ->postJson($this->tasksUrl(), [
                'title' => 'تسک تمام شده',
                'status_id' => $done->id,
                'priority' => 'low',
            ])
            ->assertStatus(200);

        $task = Task::findOrFail($response->json('data.id'));
        $this->assertNotNull($task->completed_at);
    }

    //ایندکس

    public function test_project_member_can_view_single_task(): void
    {
        $task = $this->makeTask($this->project, $this->user, ['title' => 'جزئیات تسک']);

        $this->actingAs($this->user)
            ->getJson($this->tasksUrl() . "/{$task->id}")
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.id', $task->id)
            ->assertJsonPath('data.title', 'جزئیات تسک');
    }

    public function test_workspace_member_outside_project_cannot_view_task(): void
    {
        $task = $this->makeTask($this->project, $this->user);
        $outsider = $this->makeMember($this->workspace, ['view_task']);

        $this->actingAs($outsider)
            ->getJson($this->tasksUrl() . "/{$task->id}")
            ->assertForbidden();
    }

    // ادیت

    public function test_user_can_update_task(): void
    {
        Notification::fake();
        Event::fake();

        $newAssignee = $this->makeMember($this->workspace, ['view_task'], $this->project);
        $secondStatus = $this->project->status()->where('name', 'todo')->first();

        $task = $this->makeTask($this->project, $this->user, ['position' => 0]);

        $this->actingAs($this->user)
            ->putJson($this->tasksUrl() . "/{$task->id}", [
                'title' => 'عنوان جدید تسک',
                'status_id' => $secondStatus->id,
                'assignee_id' => $newAssignee->id,
                'priority' => 'urgent',
                'deadline' => now()->addDays(5)->toDateTimeString(),
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'عنوان جدید تسک');
        Notification::assertSentTo([$newAssignee], TaskAssignedNotification::class);
        Event::assertDispatched(TaskActivityEvent::class);
    }

    public function test_member_without_edit_permission_cannot_update_task(): void
    {
        $task = $this->makeTask($this->project, $this->user);
        $viewer = $this->makeMember($this->workspace, ['view_task'], $this->project);

        $this->actingAs($viewer)
            ->putJson($this->tasksUrl() . "/{$task->id}", [
                'title' => 'hack',
                'status_id' => $this->status->id,
                'priority' => 'high',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('tasks', ['title' => 'hack']);
    }

    public function test_completed_at_is_cleared_when_task_leaves_done_column(): void
    {
        $done = $this->project->status()->where('name', 'done')->first();
        $task = $this->makeTask($this->project, $this->user, [
            'status_id' => $done->id,
            'completed_at' => now(),
        ]);

        $this->actingAs($this->user)
            ->putJson($this->tasksUrl() . "/{$task->id}", [
                'status_id' => $this->status->id,
            ])
            ->assertStatus(200);

        $this->assertNull($task->fresh()->completed_at);
    }

    public function test_overdue_task_requires_future_deadline_on_update(): void
    {
        $task = $this->makeTask($this->project, $this->user, [
            'deadline' => now()->subDays(3),
        ]);

        $this->assertTrue($task->is_overdue, 'تسک باید منقضی باشد');

        $this->actingAs($this->user)
            ->putJson($this->tasksUrl() . "/{$task->id}", [
                'title' => 'بدون ددلاین جدید',
                'status_id' => $this->status->id,
            ])
            ->assertJson(['message' => 'مهلت این تسک تمام شده. مهلت جدید را بفرستید.']);

        $this->actingAs($this->user)
            ->putJson($this->tasksUrl() . "/{$task->id}", [
                'title' => 'با ددلاین گذشته',
                'status_id' => $this->status->id,
                'deadline' => now()->subDay()->toDateTimeString(),
            ])
            ->assertJson(['message' => 'مهلت جدید باید در آینده باشد.']);
    }

    // دیستروی

    public function test_user_can_delete_task(): void
    {
        $task = $this->makeTask($this->project, $this->user);

        $this->actingAs($this->user)
            ->deleteJson($this->tasksUrl() . "/{$task->id}")
            ->assertStatus(200)
            ->assertJson(['message' => 'تسک با موفقیت حذف شد']);

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    }

    public function test_member_without_delete_permission_cannot_delete_task(): void
    {
        $task = $this->makeTask($this->project, $this->user);
        $viewer = $this->makeMember($this->workspace, ['view_task'], $this->project);

        $this->actingAs($viewer)
            ->deleteJson($this->tasksUrl() . "/{$task->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
    }
}
