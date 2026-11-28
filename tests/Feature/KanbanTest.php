<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsWorkspace;
use Tests\TestCase;

class KanbanTest extends TestCase
{
    use RefreshDatabase, BuildsWorkspace;

    private function boardUrl($workspace, $project): string
    {
        return "/api/v1/workspaces/{$workspace->id}/projects/{$project->id}/kanban";
    }

    private function moveUrl($workspace, $project, Task $task): string
    {
        return "/api/v1/workspaces/{$workspace->id}/projects/{$project->id}/tasks/{$task->id}/updateposition";
    }

    private function statusNamed(Project $project, string $name)
    {
        return $project->status()->where('name', $name)->firstOrFail();
    }

    private function pos(Task $task): int
    {
        return $task->fresh()->position;
    }

    //نمایش بورد (index)

    // عضو پروژه با اجازه‌ی مشاهده، بورد با تسک‌هاش میبینه
    public function test_project_member_can_see_board_with_tasks(): void
    {
        // $this->withoutExceptionHandling();
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $this->makeTask($project, $owner, ['title' => 'کار یک']);
        $member = $this->makeMember($workspace, ['view_projects'], $project);
        Sanctum::actingAs($member);

        $this->getJson($this->boardUrl($workspace, $project))
            ->assertSuccessful()
            ->assertJsonCount(5, 'data')
            ->assertJsonFragment(['title' => 'کار یک']);
    }

    // عضو ورک‌اسپیس که عضو پروژه نیست، بورد نمسبینه
    public function test_workspace_member_outside_project_cannot_see_board(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $outsider = $this->makeMember($workspace, ['view_projects']);
        Sanctum::actingAs($outsider);

        $this->getJson($this->boardUrl($workspace, $project))->assertForbidden();
    }

    // عضو پروژه بدون اجازه‌ی مشاهده، بورد نمیبینه
    public function test_project_member_without_view_permission_cannot_see_board(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $member = $this->makeMember($workspace, [], $project);
        Sanctum::actingAs($member);

        $this->getJson($this->boardUrl($workspace, $project))->assertForbidden();
    }

    // جابه‌جایی داخل یک ستون 

    // تسک پایین رو  بالا ببریم: بقیه یکی پایین میرن
    public function test_moving_task_up_shifts_others_down(): void
    {
        $this->withoutExceptionHandling();
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $todo = $this->statusNamed($project, 'todo');

        $a = $this->makeTask($project, $owner, ['title' => 'A', 'status_id' => $todo->id, 'position' => 0]);
        $b = $this->makeTask($project, $owner, ['title' => 'B', 'status_id' => $todo->id, 'position' => 1]);
        $c = $this->makeTask($project, $owner, ['title' => 'C', 'status_id' => $todo->id, 'position' => 2]);
        $d = $this->makeTask($project, $owner, ['title' => 'D', 'status_id' => $todo->id, 'position' => 3]);
        Sanctum::actingAs($owner);

        $this->patchJson($this->moveUrl($workspace, $project, $d), [
            'status_id' => $todo->id,
            'position' => 0,
        ])->assertSuccessful();

        $this->assertSame(0, $this->pos($d));
        $this->assertSame(1, $this->pos($a));
        $this->assertSame(2, $this->pos($b));
        $this->assertSame(3, $this->pos($c));
    }

    // تسک بالا رو  پایین ببریم: بقیه یکی بالا میان
    public function test_moving_task_down_shifts_others_up(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $todo = $this->statusNamed($project, 'todo');
        $a = $this->makeTask($project, $owner, ['title' => 'A', 'status_id' => $todo->id, 'position' => 0]);
        $b = $this->makeTask($project, $owner, ['title' => 'B', 'status_id' => $todo->id, 'position' => 1]);
        $c = $this->makeTask($project, $owner, ['title' => 'C', 'status_id' => $todo->id, 'position' => 2]);
        $d = $this->makeTask($project, $owner, ['title' => 'D', 'status_id' => $todo->id, 'position' => 3]);
        Sanctum::actingAs($owner);

        $this->patchJson($this->moveUrl($workspace, $project, $a), [
            'status_id' => $todo->id,
            'position' => 2,
        ])->assertSuccessful();

        $this->assertSame(0, $this->pos($b));
        $this->assertSame(1, $this->pos($c));
        $this->assertSame(2, $this->pos($a));
        $this->assertSame(3, $this->pos($d));
    }

    // جابه‌جایی بین ستون‌ها 

