<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsWorkspace;
use Tests\TestCase;

class TimeLogTest extends TestCase
{
    use RefreshDatabase, BuildsWorkspace;

    private User $owner;
    private $workspace;
    private $project;
    private $task;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->owner, $this->workspace] = $this->makeWorkspace();
        $this->project = $this->makeProject($this->workspace, $this->owner);
        $this->task = $this->makeTask($this->project, $this->owner);
    }

    private function url(?string $suffix = null): string
    {
        $base = "/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/tasks/{$this->task->id}/time_logs";

        return $suffix ? "{$base}/{$suffix}" : $base;
    }

    // عضو پروژه با دسترسی ثبت و دیدن تایم‌لاگ (بدون دسترسی حذف)
    private function logger(): User
    {
        return $this->makeMember(
            $this->workspace,
            ['view_task', 'view_time_log', 'create_time_log'],
            $this->project
        );
    }

    // عضو پروژه با دسترسی حذف تایم‌لاگ
    private function deleter(): User
    {
        return $this->makeMember(
            $this->workspace,
            ['view_task', 'view_time_log', 'create_time_log', 'delete_time_log'],
            $this->project
        );
    }

    // عضو ورک‌اسپیس ولی خارج از پروژه
    private function outsider(): User
    {
        return $this->makeMember(
            $this->workspace,
            ['view_task', 'view_time_log', 'create_time_log', 'delete_time_log']
        );
    }

    // کاربر  بدون پرمیشن
    private function stranger(): User
    {
        return User::factory()->create();
    }

    // 1. store: ثبت زمان با کاربر دارای پرمیشن و بررسی فیلدها
    public function test_member_with_permission_can_store_time_log(): void
    {
        $member = $this->logger();
        $loggedAt = now()->subHour()->toDateTimeString();

        Sanctum::actingAs($member);
        $this->postJson($this->url(), [
            'minutes' => 90,
            'description' => 'پیاده‌سازی بخش تایم‌لاگ',
            'logged_at' => $loggedAt,
        ])->assertSuccessful()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('message', 'زمان با موفقیت ثبت شد.')
            ->assertJsonPath('data.minutes', 90);

        $this->assertDatabaseHas('time_logs', [
            'task_id' => $this->task->id,
            'user_id' => $member->id,
            'minutes' => 90,
            'description' => 'پیاده‌سازی بخش تایم‌لاگ',
        ]);
    }

    // 2. store validations: ولیدیشن‌ها با کاربر دارای پرمیشن
    public function test_store_time_log_validation_rules(): void
    {
        Sanctum::actingAs($this->logger());

        $this->postJson($this->url(), [])->assertJsonValidationErrors(['minutes']);
        $this->postJson($this->url(), ['minutes' => 0])->assertJsonValidationErrors(['minutes']);
        $this->postJson($this->url(), [
            'minutes' => 10,
            'description' => str_repeat('الف', 501),
        ])->assertJsonValidationErrors(['description']);
    }

    // 3. store permissions: کاربر بیرون از پروژه یا بدون پرمیشن نمیتونه زمان ثبت کنه
    public function test_outsider_and_stranger_cannot_store_time_log(): void
    {
        Sanctum::actingAs($this->outsider());
        $this->postJson($this->url(), ['minutes' => 30])->assertForbidden();

        Sanctum::actingAs($this->stranger());
        $this->postJson($this->url(), ['minutes' => 30])->assertForbidden();

        $this->assertDatabaseMissing('time_logs', ['task_id' => $this->task->id]);
    }

    // 4. index: جمع دقیقه و ساعت و لیست تایم‌لاگ‌های همون تسک
    public function test_index_returns_total_minutes_hours_and_own_task_logs(): void
    {
        $member = $this->logger();
        $otherTask = $this->makeTask($this->project, $this->owner);

        // تایم‌لاگ تسک دیگه نباید در لیست این تسک بیاد
        $otherTask->timelogs()->create([
            'user_id' => $member->id,
            'minutes' => 60,
            'logged_at' => now(),
        ]);

        Sanctum::actingAs($member);
        $this->postJson($this->url(), ['minutes' => 90])->assertSuccessful();
        $this->postJson($this->url(), ['minutes' => 30])->assertSuccessful();

        $this->getJson($this->url())
            ->assertSuccessful()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('totalminutes', 120)
            ->assertJsonPath('totalhours', 2)
            ->assertJsonCount(2, 'data');
    }

    // 5. index permissions: کاربر بیرون از پروژه یا بدون پرمیشن نمیتونه لیست رو ببینه
    public function test_outsider_and_stranger_cannot_view_time_logs(): void
    {
        Sanctum::actingAs($this->outsider());
        $this->getJson($this->url())->assertForbidden();

        Sanctum::actingAs($this->stranger());
        $this->getJson($this->url())->assertForbidden();
    }

    // 6. destroy: حذف با پرمیشن حذف، و رد شدن برای کاربر بدون پرمیشن  
    public function test_delete_time_log_permissions(): void
    {
        $member = $this->logger();
        $deleter = $this->deleter();

        Sanctum::actingAs($member);
        $logId = $this->postJson($this->url(), ['minutes' => 45])->json('data.id');

        // بدون پرمیشن حذف
        $this->deleteJson($this->url((string) $logId))->assertForbidden();
        $this->assertDatabaseHas('time_logs', ['id' => $logId]);

        // کاربر بدون پرمیشن
        Sanctum::actingAs($this->stranger());
        $this->deleteJson($this->url((string) $logId))->assertForbidden();

        // با پرمیشن حذف
        Sanctum::actingAs($deleter);
        $this->deleteJson($this->url((string) $logId))
            ->assertSuccessful()
            ->assertJsonPath('status', 'success')
            ->assertJson(['message' => 'زمان ثبت‌شده با موفقیت حذف شد.']);

        $this->assertDatabaseMissing('time_logs', ['id' => $logId]);
    }
}