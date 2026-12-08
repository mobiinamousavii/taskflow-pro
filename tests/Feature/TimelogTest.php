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

    // عضو پروژه‌ای که فقط تسکو میبینه
    private function viewer(): User
    {
        return $this->makeMember($this->workspace, ['view_task', 'view_time_log' ,'create_time_log'], $this->project);
    }

    // عضو پروژه‌ای که میتونه تسک  ویرایش کنه
    private function editor(): User
    {
        return $this->makeMember($this->workspace, ['view_task', 'edit_task' ,'view_time_log','create_time_log' ,'delete_time_log'], $this->project);
    }

    //    ثبت زمان   -    استور

    public function test_project_member_can_log_time(): void
    {
        Sanctum::actingAs($this->viewer());

        $this->postJson($this->url(), ['minutes' => 90])
            ->assertSuccessful()
            ->assertJsonPath('data.minutes', 90);

        $this->assertDatabaseHas('time_logs', [
            'task_id' => $this->task->id,
            'minutes' => 90,
        ]);
    }

    public function test_logged_time_belongs_to_current_user(): void
    {
        $member = $this->viewer();
        Sanctum::actingAs($member);

        $this->postJson($this->url(), ['minutes' => 30])->assertSuccessful();

        $this->assertDatabaseHas('time_logs', [
            'task_id' => $this->task->id,
            'user_id' => $member->id,
        ]);
    }

    public function test_minutes_is_required(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), [])
            ->assertJsonValidationErrors(['minutes']);
    }

    public function test_minutes_must_be_at_least_one(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['minutes' => 0])
            ->assertJsonValidationErrors(['minutes']);
    }

    public function test_description_cannot_exceed_500_characters(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), [
            'minutes' => 10,
            'description' => str_repeat('الف', 501),
        ])->assertJsonValidationErrors(['description']);
    }

    public function test_outsider_cannot_log_time(): void
    {
        $outsider = $this->makeMember($this->workspace, ['view_task']);
        Sanctum::actingAs($outsider);

        $this->postJson($this->url(), ['minutes' => 30])->assertForbidden();

        $this->assertDatabaseMissing('time_logs', ['task_id' => $this->task->id]);
    }

    //    ایندکس

    public function test_index_returns_total_minutes_and_hours(): void
    {
        $member = $this->viewer();
        Sanctum::actingAs($member);

        $this->postJson($this->url(), ['minutes' => 90])->assertSuccessful();
        $this->postJson($this->url(), ['minutes' => 30])->assertSuccessful();

        $this->getJson($this->url())
            ->assertSuccessful()
            ->assertJsonPath('totalminutes', 120)
            ->assertJsonPath('totalhours', 2)
            ->assertJsonCount(2, 'data');
    }

    public function test_outsider_cannot_list_time_logs(): void
    {
        $outsider = $this->makeMember($this->workspace, ['view_task']);
        Sanctum::actingAs($outsider);

        $this->getJson($this->url())->assertForbidden();
    }

    // دیستروی
    public function test_editor_can_delete_time_log(): void
    {
        Sanctum::actingAs($this->owner);
        $logId = $this->postJson($this->url(), ['minutes' => 45])->json('data.id');

        Sanctum::actingAs($this->editor());

        $this->deleteJson($this->url($logId))
            ->assertSuccessful()
            ->assertJson(['message' => 'زمان ثبت‌شده با موفقیت حذف شد.']);

        $this->assertDatabaseMissing('time_logs', ['id' => $logId]);
    }

    public function test_viewer_cannot_delete_time_log(): void
    {
        Sanctum::actingAs($this->owner);
        $logId = $this->postJson($this->url(), ['minutes' => 45])->json('data.id');

        Sanctum::actingAs($this->viewer());

        $this->deleteJson($this->url($logId))->assertForbidden();

        $this->assertDatabaseHas('time_logs', ['id' => $logId]);
    }
}
