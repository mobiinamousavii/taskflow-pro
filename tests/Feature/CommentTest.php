<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\NewCommentNotification;
use App\Notifications\UserMentionedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsWorkspace;
use Tests\TestCase;

class CommentTest extends TestCase
{
    use RefreshDatabase, BuildsWorkspace;

    protected User $owner;
    protected Workspace $workspace;
    protected Project $project;
    protected User $author;
    protected Task $task;

    // قبل از هر تست، ورک‌اسپیس، پروژه، کاربر نویسنده با دسترسی‌های کامنت و یک تسک آماده می‌کنه
    protected function setUp(): void
    {
        parent::setUp();

        [$this->owner, $this->workspace] = $this->makeWorkspace();
        $this->project = $this->makeProject($this->workspace, $this->owner);

        // نویسنده: همه‌ی اجازه‌های کامنت رو داره و عضو پروژه 
        $this->author = $this->makeMember(
            $this->workspace,
            ['view_comment', 'create_comment', 'edit_comment', 'delete_comment'],
            $this->project
        );
        $this->author->update(['username' => 'author_mention']);

        $this->task = $this->makeTask($this->project, $this->author);
    }

    // آدرس کامنت‌های تسک رو می‌سازه
    private function commentsUrl(?Task $task = null): string
    {
        $task = $task ?? $this->task;

        return "/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/tasks/{$task->id}/comments";
    }

