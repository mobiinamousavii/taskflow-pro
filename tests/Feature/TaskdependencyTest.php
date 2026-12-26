<?php

namespace Tests\Feature;

use App\Models\task_dependencies;
use App\Models\User;
use App\Policies\Task_dependencyPolicy;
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

    private function url(?string $suffix = null, $task = null, $project = null): string
    {
        $projectId = $project?->id ?? $this->project->id;
        $taskId = $task?->id ?? $this->task->id;
        $base = "/api/v1/workspaces/{$this->workspace->id}/projects/{$projectId}/tasks/{$taskId}/dependencies";

        return $suffix ? "{$base}/{$suffix}" : $base;
    }

    private function editor(): User
    {
        return $this->makeMember($this->workspace, ['view_task', 'edit_task', 'create_task', 'delete_task'], $this->project);
    }

    private function viewer(): User
    {
        return $this->makeMember($this->workspace, ['view_task'], $this->project);
    }

    private function memberWithPermissions(array $permissions, $project = null): User
    {
        return $this->makeMember($this->workspace, $permissions, $project ?? $this->project);
    }

    private function rowId(int $dependsOnId, $task = null): int
    {
        $taskId = $task?->id ?? $this->task->id;

        return (int) DB::table('task_dependencies')
            ->where('task_id', $taskId)
            ->where('depends_on_task_id', $dependsOnId)
            ->value('id');
    }

    public function test_owner_can_add_dependency_in_same_project(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);

        $response = $this->postJson($this->url(), ['depends_on_task_id' => $other->id])
            ->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('message', 'وابستگی با موفقیت ثبت شد')
            ->assertJsonStructure([
                'status',
                'message',
                'data' => [
                    '*' => [
                        'id',
                        'task_id',
                        'depends_on_task_id',
                        'created_at',
                        'updated_at',
                    ],
                ],
            ]);

        $this->assertCount(1, $response->json('data'));
        $this->assertSame($this->task->id, $response->json('data.0.task_id'));
        $this->assertSame($other->id, $response->json('data.0.depends_on_task_id'));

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
            ->assertCreated()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('task_dependencies', [
            'task_id' => $this->task->id,
            'depends_on_task_id' => $other->id,
        ]);
    }

    public function test_guest_cannot_add_dependency(): void
    {
        $other = $this->makeTask($this->project, $this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])
            ->assertUnauthorized();
    }

    public function test_guest_cannot_remove_dependency(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);
        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])->assertCreated();
        $rowId = $this->rowId($other->id);

        $this->app['auth']->forgetGuards();

        $this->deleteJson($this->url((string) $rowId))
            ->assertUnauthorized();

        $this->assertDatabaseHas('task_dependencies', ['id' => $rowId]);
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

    public function test_viewer_cannot_remove_dependency(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);
        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])->assertCreated();

        $rowId = $this->rowId($other->id);

        Sanctum::actingAs($this->viewer());

        $this->deleteJson($this->url((string) $rowId))->assertForbidden();

        $this->assertDatabaseHas('task_dependencies', ['id' => $rowId]);
    }

    public function test_user_with_only_create_task_permission_can_add_but_cannot_remove(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        $creatorOnly = $this->memberWithPermissions(['view_task', 'create_task']);

        Sanctum::actingAs($creatorOnly);
        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])
            ->assertCreated();

        $rowId = $this->rowId($other->id);

        $this->deleteJson($this->url((string) $rowId))
            ->assertForbidden();

        $this->assertDatabaseHas('task_dependencies', ['id' => $rowId]);
    }

    public function test_user_with_only_delete_task_permission_cannot_add_but_can_remove(): void
    {
        $taskA = $this->makeTask($this->project, $this->owner);
        $taskB = $this->makeTask($this->project, $this->owner);

        Sanctum::actingAs($this->owner);
        $this->postJson($this->url(null, $taskA), ['depends_on_task_id' => $this->task->id])
            ->assertCreated();
        $rowId = $this->rowId($this->task->id, $taskA);

        $deleterOnly = $this->memberWithPermissions(['view_task', 'delete_task']);
        Sanctum::actingAs($deleterOnly);

        $this->postJson($this->url(), ['depends_on_task_id' => $taskB->id])
            ->assertForbidden();

        $this->deleteJson($this->url(null, $taskA) . '/' . $rowId)
            ->assertSuccessful();

        $this->assertDatabaseMissing('task_dependencies', ['id' => $rowId]);
    }

    public function test_workspace_member_not_assigned_to_project_cannot_add_or_remove(): void
    {
        $otherProject = $this->makeProject($this->workspace, $this->owner, 'other-proj');
        $otherTask = $this->makeTask($this->project, $this->owner);

        Sanctum::actingAs($this->owner);
        $this->postJson($this->url(), ['depends_on_task_id' => $otherTask->id])->assertCreated();
        $rowId = $this->rowId($otherTask->id);

        $outsiderToMainProject = $this->memberWithPermissions(
            ['view_task', 'create_task', 'delete_task'],
            $otherProject
        );
        Sanctum::actingAs($outsiderToMainProject);

        $extraTask = $this->makeTask($this->project, $this->owner);
        $this->postJson($this->url(), ['depends_on_task_id' => $extraTask->id])
            ->assertForbidden();

        $this->deleteJson($this->url((string) $rowId))
            ->assertForbidden();

        $this->assertDatabaseHas('task_dependencies', ['id' => $rowId]);
    }

    public function test_non_member_cannot_add_or_remove_dependency(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        $otherForStranger = $this->makeTask($this->project, $this->owner);

        Sanctum::actingAs($this->owner);
        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])->assertCreated();
        $rowId = $this->rowId($other->id);

        $stranger = User::factory()->create();
        Sanctum::actingAs($stranger);

        $this->postJson($this->url(), ['depends_on_task_id' => $otherForStranger->id])
            ->assertForbidden();

        $this->deleteJson($this->url((string) $rowId))
            ->assertForbidden();

        $this->assertDatabaseHas('task_dependencies', ['id' => $rowId]);
    }

    public function test_policy_denies_unused_abilities(): void
    {
        $policy = new Task_dependencyPolicy();
        $dependency = new task_dependencies();

        $this->assertFalse($policy->viewAny($this->owner));
        $this->assertFalse($policy->view($this->owner, $dependency));
        $this->assertFalse($policy->update($this->owner, $dependency));
        $this->assertFalse($policy->restore($this->owner, $dependency));
        $this->assertFalse($policy->forceDelete($this->owner, $dependency));
    }

    public function test_depends_on_task_id_is_required(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['depends_on_task_id']);
    }

    public function test_depends_on_task_id_cannot_be_null(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['depends_on_task_id']);
    }

    public function test_task_cannot_depend_on_itself(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => $this->task->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['depends_on_task_id']);
    }

    public function test_task_from_another_project_cannot_be_dependency(): void
    {
        $otherProject = $this->makeProject($this->workspace, $this->owner, 'other');
        $foreign = $this->makeTask($otherProject, $this->owner);
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => $foreign->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['depends_on_task_id']);
    }

    public function test_duplicate_dependency_is_rejected(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])
            ->assertCreated();

        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['depends_on_task_id']);
    }

    public function test_nonexistent_task_is_rejected(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['depends_on_task_id']);
    }

    public function test_direct_circular_dependency_is_rejected(): void
    {
        $taskB = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => $taskB->id])
            ->assertCreated();

        $this->postJson($this->url(null, $taskB), ['depends_on_task_id' => $this->task->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['depends_on_task_id']);

        $this->assertDatabaseMissing('task_dependencies', [
            'task_id' => $taskB->id,
            'depends_on_task_id' => $this->task->id,
        ]);
    }

    public function test_indirect_circular_dependency_is_rejected(): void
    {
        $taskB = $this->makeTask($this->project, $this->owner);
        $taskC = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => $taskB->id])->assertCreated();
        $this->postJson($this->url(null, $taskB), ['depends_on_task_id' => $taskC->id])->assertCreated();

        $this->postJson($this->url(null, $taskC), ['depends_on_task_id' => $this->task->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['depends_on_task_id']);

        $this->assertDatabaseMissing('task_dependencies', [
            'task_id' => $taskC->id,
            'depends_on_task_id' => $this->task->id,
        ]);
    }

    public function test_diamond_dependency_graph_is_allowed_without_false_cycle(): void
    {
        $taskB = $this->makeTask($this->project, $this->owner);
        $taskC = $this->makeTask($this->project, $this->owner);
        $taskD = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => $taskB->id])->assertCreated();
        $this->postJson($this->url(), ['depends_on_task_id' => $taskC->id])->assertCreated();
        $this->postJson($this->url(null, $taskB), ['depends_on_task_id' => $taskD->id])->assertCreated();
        $this->postJson($this->url(null, $taskC), ['depends_on_task_id' => $taskD->id])->assertCreated();

        $this->assertDatabaseCount('task_dependencies', 4);
    }

    public function test_reverse_dependency_is_allowed_after_original_is_removed(): void
    {
        $taskB = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(), ['depends_on_task_id' => $taskB->id])->assertCreated();
        $rowId = $this->rowId($taskB->id);

        $this->deleteJson($this->url((string) $rowId))->assertSuccessful();

        $this->postJson($this->url(null, $taskB), ['depends_on_task_id' => $this->task->id])
            ->assertCreated();

        $this->assertDatabaseHas('task_dependencies', [
            'task_id' => $taskB->id,
            'depends_on_task_id' => $this->task->id,
        ]);
    }

    public function test_owner_can_remove_dependency(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);
        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])->assertCreated();

        $rowId = $this->rowId($other->id);

        $this->deleteJson($this->url((string) $rowId))
            ->assertSuccessful()
            ->assertJson(['message' => 'وابستگی تسک با موفقیت حذف شد']);

        $this->assertDatabaseMissing('task_dependencies', ['id' => $rowId]);
    }

    public function test_editor_can_remove_dependency_without_deleting_tasks(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);
        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])->assertCreated();

        $rowId = $this->rowId($other->id);

        Sanctum::actingAs($this->editor());

        $this->deleteJson($this->url((string) $rowId))
            ->assertSuccessful()
            ->assertJson(['message' => 'وابستگی تسک با موفقیت حذف شد']);

        $this->assertDatabaseMissing('task_dependencies', ['id' => $rowId]);
        $this->assertDatabaseHas('tasks', ['id' => $other->id]);
    }

    public function test_removing_nonexistent_dependency_returns_not_found(): void
    {
        Sanctum::actingAs($this->owner);

        $this->deleteJson($this->url('999999'))
            ->assertNotFound();
    }

    public function test_removing_dependency_only_affects_its_own_task(): void
    {
        $other = $this->makeTask($this->project, $this->owner);
        $anotherTask = $this->makeTask($this->project, $this->owner);

        Sanctum::actingAs($this->owner);
        $this->postJson($this->url(), ['depends_on_task_id' => $other->id])->assertCreated();

        DB::table('task_dependencies')->insert([
            'task_id' => $anotherTask->id,
            'depends_on_task_id' => $other->id,
        ]);

        $ownRowId = $this->rowId($other->id);
        $foreignRowId = DB::table('task_dependencies')
            ->where('task_id', $anotherTask->id)
            ->value('id');

        $this->deleteJson($this->url((string) $foreignRowId))
            ->assertNotFound();

        $this->assertDatabaseHas('task_dependencies', ['id' => $ownRowId]);
        $this->assertDatabaseHas('task_dependencies', ['id' => $foreignRowId]);
    }

    public function test_task_from_mismatched_project_url_returns_not_found(): void
    {
        $otherProject = $this->makeProject($this->workspace, $this->owner, 'other-project');
        $otherTask = $this->makeTask($this->project, $this->owner);
        Sanctum::actingAs($this->owner);

        $this->postJson($this->url(null, $this->task, $otherProject), ['depends_on_task_id' => $otherTask->id])
            ->assertNotFound();
    }
}