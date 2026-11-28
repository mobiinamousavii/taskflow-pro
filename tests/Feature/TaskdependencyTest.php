<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsWorkspace;
use Tests\TestCase;

class TaskDependencyTest extends TestCase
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
        $base = "/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/tasks/{$this->task->id}/dependencies";

        return $suffix ? "{$base}/{$suffix}" : $base;
    }

    private function editor(): User
    {
        return $this->makeMember($this->workspace, ['view_task', 'edit_task'], $this->project);
    }


    private function viewer(): User
    {
        return $this->makeMember($this->workspace, ['view_task'], $this->project);
    }

    // شماره‌ی ردیف وابستگی  از دیتابیس 
    private function rowId(int $dependsOnId): int
    {
        return DB::table('task_dependencies')
            ->where('task_id', $this->task->id)
            ->where('depends_on_task_id', $dependsOnId)
            ->value('id');
    }

    //استور

    public function test_owner_can_add_dependency_in_same_project(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])
            ->assertSuccessful()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('task_dependencies', [
            'task_id' => $this->task->id,
            'depends_on_task_id' => $other->id,
        ]);
    }

    public function test_editor_can_add_dependency(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->editor());

        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])
            ->assertSuccessful();

        $this->assertDatabaseHas('task_dependencies', [
            'task_id' => $this->task->id,
            'depends_on_task_id' => $other->id,
        ]);
    }

    public function test_viewer_cannot_add_dependency(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->viewer());

        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])
            ->assertForbidden();

        $this->assertDatabaseMissing('task_dependencies', [
            'task_id' => $this->task->id,
            'depends_on_task_id' => $other->id,
        ]);
    }

    public function test_depends_on_task_id_is_required(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), [])
            ->assertJsonValidationErrors(['depends_on_task_id']);
    }

    public function test_task_cannot_depend_on_itself(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => $this->task->id])
            ->assertJsonValidationErrors(['depends_on_task_id']);
    }

    public function test_task_from_another_project_cannot_be_dependency(): void
    {
        $otherProject = $this->makeProject($this->workspace, $this->owner, 'other');
        $foreign = $this->makeTask($otherProject, $this->owner);
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => $foreign->id])
            ->assertJsonValidationErrors(['depends_on_task_id']);
    }
    public function test_duplicate_dependency_is_rejected(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])
            ->assertSuccessful();

        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])
            ->assertJsonValidationErrors(['depends_on_task_id']);
    }

    public function test_nonexistent_task_is_rejected(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => 999999])
            ->assertJsonValidationErrors(['depends_on_task_id']);
    }

    //دیستروی

    public function test_editor_can_remove_dependency_without_deleting_tasks(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);
        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])->assertSuccessful();

        $rowId = $this->rowId($other->id);

        Sanctum::actingAs($this->editor());

        $this->deleteJson($this->url((string) $rowId))
            ->assertSuccessful()
            ->assertJson(['message' => 'وابستگی تسک با موفقیت حذف شد']);

        $this->assertDatabaseMissing('task_dependencies', ['id' => $rowId]);
        $this->assertDatabaseHas('tasks', ['id' => $other->id]);
    }

    public function test_viewer_cannot_remove_dependency(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);
        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])->assertSuccessful();

        $rowId = $this->rowId($other->id);

        Sanctum::actingAs($this->viewer());

        $this->deleteJson($this->url((string) $rowId))->assertForbidden();

        $this->assertDatabaseHas('task_dependencies', ['id' => $rowId]);
    }

    public function test_removing_dependency_only_affects_its_own_task(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        $anotherTask = $this->makeTask($this->project, $this->owner);

        Sanctum::actingAs($this->owner);
        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])->assertSuccessful();

        // وابستگی تسک دیگری به همین تسک، نباید با حذف اولی پاک بشه
        DB::table('task_dependencies')->insert([
            'task_id' => $anotherTask->id,
            'depends_on_task_id' => $other->id,
        ]);
        $ownRowId = $this->rowId($other->id);
        $foreignRowId = DB::table('task_dependencies')
            ->where('task_id', $anotherTask->id)
            ->value('id');

        $this->deleteJson($this->url((string) $foreignRowId))
            ->assertSuccessful();

        $this->assertDatabaseHas('task_dependencies', ['id' => $ownRowId]);
        $this->assertDatabaseHas('task_dependencies', ['id' => $foreignRowId]);
    }
}
