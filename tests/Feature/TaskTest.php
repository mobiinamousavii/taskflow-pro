<?php

namespace Tests\Feature;

use App\Events\TaskActivityEvent;
use App\Models\Attachment;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsWorkspace;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase, BuildsWorkspace;

    protected User $owner;
    protected $workspace;
    protected $project;
    protected $status;
    protected $done;

    protected function setUp(): void
    {
        parent::setUp();


        // dd([
        //     'env'      => app()->environment(),
        //     'default'  => config('database.default'),
        //     'database' => config('database.connections.mysql.database'),
        //     'env_db'   => env('DB_DATABASE'),
        // ]);
        [$this->owner, $this->workspace] = $this->makeWorkspace();
        $this->project = $this->makeProject($this->workspace, $this->owner);
        $this->status = $this->project->status()->orderBy('position')->first();
        $this->done = $this->project->status()->where('name', 'done')->first();
    }


    private function tasksUrl(): string
    {
        return "/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/tasks";
    }

    private function taskUrl(Task $task): string
    {
        return $this->tasksUrl() . "/{$task->id}";
    }

    // فقط مجوز مشاهده داره عضو پروژه 
    private function viewer(): User
    {
        return $this->makeMember($this->workspace, ['view_task'], $this->project);
    }

    // همه‌ی مجوزهای تسک رو داره، عضو پروژه 
    private function editor(): User
    {
        return $this->makeMember(
            $this->workspace,
            ['view_task', 'create_task', 'edit_task', 'delete_task'],
            $this->project
        );
    }

    // همه‌ی مجوزهای تسک رو داره، ولی عضو این پروژه نیست
    private function outsider(): User
    {
        return $this->makeMember(
            $this->workspace,
            ['view_task', 'create_task', 'edit_task', 'delete_task']
        );
    }

    // فقط مجوز ورک‌اسپیس داره (نه مجوز تسک)، عضو پروژه 
    private function workspaceEditor(): User
    {
        return $this->makeMember(
            $this->workspace,
            ['edit_workspace', 'delete_workspace'],
            $this->project
        );
    }

    // کاملاً خارج از این ورک‌اسپیس و پروژه
    private function stranger(): User
    {
        return User::factory()->create();
    }

    //  لیست و فیلترها 

    public function test_member_can_get_tasks_list_with_filters(): void
    {
        $editor = $this->editor();
        $otherUser = $this->viewer();
        $todo = $this->project->status()->where('name', 'todo')->first();

        $this->makeTask($this->project, $this->owner, [
            'status_id' => $this->status->id,
            'assignee_id' => $this->owner->id,
            'priority' => 'high',
            'title' => 'تسک مهم داشبورد',
            'deadline' => now()->addDays(5),
        ]);
        $this->makeTask($this->project, $this->owner, [
            'status_id' => $this->status->id,
            'assignee_id' => $this->owner->id,
            'priority' => 'high',
            'title' => 'تسک مهم دوم',
            'deadline' => now()->addDays(6),
        ]);
        $this->makeTask($this->project, $otherUser, [
            'status_id' => $todo->id,
            'assignee_id' => $otherUser->id,
            'creator_id' => $otherUser->id,
            'priority' => 'low',
            'title' => 'تسک معمولی گزارش',
            'deadline' => now()->subDays(2),
        ]);

        // تست با کاربر غیرمالک دارای مجوز تا وابسته به دور زدن Policy توسط owner نباشد
        Sanctum::actingAs($editor);

        $this->getJson($this->tasksUrl() . '?priority=high')
            ->assertSuccessful()
            ->assertJsonCount(2, 'data');

        $this->getJson($this->tasksUrl() . "?status_id={$todo->id}")
            ->assertSuccessful()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'تسک معمولی گزارش');
        $this->getJson($this->tasksUrl() . "?assignee_id={$otherUser->id}&creator_id={$otherUser->id}")
            ->assertSuccessful()
            ->assertJsonCount(1, 'data');

        $this->getJson($this->tasksUrl() . '?search=داشبورد')
            ->assertSuccessful()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'تسک مهم داشبورد');

        $this->getJson($this->tasksUrl() . '?overdue=1')
            ->assertSuccessful()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'تسک معمولی گزارش');
    }

    public function test_viewer_can_list_tasks(): void
    {
        $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->viewer());

        $this->getJson($this->tasksUrl())
            ->assertSuccessful()
            ->assertJsonCount(1, 'data');
    }

    // کاملاً غیرعضو: هیچ ورک‌اسپیسی نداره
    public function test_stranger_without_any_workspace_cannot_list_tasks(): void
    {
        $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->stranger());

        $this->getJson($this->tasksUrl())->assertForbidden();
    }

    // عضو ورک‌اسپیس دیگه ایه  نه این یکی
    public function test_member_of_other_workspace_cannot_list_tasks(): void
    {
        $this->makeTask($this->project, $this->owner);
        [, $otherWorkspace] = $this->makeWorkspace();
        Sanctum::actingAs($this->makeMember($otherWorkspace, ['view_task']));

        $this->getJson($this->tasksUrl())->assertForbidden();
    }

    // عضو همین ورک‌اسپیس، ولی عضو این پروژه نیست
    public function test_workspace_member_outside_project_cannot_list_tasks(): void
    {
        $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->outsider());

        $this->getJson($this->tasksUrl())->assertForbidden();
    }

    // عضو پروژه  ولی مجوز مشاهده‌ی تسک نداره
    public function test_project_member_without_view_task_cannot_list_tasks(): void
    {
        $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->makeMember($this->workspace, [], $this->project));

        $this->getJson($this->tasksUrl())->assertForbidden();
    }

    //  ساخت تسک 

    public function test_editor_can_create_task_and_position_is_calculated(): void
    {
        $editor = $this->editor();
        Sanctum::actingAs($editor);

        $this->postJson($this->tasksUrl(), [
            'title' => 'اولین تسک',
            'status_id' => $this->status->id,
            'priority' => 'medium',
            'deadline' => now()->addDays(3)->toDateTimeString(),
        ])
            ->assertSuccessful()
            ->assertJsonPath('data.position', 0)
            ->assertJsonPath('data.creator_id', $editor->id);

        $this->postJson($this->tasksUrl(), [
            'title' => 'دومین تسک',
            'status_id' => $this->status->id,
            'priority' => 'low',
            'deadline' => now()->addDays(3)->toDateTimeString(),
        ])
            ->assertSuccessful()
            ->assertJsonPath('data.position', 1);
    }

    public function test_owner_can_create_task(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->tasksUrl(), [
            'title' => 'تسک مالک',
            'status_id' => $this->status->id,
            'priority' => 'low',
        ])->assertSuccessful();

        $this->assertDatabaseHas('tasks', [
            'title' => 'تسک مالک',
            'creator_id' => $this->owner->id,
        ]);
    }

    public function test_viewer_cannot_create_task(): void
    {
        Sanctum::actingAs($this->viewer());

        $this->postJson($this->tasksUrl(), [
            'title' => 'hack',
            'status_id' => $this->status->id,
            'priority' => 'low',
        ])->assertForbidden();

        $this->assertDatabaseMissing('tasks', ['title' => 'hack']);
    }

    public function test_stranger_cannot_create_task(): void
    {
        Sanctum::actingAs($this->stranger());
        $this->postJson($this->tasksUrl(), [
            'title' => 'hack-stranger',
            'status_id' => $this->status->id,
            'priority' => 'low',
        ])->assertForbidden();

        $this->assertDatabaseMissing('tasks', ['title' => 'hack-stranger']);
    }

    public function test_workspace_member_outside_project_cannot_create_task(): void
    {
        Sanctum::actingAs($this->outsider());

        $this->postJson($this->tasksUrl(), [
            'title' => 'hack-outsider',
            'status_id' => $this->status->id,
            'priority' => 'low',
        ])->assertForbidden();

        $this->assertDatabaseMissing('tasks', ['title' => 'hack-outsider']);
    }

    // فقط مجوز ورک‌اسپیس داه نباید تسک بسازه
    public function test_workspace_editor_without_task_permission_cannot_create_task(): void
    {
        Sanctum::actingAs($this->workspaceEditor());

        $this->postJson($this->tasksUrl(), [
            'title' => 'hack-ws',
            'status_id' => $this->status->id,
            'priority' => 'low',
        ])->assertForbidden();

        $this->assertDatabaseMissing('tasks', ['title' => 'hack-ws']);
    }

    public function test_default_title_is_generated_when_title_is_empty(): void
    {
        Sanctum::actingAs($this->editor());

        $response = $this->postJson($this->tasksUrl(), [
            'title' => '',
            'status_id' => $this->status->id,
            'priority' => 'medium',
        ])->assertSuccessful();

        $task = Task::findOrFail($response->json('data.id'));
        $this->assertEquals('تسک شماره ' . $task->id, $task->title);
    }

    public function test_notification_is_sent_to_assignee_when_task_is_created(): void
    {
        Notification::fake();
        Event::fake();

        $assignee = $this->viewer();
        Sanctum::actingAs($this->editor());

        $this->postJson($this->tasksUrl(), [
            'title' => 'تسک با مسئول',
            'status_id' => $this->status->id,
            'assignee_id' => $assignee->id,
            'priority' => 'high',
            'deadline' => now()->addDays(4)->toDateTimeString(),
        ])->assertSuccessful();

        Notification::assertSentTo([$assignee], TaskAssignedNotification::class);
        Event::assertDispatched(TaskActivityEvent::class);
    }

    public function test_assignee_outside_project_is_rejected(): void
    {
        Sanctum::actingAs($this->editor());

        $this->postJson($this->tasksUrl(), [
            'title' => 'تسک با مسئول غیرعضو',
            'status_id' => $this->status->id,
            'assignee_id' => $this->outsider()->id,
            'priority' => 'high',
        ])->assertJsonValidationErrors(['assignee_id']);
    }

    public function test_completed_at_is_set_when_task_is_created_in_done_column(): void
    {
        Sanctum::actingAs($this->editor());

        $response = $this->postJson($this->tasksUrl(), [
            'title' => 'تسک تمام شده',
            'status_id' => $this->done->id,
            'priority' => 'low',
        ])->assertSuccessful();

        $task = Task::findOrFail($response->json('data.id'));
        $this->assertNotNull($task->completed_at);
    }

    //  نمایش یک تسک  

    public function test_project_member_can_view_single_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner, ['title' => 'جزئیات تسک']);
        Sanctum::actingAs($this->viewer());

        $this->getJson($this->taskUrl($task))
            ->assertSuccessful()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.id', $task->id)
            ->assertJsonPath('data.title', 'جزئیات تسک');
    }

    public function test_stranger_cannot_view_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->stranger());

        $this->getJson($this->taskUrl($task))->assertForbidden();
    }
    public function test_workspace_member_outside_project_cannot_view_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->outsider());

        $this->getJson($this->taskUrl($task))->assertForbidden();
    }

    public function test_project_member_without_view_task_cannot_view_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->makeMember($this->workspace, [], $this->project));

        $this->getJson($this->taskUrl($task))->assertForbidden();
    }

    //  ویرایش تسک  

    public function test_editor_can_update_task_and_trigger_events(): void
    {
        Notification::fake();
        Event::fake();

        $editor = $this->editor();
        $newAssignee = $this->viewer();
        $todo = $this->project->status()->where('name', 'todo')->first();
        $task = $this->makeTask($this->project, $this->owner, ['position' => 0]);

        Sanctum::actingAs($editor);

        $this->putJson($this->taskUrl($task), [
            'title' => 'عنوان جدید تسک',
            // 'status_id' => $todo->id,
            'assignee_id' => $newAssignee->id,
            'priority' => 'urgent',
            'deadline' => now()->addDays(5)->toDateTimeString(),
        ])
            ->assertSuccessful()
            ->assertJsonPath('data.title', 'عنوان جدید تسک');

        Notification::assertSentTo([$newAssignee], TaskAssignedNotification::class);
        Event::assertDispatched(TaskActivityEvent::class);
    }

    public function test_owner_can_update_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);

        $this->putJson($this->taskUrl($task), [
            'title' => 'ویرایش مالک',
            'status_id' => $this->status->id,
            'priority' => 'low',
        ])->assertSuccessful();

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'title' => 'ویرایش مالک']);
    }

    public function test_viewer_cannot_update_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->viewer());

        $this->putJson($this->taskUrl($task), [
            'title' => 'hack',
            'status_id' => $this->status->id,
            'priority' => 'high',
        ])->assertForbidden();

        $this->assertDatabaseMissing('tasks', ['title' => 'hack']);
    }

    public function test_stranger_cannot_update_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->stranger());

        $this->putJson($this->taskUrl($task), [
            'title' => 'hack-stranger',
            'status_id' => $this->status->id,
            'priority' => 'high',
        ])->assertForbidden();

        $this->assertDatabaseMissing('tasks', ['title' => 'hack-stranger']);
    }

    // فقط edit_workspace داره نباید تسک رو ویرایش کنه
    public function test_workspace_editor_without_task_permission_cannot_update_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->workspaceEditor());

        $this->putJson($this->taskUrl($task), [
            'title' => 'hack-ws',
            'status_id' => $this->status->id,
            'priority' => 'high',
        ])->assertForbidden();

        $this->assertDatabaseMissing('tasks', ['title' => 'hack-ws']);
    }

    public function test_workspace_member_outside_project_cannot_update_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->outsider());

        $this->putJson($this->taskUrl($task), [
            'title' => 'hack-outsider',
            'status_id' => $this->status->id,
            'priority' => 'high',
        ])->assertForbidden();

        $this->assertDatabaseMissing('tasks', ['title' => 'hack-outsider']);
    }
    public function test_completed_at_is_cleared_when_task_leaves_done_column(): void
    {
        $task = $this->makeTask($this->project, $this->owner, [
            'status_id' => $this->done->id,
            'completed_at' => now(),
        ]);
        Sanctum::actingAs($this->editor());

        $this->putJson($this->taskUrl($task), [
            'status_id' => $this->status->id,
        ])->assertStatus(422)
            ->assertJson([
                'message' => 'برای تغییر ستون از درگ کردن استفاده کنید.',
            ]);
    }

    // ویرایش توضیحات تسک تموم شده تاریخ تکمیل رو عوض نمیکنه
    public function test_editing_description_keeps_completed_at(): void
    {
        $oldDate = now()->subDays(7)->startOfSecond();
        $task = $this->makeTask($this->project, $this->owner, [
            'status_id' => $this->done->id,
            'completed_at' => $oldDate,
        ]);
        Sanctum::actingAs($this->editor());

        $this->putJson($this->taskUrl($task), [
            'title' => 'توضیحات جدید',
            'status_id' => $this->done->id,
            'priority' => 'low',
        ])->assertSuccessful();

        $this->assertEquals(
            $oldDate->toDateTimeString(),
            $task->fresh()->completed_at->toDateTimeString()
        );
    }

    public function test_overdue_task_requires_future_deadline_on_update(): void
    {
        $task = $this->makeTask($this->project, $this->owner, [
            'deadline' => now()->subDays(3),
        ]);
        Sanctum::actingAs($this->editor());

        $this->assertTrue($task->is_overdue, 'تسک باید منقضی باشد');
        $this->putJson($this->taskUrl($task), [
            'title' => 'بدون ددلاین جدید',
            'status_id' => $this->status->id,
        ])->assertJson(['message' => 'مهلت این تسک تمام شده. مهلت جدید را بفرستید.']);

        $this->putJson($this->taskUrl($task), [
            'title' => 'با ددلاین گذشته',
            'status_id' => $this->status->id,
            'deadline' => now()->subDay()->toDateTimeString(),
        ])->assertJson(['message' => 'مهلت جدید باید در آینده باشد.']);
    }

    //  حذف تسک  

    public function test_owner_can_delete_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);

        $this->deleteJson($this->taskUrl($task))
            ->assertSuccessful()
            ->assertJson(['message' => 'تسک با موفقیت حذف شد']);

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    }

    public function test_editor_can_delete_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->editor());

        $this->deleteJson($this->taskUrl($task))->assertSuccessful();

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    }

    public function test_viewer_cannot_delete_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->viewer());

        $this->deleteJson($this->taskUrl($task))->assertForbidden();

        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
    }

    public function test_stranger_cannot_delete_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->stranger());

        $this->deleteJson($this->taskUrl($task))->assertForbidden();

        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
    }

    // فقط delete_workspace داره نباید تسک رو حذف کنه
    public function test_workspace_editor_without_task_permission_cannot_delete_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->workspaceEditor());

        $this->deleteJson($this->taskUrl($task))->assertForbidden();

        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
    }

    public function test_workspace_member_outside_project_cannot_delete_task(): void
    {
        $task = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->outsider());
        $this->deleteJson($this->taskUrl($task))->assertForbidden();

        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
    }


    // تست حذف فایل زیاد روی یه تسک
    public function test_deleting_task_with_2000_attachments_removes_all_records(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create();

        // ساخت سریع ۲۰۰۰ پیوست با insert (تا تست کند نشود)
        $now = now();
        $attachments = [];

        for ($i = 1; $i <= 2000; $i++) {
            $attachments[] = [
                'task_id' => $task->id,
                'user_id' => $user->id,
                'original_name' => "file_{$i}.txt",
                'file_path' => "attachments/file_{$i}.txt",
                'file_type' => 'text/plain',
                'file_size' => 100,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            // هر ۵۰۰ تا یک بار درج می‌کنیم تا حافظه و کوئری سنگین نشود
            if (count($attachments) === 500) {
                DB::table('attachments')->insert($attachments);
                $attachments = [];
            }
        }

        // مطمئن می‌شویم ۲۰۰۰ تا واقعاً ساخته شده‌اند
        $this->assertEquals(2000, Attachment::where('task_id', $task->id)->count());

        // حذف تسک (اینجا متد booted و chunkById اجرا می‌شود)
        $task->delete();

        // بررسی اینکه هم تسک و هم تمام ۲۰۰۰ پیوست کامل پاک شده باشند
        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
        $this->assertEquals(0, Attachment::where('task_id', $task->id)->count());
    }
}
