<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsWorkspace;
use Tests\TestCase;

class ProjectStatusAndExportTest extends TestCase
{
    use RefreshDatabase, BuildsWorkspace;

    private User $owner;
    private $workspace;
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->owner, $this->workspace] = $this->makeWorkspace();
        $this->project = $this->makeProject($this->workspace, $this->owner);
    }

    private function statusesUrl(?int $statusId = null): string
    {
        $base = "/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/statuses";

        return $statusId ? "{$base}/{$statusId}" : $base;
    }

    private function exportUrl(Project $project): string
    {
        return "/api/v1/workspaces/{$this->workspace->id}/projects/{$project->id}/export_csv";
    }

    // کاربری با اجازه‌های داده‌شده؛ اگه $inProject=true باشه عضو پروژه هم هست
    // کارش اینه کاربر جدید برای تست بسازه و هم‌زمان مشخص کنه چه دسترسی‌هایی داشته باشه و عضو این پروژه هست یا نه
    private function memberWith(array $slugs, bool $inProject = true): User
    {
        return $this->makeMember($this->workspace, $slugs, $inProject ? $this->project : null);
    }

    //ProjectStatusController 

    public function test_marking_status_as_completed_at_on_its_tasks(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $project = $this->makeProject($workspace, $owner);
        $review = $this->project->status()->where('name', 'review')->first();
        $task = $this->makeTask($project, $owner, ['status_id' => $review->id]);
        Sanctum::actingAs($this->owner);

        // dd([
        //     'actor' => Auth::id(),
        //     'owner' => $this->owner->id,
        //     'is_member' => $this->project->hasMember($this->owner),
        //     'can_update' => $this->owner->can('update', $this->project),
        // ]);

        // dd([
        //     'url' => "/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/statuses/{$review->id}",
        //     'review_project'=>$review->project_id,
        //     'project'=>$this->project->id,
        // ]);

        $this->putJson(
            "/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/statuses/{$review->id}",
            [
                'is_completed' => true,
            ]
        )->assertSuccessful();

        $this->assertNotNull($task->fresh()->completed_at);
    }

    //لیست ستونا

    public function test_owner_gets_five_default_statuses_in_order(): void
    {
        Sanctum::actingAs($this->owner);

        $this->getJson($this->statusesUrl())
            ->assertSuccessful()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.name', 'backlog')
            ->assertJsonPath('data.4.name', 'done');
    }

    public function test_outsider_cannot_list_statuses(): void
    {
        $outsider = $this->memberWith(['view_projects'], false);
        Sanctum::actingAs($outsider);

        $this->getJson($this->statusesUrl())->assertForbidden();
    }

    // اضافه کردن ستون 

    public function test_owner_can_add_status_at_the_end(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->statusesUrl(), ['name' => 'تست'])
            ->assertSuccessful();

        $this->assertDatabaseHas('project_statuses', [
            'project_id' => $this->project->id,
            'name' => 'تست',
            'position' => 6,
            'is_completed' => false,
        ]);
    }

    public function test_project_member_with_edit_permission_can_add_status(): void
    {
        $editor = $this->memberWith(['edit_projects']);
        Sanctum::actingAs($editor);

        $this->postJson($this->statusesUrl(), ['name' => 'ستون ویرایشگر'])
            ->assertSuccessful();

        $this->assertDatabaseHas('project_statuses', ['name' => 'ستون ویرایشگر']);
    }

    public function test_user_without_edit_permission_cannot_add_status(): void
    {
        $viewer = $this->memberWith(['view_projects']);
        Sanctum::actingAs($viewer);

        $this->postJson($this->statusesUrl(), ['name' => 'hack'])->assertForbidden();

        $this->assertDatabaseMissing('project_statuses', ['name' => 'hack']);
    }

    public function test_status_name_is_required(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->statusesUrl(), [])
            ->assertJsonValidationErrors(['name']);
    }

    //تغییر اسم و ترتیب 

    public function test_owner_can_rename_status(): void
    {
        $status = $this->project->status()->where('name', 'todo')->first();
        Sanctum::actingAs($this->owner);

        $this->putJson($this->statusesUrl($status->id), ['name' => 'آماده'])
            ->assertSuccessful();

        $this->assertDatabaseHas('project_statuses', ['id' => $status->id, 'name' => 'آماده']);
    }

    public function test_owner_can_change_status_position(): void
    {
        $status = $this->project->status()->where('name', 'todo')->first();
        Sanctum::actingAs($this->owner);
        $this->putJson($this->statusesUrl($status->id), ['position' => 4])
            ->assertSuccessful();

        $this->assertDatabaseHas('project_statuses', ['id' => $status->id, 'position' => 4]);
    }

    public function test_user_without_edit_permission_cannot_rename_status(): void
    {
        $status = $this->project->status()->where('name', 'todo')->first();
        $viewer = $this->memberWith(['view_projects']);
        Sanctum::actingAs($viewer);


        $this->putJson($this->statusesUrl($status->id), ['name' => 'hack'])
            ->assertForbidden();

        $this->assertDatabaseHas('project_statuses', ['id' => $status->id, 'name' => 'todo']);
    }

    public function test_status_of_another_project_cannot_be_updated(): void
    {
        $otherProject = $this->makeProject($this->workspace, $this->owner, 'other');
        $foreignStatus = $otherProject->status()->first();
        Sanctum::actingAs($this->owner);

        $this->putJson($this->statusesUrl($foreignStatus->id), ['name' => 'hack'])
            ->assertNotFound();
    }

    // حذف ستون 

    public function test_owner_can_delete_empty_status(): void
    {
        $status = $this->project->status()->where('name', 'review')->first();
        Sanctum::actingAs($this->owner);

        $this->deleteJson($this->statusesUrl($status->id))
            ->assertSuccessful()
            ->assertJson(['message' => 'وضعیت حذف شد']);

        $this->assertDatabaseMissing('project_statuses', ['id' => $status->id]);
    }

    public function test_status_with_tasks_cannot_be_deleted(): void
    {
        $done = $this->project->status()->where('name', 'done')->first();
        $this->makeTask($this->project, $this->owner, ['status_id' => $done->id]);
        Sanctum::actingAs($this->owner);

        $this->deleteJson($this->statusesUrl($done->id))
            ->assertStatus(422);

        $this->assertDatabaseHas('project_statuses', ['id' => $done->id]);
    }

    public function test_user_without_delete_permission_cannot_delete_status(): void
    {
        $status = $this->project->status()->where('name', 'review')->first();
        $viewer = $this->memberWith(['view_projects']);
        Sanctum::actingAs($viewer);

        $this->deleteJson($this->statusesUrl($status->id))->assertForbidden();

        $this->assertDatabaseHas('project_statuses', ['id' => $status->id]);
    }

    // ProjectExportController

    public function test_member_with_export_permission_gets_csv_file(): void
    {
        $member = $this->memberWith(['export_csv']);
        Sanctum::actingAs($member);

        $response = $this->get($this->exportUrl($this->project))->assertOk();

        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString("project-{$this->project->id}-tasks-", (string) $response->headers->get('content-disposition'));
    }

    public function test_csv_contains_header_row(): void
    {
        Sanctum::actingAs($this->owner);

        $content = $this->get($this->exportUrl($this->project))->streamedContent();

        $this->assertStringContainsString('Task', $content);
        $this->assertStringContainsString('Status', $content);
        $this->assertStringContainsString('Priority', $content);
        $this->assertStringContainsString('Assignee', $content);
        $this->assertStringContainsString('Deadline', $content);
    }

    public function test_csv_contains_task_data(): void
    {
        $assignee = $this->memberWith(['view_task'], true);
        $todo = $this->project->status()->where('name', 'todo')->first();
        $this->makeTask($this->project, $this->owner, [
            'title' => 'تسک گزارش',
            'status_id' => $todo->id,
            'priority' => 'high',
            'assignee_id' => $assignee->id,
            'deadline' => now()->addDays(3),
        ]);
        Sanctum::actingAs($this->owner);

        $content = $this->get($this->exportUrl($this->project))->streamedContent();

        $this->assertStringContainsString('تسک گزارش', $content);
        $this->assertStringContainsString('todo', $content);
        $this->assertStringContainsString('high', $content);
        $this->assertStringContainsString($assignee->name, $content);
    }

    public function test_task_without_assignee_and_deadline_shows_placeholders(): void
    {
        $this->makeTask($this->project, $this->owner, ['title' => 'بدون مسئول']);
        Sanctum::actingAs($this->owner);

        $content = $this->get($this->exportUrl($this->project))->streamedContent();

        $this->assertStringContainsString('Unassigned', $content);
        $this->assertStringContainsString('No Deadline', $content);
    }

    public function test_workspace_member_outside_project_cannot_export(): void
    {
        $outsider = $this->memberWith(['export_csv'], false);
        Sanctum::actingAs($outsider);

        $this->get($this->exportUrl($this->project))->assertForbidden();
    }

    public function test_project_member_without_export_permission_cannot_export(): void
    {
        $viewer = $this->memberWith(['view_projects']);
        Sanctum::actingAs($viewer);

        $this->get($this->exportUrl($this->project))->assertForbidden();
    }
}