    // متن رو دقیقاً به همون شکلی که htmlspecialchars امنش می‌کنه برمی‌گردونه
    private function escaped(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    // یک کامنت تستی سریع توی دیتابیس می‌سازه
    private function makeComment(User $user, ?Task $task = null, string $body = 'کامنت تستی'): Comment
    {
        return Comment::create([
            'task_id' => ($task ?? $this->task)->id,
            'user_id' => $user->id,
            'body'    => $body,
        ]);
    }

    // ایندکس

    // لیست کامنت‌های تسک رو از جدید به قدیم همراه با اطلاعات کاربر نویسنده برگردونه
    public function test_index_returns_task_comments_with_user_and_latest_order(): void
    {
        $first = new Comment();
        $first->forceFill([
            'task_id'    => $this->task->id,
            'user_id'    => $this->owner->id,
            'body'       => 'First comment',
            'created_at' => now()->subMinutes(10),
        ])->save();

        $second = new Comment();
        $second->forceFill([
            'task_id'    => $this->task->id,
            'user_id'    => $this->owner->id,
            'body'       => 'Second comment',
            'created_at' => now(),
        ])->save();

        Sanctum::actingAs($this->owner);

        $response = $this->getJson("/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/tasks/{$this->task->id}/comments");

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.body', 'Second comment')
            ->assertJsonPath('data.0.user.id', $this->owner->id)
            ->assertJsonPath('data.0.user.name', $this->owner->name);
    }

    // کاربری که اصلاً تو این ورک‌اسپیس و پروژه نیست نتونه کامنت‌ها رو ببینه و ۴۰۳ بگیره
    public function test_index_forbidden_for_unauthorized_user_on_comments(): void
    {
        $unauthorizedUser = User::factory()->create();

        Sanctum::actingAs($unauthorizedUser);

        $response = $this->getJson("/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/tasks/{$this->task->id}/comments");

        $response->assertStatus(403);
    }

    // استور

    // اگه متن کامنت خالی فرستاده بشه ولیدیشن ارور بده
    public function test_comment_body_is_required(): void
    {
        Sanctum::actingAs($this->author);

        $this->postJson($this->commentsUrl(), [])
            ->assertJsonValidationErrors(['body']);
    }

    // متن کامنت بیشتر از ۱۰۰۰ کاراکتر باشه قبول نشه
    public function test_comment_body_cannot_be_longer_than_1000_characters(): void
    {
        Sanctum::actingAs($this->author);

        $this->postJson($this->commentsUrl(), [
            'body' => str_repeat('الف', 1001),
        ])->assertJsonValidationErrors(['body']);
    }

    // عضو مجاز پروژه بتونه کامنت ثبت کنه و کاراکترهای خطرناک/خاص توی دیتابیس escape بشن
    public function test_member_with_permission_can_store_comment_and_body_is_escaped(): void
    {
        Sanctum::actingAs($this->author);
        $rawBody = 'سلام <script>alert("xss")</script> & "test"';

        $this->postJson($this->commentsUrl(), ['body' => $rawBody])
            ->assertSuccessful()
            ->assertJsonPath('data.user_id', $this->author->id);

        $this->assertDatabaseHas('comments', [
            'task_id' => $this->task->id,
            'user_id' => $this->author->id,
            'body'    => $this->escaped($rawBody),
        ]);
    }

    // کاربری که فقط دسترسی دیدن کامنت داره ولی حق ثبت کامنت نداره نتونه کامنت بذاره
    public function test_user_without_create_permission_cannot_store_comment(): void
    {
        $viewer = $this->makeMember($this->workspace, ['view_comment'], $this->project);
        Sanctum::actingAs($viewer);

        $this->postJson($this->commentsUrl(), ['body' => 'تست بدون مجوز'])
            ->assertForbidden();

        $this->assertDatabaseMissing('comments', ['body' => 'تست بدون مجوز']);
    }

    // کسی که عضو ورک‌اسپیس هست ولی عضو این پروژه نیست نتونه روی تسک این پروژه کامنت بذاره
    public function test_workspace_member_outside_project_cannot_store_comment(): void
    {
        $outsider = $this->makeMember($this->workspace, ['create_comment']);
        Sanctum::actingAs($outsider);

        $this->postJson($this->commentsUrl(), ['body' => 'تست غیرعضو'])
            ->assertForbidden();

        $this->assertDatabaseMissing('comments', ['body' => 'تست غیرعضو']);
    }

    // وقتی کسی روی تسک کامنت می‌ذاره، برای مسئول اون تسک نوتیفیکیشن بره
    public function test_assignee_is_notified_when_another_user_comments(): void
    {
        Notification::fake();
        $assignee = $this->makeMember($this->workspace, ['view_comment'], $this->project);
        $task = $this->makeTask($this->project, $this->author, ['assignee_id' => $assignee->id]);
        Sanctum::actingAs($this->author);

        $this->postJson($this->commentsUrl($task), ['body' => 'گزارش پیشرفت'])
            ->assertSuccessful();

        Notification::assertSentTo($assignee, NewCommentNotification::class);
    }

    // اگه خودِ مسئول تسک کامنت بذاره، برای خودش نوتیف کامنت جدید نره
    public function test_assignee_is_not_notified_when_assignee_writes_comment(): void
    {
        Notification::fake();

        $task = $this->makeTask($this->project, $this->author, ['assignee_id' => $this->author->id]);
        Sanctum::actingAs($this->author);

        $this->postJson($this->commentsUrl($task), ['body' => 'خودم نوشتم'])
            ->assertSuccessful();

        Notification::assertNotSentTo($this->author, NewCommentNotification::class);
    }

    // موقع منشن کردن، فقط اعضای همین پروژه نوتیف بگیرن و کسی که بیرون پروژه است یا خود نویسنده نگیرن
    public function test_only_project_members_receive_mention_notification(): void
    {
        Notification::fake();

        $member = $this->makeMember($this->workspace, ['view_comment'], $this->project);
        $member->update(['username' => 'member_mention']);

        // عضو ورک‌اسپیس، ولی عضو این پروژه نیست
        $outsider = $this->makeMember($this->workspace, ['view_comment']);
        $outsider->update(['username' => 'outsider_mention']);

        Sanctum::actingAs($this->author);

        $this->postJson($this->commentsUrl(), [
            'body' => 'سلام @member_mention و @outsider_mention و @author_mention',
        ])->assertSuccessful();

        Notification::assertSentTo($member, UserMentionedNotification::class);
        Notification::assertNotSentTo($outsider, UserMentionedNotification::class);
        Notification::assertNotSentTo($this->author, UserMentionedNotification::class);
    }

    // کامنت 

    // نویسنده که دسترسی ویرایش داره بتونه کامنت خودش رو عوض کنه
    public function test_author_with_edit_permission_can_update_own_comment(): void
    {
        $comment = $this->makeComment($this->author);
        Sanctum::actingAs($this->author);

        $this->putJson($this->commentsUrl() . "/{$comment->id}", ['body' => 'ویرایش شده'])
            ->assertSuccessful();

        $this->assertDatabaseHas('comments', ['id' => $comment->id, 'body' => 'ویرایش شده']);
    }

    // کاربر دیگه حتی اگه دسترسی ویرایش کامنت داشته باشه، نتونه کامنت بقیه رو ویرایش کنه
    public function test_other_user_cannot_update_comment_even_with_edit_permission(): void
    {
        $editor = $this->makeMember($this->workspace, ['view_comment', 'edit_comment'], $this->project);
        $comment = $this->makeComment($this->author);
        Sanctum::actingAs($editor);

        $this->putJson($this->commentsUrl() . "/{$comment->id}", ['body' => 'hack'])
            ->assertForbidden();

        $this->assertDatabaseMissing('comments', ['id' => $comment->id, 'body' => 'hack']);
    }

    // نویسنده که دسترسی ویرایش نداره نتونه کامنت خودش رو هم ویرایش کنه
    public function test_author_without_edit_permission_cannot_update_own_comment(): void
    {
        $viewer = $this->makeMember($this->workspace, ['view_comment'], $this->project);
        $comment = $this->makeComment($viewer);
        Sanctum::actingAs($viewer);

        $this->putJson($this->commentsUrl() . "/{$comment->id}", ['body' => 'ویرایش'])
            ->assertForbidden();
    }

    //کامنت 

    // نویسنده کامنت بتونه کامنت خودش رو پاک کنه حتی اگه پرمیشن حذف کامنت بقیه رو نداشته باشه
    public function test_author_can_delete_own_comment_without_delete_permission(): void
    {
        $writer = $this->makeMember($this->workspace, ['create_comment'], $this->project);
        $comment = $this->makeComment($writer);
        Sanctum::actingAs($writer);

        $this->deleteJson($this->commentsUrl() . "/{$comment->id}")
            ->assertSuccessful()
            ->assertJson(['message' => 'کامنت با موفقیت حذف شد']);

        $this->assertDatabaseMissing('comments', ['id' => $comment->id]);
    }

    // کاربری که دسترسی حذف کامنت داره بتونه کامنت بقیه رو هم حذف کنه
    public function test_user_with_delete_permission_can_delete_others_comment(): void
    {
        $writer = $this->makeMember($this->workspace, ['create_comment'], $this->project);
        $comment = $this->makeComment($writer);
        Sanctum::actingAs($this->author); // author در setUp کامنت حذف را دارد

        $this->deleteJson($this->commentsUrl() . "/{$comment->id}")
            ->assertSuccessful();

        $this->assertDatabaseMissing('comments', ['id' => $comment->id]);
    }

    // کاربری که پرمیشن حذف نداره نتونه کامنت بقیه رو پاک کنه
    public function test_user_without_delete_permission_cannot_delete_others_comment(): void
    {
        $viewer = $this->makeMember($this->workspace, ['view_comment'], $this->project);
        $comment = $this->makeComment($this->author);
        Sanctum::actingAs($viewer);

        $this->deleteJson($this->commentsUrl() . "/{$comment->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('comments', ['id' => $comment->id]);
    }

    // اگه آی‌دی کامنت مال یه تسک دیگه باشه، توی آدرس این تسک ۴۰۴ بده و پاک نشه
    public function test_comment_from_another_task_returns_not_found(): void
    {
        $otherTask = $this->makeTask($this->project, $this->author);
        $comment = $this->makeComment($this->author, $otherTask);
        Sanctum::actingAs($this->author);

        $this->deleteJson($this->commentsUrl() . "/{$comment->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('comments', ['id' => $comment->id]);
    }


    public function test_removed_project_member_cannot_update_own_comment(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $task = $this->makeTask($project, $owner);
        $author = $this->makeMember($workspace, ['edit_comment', 'create_comment'], $project);
        $comment = Comment::create(['task_id' => $task->id, 'user_id' => $author->id, 'body' => 'x']);

        $project->users()->detach($author->id);

        Sanctum::actingAs($author);
        $this->putJson("/api/v1/workspaces/{$workspace->id}/projects/{$project->id}/tasks/{$task->id}/comments/{$comment->id}", [
            'body' => 'ویرایش',
        ])->assertForbidden();
    }

    public function test_removed_project_member_cannot_delete_own_comment(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $task = $this->makeTask($project, $owner);
        $author = $this->makeMember($workspace, ['delete_comment', 'create_comment'], $project);
        $comment = Comment::create(['task_id' => $task->id, 'user_id' => $author->id, 'body' => 'x']);

        $project->users()->detach($author->id);

        Sanctum::actingAs($author);
        $this->deleteJson("/api/v1/workspaces/{$workspace->id}/projects/{$project->id}/tasks/{$task->id}/comments/{$comment->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('comments', ['id' => $comment->id]);
    }

    public function test_removed_workspace_member_cannot_delete_own_comment(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $task = $this->makeTask($project, $owner);
        $author = $this->makeMember($workspace, ['delete_comment', 'create_comment'], $project);
        $comment = Comment::create(['task_id' => $task->id, 'user_id' => $author->id, 'body' => 'x']);

        $workspace->users()->detach($author->id);
        $project->users()->detach($author->id);

        Sanctum::actingAs($author);
        $this->deleteJson("/api/v1/workspaces/{$workspace->id}/projects/{$project->id}/tasks/{$task->id}/comments/{$comment->id}")
            ->assertForbidden();
    }
}
