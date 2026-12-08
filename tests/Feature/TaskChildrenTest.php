<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsWorkspace;
use Tests\TestCase;

class TaskChildrenTest extends TestCase
{
    // مربوط به ساب تسک و چک لیست و چک لیست ایتم
    use RefreshDatabase, BuildsWorkspace;

    private User $owner;
    private $workspace;
    private $project;
    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->owner, $this->workspace] = $this->makeWorkspace();
        $this->project = $this->makeProject($this->workspace, $this->owner);
        $this->task = $this->makeTask($this->project, $this->owner);
    }

    private function taskUrl(?string $suffix = null): string
    {
        $base = "/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/tasks/{$this->task->id}";

        return $suffix ? "{$base}/{$suffix}" : $base;
    }

    // عضو پروژه‌ای که فقط دسترسیای داده‌شده رو داره
    private function memberWith(array $slugs, bool $inProject = true): User
    {
        return $this->makeMember($this->workspace, $slugs, $inProject ? $this->project : null);
    }

    private function viewer(): User
    {
        return $this->memberWith(['view_task']);
    }

    private function editor(): User
    {
        return $this->memberWith([
            'view_task',
            'edit_task',
            'delete_task',
            'edit_checklist',
            'delete_checklist_item',
            'create_subtask',
            'delete_subtask'
        ]);
    }

    // ساب تسک

    public function test_owner_can_create_and_list_subtasks(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->taskUrl('subtasks'), ['title' => 'زیرتسک اول'])
            ->assertSuccessful();

        $this->getJson($this->taskUrl('subtasks'))
            ->assertSuccessful()
            ->assertJsonFragment(['title' => 'زیرتسک اول']);
    }

    public function test_editor_can_create_subtask(): void
    {
        Sanctum::actingAs($this->editor());

        $this->postJson($this->taskUrl('subtasks'), ['title' => 'زیرتسک ویرایشگر'])
            ->assertSuccessful();

        $this->assertDatabaseHas('subtasks', ['title' => 'زیرتسک ویرایشگر']);
    }

    public function test_viewer_cannot_create_subtask(): void
    {
        Sanctum::actingAs($this->viewer());

        $this->postJson($this->taskUrl('subtasks'), ['title' => 'hack'])
            ->assertForbidden();

        $this->assertDatabaseMissing('subtasks', ['title' => 'hack']);
    }

    public function test_outsider_cannot_list_subtasks(): void
    {
        Sanctum::actingAs($this->memberWith(['view_task'], false));

        $this->getJson($this->taskUrl('subtasks'))->assertForbidden();
    }

    public function test_editor_can_delete_subtask(): void
    {
        Sanctum::actingAs($this->editor());
        $subtaskId = $this->postJson($this->taskUrl('subtasks'), ['title' => 'حذف شود'])
            ->json('data.id');

        $this->deleteJson($this->taskUrl("subtasks/{$subtaskId}"))
            ->assertSuccessful();

        $this->assertDatabaseMissing('subtasks', ['id' => $subtaskId]);
    }

    public function test_viewer_cannot_delete_subtask(): void
    {
        Sanctum::actingAs($this->owner);
        $subtaskId = $this->postJson($this->taskUrl('subtasks'), ['title' => 'بماند'])
            ->json('data.id');

        Sanctum::actingAs($this->viewer());

        $this->deleteJson($this->taskUrl("subtasks/{$subtaskId}"))
            ->assertForbidden();

        $this->assertDatabaseHas('subtasks', ['id' => $subtaskId]);
    }

    // چک‌لیست 

    public function test_owner_can_create_checklist(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->taskUrl('checklists'), ['title' => 'قبل از انتشار'])
            ->assertSuccessful();

        $this->assertDatabaseHas('checklists', ['title' => 'قبل از انتشار', 'task_id' => $this->task->id]);
    }
    public function test_viewer_cannot_create_checklist(): void
    {
        Sanctum::actingAs($this->viewer());

        $this->postJson($this->taskUrl('checklists'), ['title' => 'hack'])
            ->assertForbidden();
    }

    public function test_editor_can_rename_checklist(): void
    {
        Sanctum::actingAs($this->owner);
        $checklistId = $this->postJson($this->taskUrl('checklists'), ['title' => 'قدیمی'])
            ->json('data.id');

        Sanctum::actingAs($this->editor());

        $this->putJson($this->taskUrl("checklists/{$checklistId}"), ['title' => 'جدید'])
            ->assertSuccessful();

        $this->assertDatabaseHas('checklists', ['id' => $checklistId, 'title' => 'جدید']);
    }

    public function test_viewer_cannot_rename_checklist(): void
    {
        Sanctum::actingAs($this->owner);
        $checklistId = $this->postJson($this->taskUrl('checklists'), ['title' => 'ثابت'])
            ->json('data.id');

        Sanctum::actingAs($this->viewer());

        $this->putJson($this->taskUrl("checklists/{$checklistId}"), ['title' => 'hack'])
            ->assertForbidden();

        $this->assertDatabaseHas('checklists', ['id' => $checklistId, 'title' => 'ثابت']);
    }

    //آیتم چک‌لیست 

    public function test_items_are_added_and_progress_is_calculated(): void
    {
        Sanctum::actingAs($this->owner);
        $checklistId = $this->postJson($this->taskUrl('checklists'), ['title' => 'پیشرفت'])
            ->json('data.id');

        $itemIds = [];
        for ($i = 1; $i <= 4; $i++) {
            $itemIds[] = $this->postJson($this->taskUrl("checklists/{$checklistId}/items"), ['title' => "آیتم {$i}"])
                ->assertSuccessful()
                ->json('data.items.' . ($i - 1) . '.id');
        }

        $this->patchJson($this->taskUrl("checklists/{$checklistId}/items/{$itemIds[0]}/tik"))
            ->assertSuccessful()
            ->assertJsonPath('progress', 25);

        $this->patchJson($this->taskUrl("checklists/{$checklistId}/items/{$itemIds[1]}/tik"))
            ->assertJsonPath('progress', 50);

        $this->patchJson($this->taskUrl("checklists/{$checklistId}/items/{$itemIds[0]}/tik"))
            ->assertJsonPath('progress', 25);
    }

    public function test_viewer_cannot_toggle_item(): void
    {
        Sanctum::actingAs($this->owner);
        $checklistId = $this->postJson($this->taskUrl('checklists'), ['title' => 'x'])->json('data.id');
        $itemId = $this->postJson($this->taskUrl("checklists/{$checklistId}/items"), ['title' => 'y'])
            ->json('data.items.0.id');

        Sanctum::actingAs($this->viewer());

        $this->patchJson($this->taskUrl("checklists/{$checklistId}/items/{$itemId}/tik"))
            ->assertForbidden();
    }

    public function test_editor_can_delete_item(): void
    {
        Sanctum::actingAs($this->owner);
        $checklistId = $this->postJson($this->taskUrl('checklists'), ['title' => 'x'])->json('data.id');
        $itemId = $this->postJson($this->taskUrl("checklists/{$checklistId}/items"), ['title' => 'حذف'])
            ->json('data.items.0.id');

        Sanctum::actingAs($this->editor());

        $this->deleteJson($this->taskUrl("checklists/{$checklistId}/items/{$itemId}"))
            ->assertSuccessful();

        $this->assertDatabaseMissing('checklist_items', ['id' => $itemId]);
    }

    public function test_viewer_cannot_delete_item(): void
    {
        Sanctum::actingAs($this->owner);
        $checklistId = $this->postJson($this->taskUrl('checklists'), ['title' => 'x'])->json('data.id');
        $itemId = $this->postJson($this->taskUrl("checklists/{$checklistId}/items"), ['title' => 'بماند'])
            ->json('data.items.0.id');

        Sanctum::actingAs($this->viewer());

        $this->deleteJson($this->taskUrl("checklists/{$checklistId}/items/{$itemId}"))
            ->assertForbidden();

        $this->assertDatabaseHas('checklist_items', ['id' => $itemId]);
    }
}