    // تسک از todo به inprogress بره: ستون مبدأ بسته میشه و ستون مقصد جا خالی میکن
    public function test_moving_task_to_another_column_updates_both_columns(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $todo = $this->statusNamed($project, 'todo');
        $inprogress = $this->statusNamed($project, 'inprogress');

        $a = $this->makeTask($project, $owner, ['title' => 'A', 'status_id' => $todo->id, 'position' => 0]);
        $b = $this->makeTask($project, $owner, ['title' => 'B', 'status_id' => $todo->id, 'position' => 1]);
        $c = $this->makeTask($project, $owner, ['title' => 'C', 'status_id' => $todo->id, 'position' => 2]);
        $e = $this->makeTask($project, $owner, ['title' => 'E', 'status_id' => $inprogress->id, 'position' => 0]);
        $f = $this->makeTask($project, $owner, ['title' => 'F', 'status_id' => $inprogress->id, 'position' => 1]);
        Sanctum::actingAs($owner);

        $this->patchJson($this->moveUrl($workspace, $project, $b), [
            'status_id' => $inprogress->id,
            'position' => 0,
        ])->assertSuccessful();

        $this->assertSame($inprogress->id, $b->fresh()->status_id);
        $this->assertSame(0, $this->pos($b));
        $this->assertSame(1, $this->pos($e));
        $this->assertSame(2, $this->pos($f));

        $this->assertSame(0, $this->pos($a));
        $this->assertSame(1, $this->pos($c));
    }

    //قواعد و خطاها 

    // ستون یه پروژه‌ی دیگه قبول نمیشه
    public function test_status_from_another_project_is_rejected(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $otherProject = $this->makeProject($workspace, $owner, 'other');
        $otherStatus = $this->statusNamed($otherProject, 'todo');
        $task = $this->makeTask($project, $owner);
        Sanctum::actingAs($owner);

        $this->patchJson($this->moveUrl($workspace, $project, $task), [
            'status_id' => $otherStatus->id,
            'position' => 0,
        ])->assertJsonValidationErrors(['status_id']);
    }

    // پوزیشن منفی قبول نمیشه
    public function test_negative_position_is_rejected(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $todo = $this->statusNamed($project, 'todo');
        $task = $this->makeTask($project, $owner, ['status_id' => $todo->id]);
        Sanctum::actingAs($owner);

        $this->patchJson($this->moveUrl($workspace, $project, $task), [
            'status_id' => $todo->id,
            'position' => -1,
        ])->assertJsonValidationErrors(['position']);
    }

    // تسک منقضی‌شده قابل جابه‌جایی نیست
    public function test_overdue_task_cannot_be_moved(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $todo = $this->statusNamed($project, 'todo');
        $inprogress = $this->statusNamed($project, 'inprogress');
        $task = $this->makeTask($project, $owner, [
            'status_id' => $todo->id,
            'deadline' => now()->subDays(2),
        ]);
        Sanctum::actingAs($owner);

        $this->patchJson($this->moveUrl($workspace, $project, $task), [
            'status_id' => $inprogress->id,
            'position' => 0,
        ])->assertStatus(422)
            ->assertJson(['status' => 'error']);

        $this->assertSame($todo->id, $task->fresh()->status_id);
    }

    // عضو بدون اجازه‌ی edit_task نمیتونه تسک رو جابه‌جا کنه
    public function test_member_without_edit_permission_cannot_move_task(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $todo = $this->statusNamed($project, 'todo');
        $task = $this->makeTask($project, $owner, ['status_id' => $todo->id]);
        $viewer = $this->makeMember($workspace, ['view_task'], $project);
        Sanctum::actingAs($viewer);

        $this->patchJson($this->moveUrl($workspace, $project, $task), [
            'status_id' => $todo->id,
            'position' => 0,
        ])->assertForbidden();
    }

    // completed_at 

    // ورود به ستون done، زمان تکمیل رو پر میکنه
    public function test_moving_to_done_sets_completed_at(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $done = $this->statusNamed($project, 'done');
        $task = $this->makeTask($project, $owner);
        Sanctum::actingAs($owner);

        $this->patchJson($this->moveUrl($workspace, $project, $task), [
            'status_id' => $done->id,
            'position' => 0,
        ])->assertSuccessful();

        $this->assertNotNull($task->fresh()->completed_at);
    }

    // خروج از ستون done، زمان تکمیل رو خالی میکنه
    public function test_moving_out_of_done_clears_completed_at(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $done = $this->statusNamed($project, 'done');
        $todo = $this->statusNamed($project, 'todo');
        $task = $this->makeTask($project, $owner, [
            'status_id' => $done->id,
            'completed_at' => now(),
        ]);
        Sanctum::actingAs($owner);

        $this->patchJson($this->moveUrl($workspace, $project, $task), [
            'status_id' => $todo->id,
            'position' => 0,
        ])->assertSuccessful();

        $this->assertNull($task->fresh()->completed_at);
    }
}
