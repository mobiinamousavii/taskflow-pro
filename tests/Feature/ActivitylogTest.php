<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsWorkspace;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase, BuildsWorkspace;

    private const TABLE = 'activity_logs';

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

    private function taskUrl(?string $suffix = null): string
    {
        $base = "/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/tasks";

        return $suffix ? "{$base}/{$suffix}" : $base;
    }

    private function activityUrl(): string
    {
        return $this->taskUrl("{$this->task->id}/activities");
    }

    private function logCountFor($task): int
    {
        return DB::table(self::TABLE)->where('task_id', $task->id)->count();
    }

    //ثبت خودکار فعالیت 

    public function test_creating_task_records_activity(): void
    {
        Sanctum::actingAs($this->owner);

        $response = $this->postJson($this->taskUrl(), [
            'title' => 'تسک جدید',
            'status_id' => $this->task->status_id,
            'priority' => 'medium',
        ])->assertSuccessful();

        $newTaskId = $response->json('data.id');

        $this->assertDatabaseHas(self::TABLE, [
            'task_id' => $newTaskId,
            'user_id' => $this->owner->id,
        ]);
    }

    public function test_updating_task_records_activity(): void
    {
        $before = $this->logCountFor($this->task);
        Sanctum::actingAs($this->owner);

        $this->putJson($this->taskUrl($this->task->id), [
            'title' => 'عنوان تغییر کرده',
            'status_id' => $this->task->status_id,
            'priority' => 'high',
        ])->assertSuccessful();

        $this->assertGreaterThan($before, $this->logCountFor($this->task));
    }

    public function test_moving_task_on_board_records_activity(): void
    {
        $inprogress = $this->project->status()->where('name', 'inprogress')->firstOrFail();
        $before = $this->logCountFor($this->task);
        Sanctum::actingAs($this->owner);

        $this->patchJson($this->taskUrl("{$this->task->id}/updateposition"), [
            'status_id' => $inprogress->id,
            'position' => 0,
        ])->assertSuccessful();

        $this->assertGreaterThan($before, $this->logCountFor($this->task));
    }

    // نمایش تایم‌لاین (index) 

    public function test_timeline_shows_who_did_the_action(): void
    {
        Sanctum::actingAs($this->owner);

        $this->putJson($this->taskUrl($this->task->id), [
            'title' => 'تغییر',
            'status_id' => $this->task->status_id,
            'priority' => 'low',
        ])->assertSuccessful();

        $this->getJson($this->activityUrl())
            ->assertSuccessful()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.data.0.user.id', $this->owner->id);
    }

    public function test_timeline_is_paginated_to_twenty_items(): void
    {
        for ($i = 0; $i < 25; $i++) {
            DB::table(self::TABLE)->insert([
                'task_id' => $this->task->id,
                'user_id' => $this->owner->id,
                'description' => 'تست',
                'action' => 'updated',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Sanctum::actingAs($this->owner);

        $this->getJson($this->activityUrl())
            ->assertSuccessful()
            ->assertJsonPath('data.total', 25)
            ->assertJsonCount(20, 'data.data');
    }
    public function test_project_member_with_view_permission_can_see_timeline(): void
    {
        $viewer = $this->makeMember($this->workspace, ['view_task'], $this->project);
        Sanctum::actingAs($viewer);

        $this->getJson($this->activityUrl())->assertSuccessful();
    }

    public function test_member_without_view_permission_cannot_see_timeline(): void
    {
        $member = $this->makeMember($this->workspace, [], $this->project);
        Sanctum::actingAs($member);

        $this->getJson($this->activityUrl())->assertForbidden();
    }

    public function test_workspace_member_outside_project_cannot_see_timeline(): void
    {
        $outsider = $this->makeMember($this->workspace, ['view_task']);
        Sanctum::actingAs($outsider);

        $this->getJson($this->activityUrl())->assertForbidden();
    }

    public function test_guest_cannot_see_timeline(): void
    {
        $this->getJson($this->activityUrl())->assertUnauthorized();
    }
}
