<?php

namespace Tests\Feature\Models;

use App\Models\project_status;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_status_relations_are_correct()
    {
        $project = Project::factory()->create();

        //یه وضعیت (ستون کانبان) برای این پروژه می‌سازیم
        $status = new project_status();
        $status->forceFill([
            'project_id' => $project->id,
            'name'       => 'inprogress',
        ]);
        $status->save();

        // یه تسک می‌سازیم که به این وضعیت وصل ه
        $task = new Task();
        $task->forceFill([
            'project_id' => $project->id,
            'status_id'  => $status->id,
            'title'      => 'تسک تستی',
            'creator_id' => User::factory()->create()->id,
        ]);
        $task->save();

        // حالا روابط رو چک می‌کنیم:

        // آیا این وضعیت به پروژه وصل هست؟ (belongsTo)
        $this->assertTrue($status->project->is($project));

        // آیا این وضعیت، تسک‌های خودش رو می‌بینه؟ (hasMany)
        $this->assertCount(1, $status->task);
        $this->assertTrue($status->task->first()->is($task));
    }
}
