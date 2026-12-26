<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsWorkspace;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase, BuildsWorkspace;

    private User $owner;
    private $workspace;
    private $project;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->owner, $this->workspace] = $this->makeWorkspace();
        $this->project = $this->makeProject($this->workspace, $this->owner);
    }

    private function personalUrl(): string
    {
        return '/api/v1/dashboard/personal';
    }

    private function projectUrl(): string
    {
        return "/api/v1/projects/{$this->project->id}/dashboard";
    }

    /** @return \Illuminate\Database\Eloquent\Model|object */
    private function getStatus(string $name)
    {
        return $this->project->status()->where('name', $name)->firstOrFail();
    }

    //داشبورد شخصی 

    public function test_personal_dashboard_requires_authentication(): void
    {
        $this->getJson($this->personalUrl())->assertUnauthorized();
    }

    public function test_personal_dashboard_counts_user_tasks_correctly(): void
    {
        $user = $this->owner;
        $other = $this->makeMember($this->workspace, [], $this->project);
        $todo = $this->getStatus('todo');
        $done = $this->getStatus('done');

        // تسک فردا: فقط در My Tasks
        $this->makeTask($this->project, $user, [
            'assignee_id' => $user->id,
            'status_id' => $todo->id,
            'deadline' => now()->addDay(),
        ]);

        // تسک امروز: در My Tasks و Due Today
        $this->makeTask($this->project, $user, [
            'assignee_id' => $user->id,
            'status_id' => $todo->id,
            'deadline' => now()->endOfDay(),
        ]);

        // تسک عقب‌افتاده: در My Tasks و Overdue
        $this->makeTask($this->project, $user, [
            'assignee_id' => $user->id,
            'status_id' => $todo->id,
            'deadline' => now()->subDays(2),
        ]);

        // تسک تموم شده همین هفته: در My Tasks و Completed This Week، نه Overdue
        $this->makeTask($this->project, $user, [
            'assignee_id' => $user->id,
            'status_id' => $done->id,
            'deadline' => now()->subDays(2),
            'completed_at' => now(),
        ]);

        // تسک کاربر دیگه: نباید شمرده بشه
        $this->makeTask($this->project, $other, [
            'assignee_id' => $other->id,
            'status_id' => $todo->id,
        ]);

        Sanctum::actingAs($user);

        $data = $this->getJson($this->personalUrl())
            ->assertSuccessful()
            ->json('data');

        $this->assertSame(4, $data['My Tasks']);
        $this->assertSame(1, $data['Due Today']);
        $this->assertSame(1, $data['Overdue']);
        $this->assertSame(1, $data['Completed This Week']);
    }

    public function test_personal_dashboard_sums_time_logged_this_week(): void
    {
        $user = $this->owner;
        $task = $this->makeTask($this->project, $user, ['assignee_id' => $user->id]);

        // این هفته: ۹۰ دقیقه
        $task->timeLogs()->create([
            'user_id' => $user->id,
            'minutes' => 90,
            'logged_at' => now(),
        ]);

        // هفته‌ی قبل: نباید شمرده بشه
        $task->timeLogs()->create([
            'user_id' => $user->id,
            'minutes' => 60,
            'logged_at' => now()->subWeeks(2),
        ]);

        Sanctum::actingAs($user);

        $this->getJson($this->personalUrl())
            ->assertSuccessful()
            ->assertJsonPath('data.Time Logged This Week', '1.5 hours');
    }

    //داشبورد پروژه 

    public function test_project_dashboard_requires_authentication(): void
    {
        $this->getJson($this->projectUrl())->assertUnauthorized();
    }
    public function test_outsider_cannot_see_project_dashboard(): void
    {
        $outsider = $this->makeMember($this->workspace, ['view_projects']);
        Sanctum::actingAs($outsider);

        $this->getJson($this->projectUrl())->assertForbidden();
    }

    public function test_project_member_sees_project_dashboard_summary(): void
    {
        $todo = $this->getStatus('todo');
        $done = $this->getStatus('done');
        $inprogress = $this->getStatus('inprogress');
        $inprogress->update(['is_in_progress' => true]);

        $member = $this->makeMember($this->workspace, ['view_projects'], $this->project);

        // در حال انجام: بدون ددلاین
        $inProgressNoDeadline = $this->makeTask($this->project, $this->owner, [
            'status_id' => $inprogress->id,
            'assignee_id' => $member->id,
        ]);

        // تمام‌شده با ۴ ساعت تخمین
        $this->makeTask($this->project, $this->owner, [
            'status_id' => $done->id,
            'estimated_hours' => 4,
            'completed_at' => now(),
        ]);

        // عقب‌افتاده: ددلاین گذشته و تمام‌نشده
        $this->makeTask($this->project, $this->owner, [
            'status_id' => $todo->id,
            'deadline' => now()->subDays(3),
        ]);

        // در حال انجام با ددلاین آینده
        $this->makeTask($this->project, $this->owner, [
            'status_id' => $inprogress->id,
            'deadline' => now()->addDays(3),
        ]);

        // ۳۰ دقیقه کار روی تسک اول
        $inProgressNoDeadline->timeLogs()->create([
            'user_id' => $member->id,
            'minutes' => 30,
            'logged_at' => now(),
        ]);

        Sanctum::actingAs($member);

        $data = $this->getJson($this->projectUrl())
            ->assertSuccessful()
            ->json('data');

        $this->assertSame($this->project->name, $data['project_name']);
        $this->assertSame(4, $data['total_tasks']);
        $this->assertSame(1, $data['completed_tasks']);
        $this->assertSame(2, $data['in_progress_tasks']);
        $this->assertSame(1, $data['overdue_tasks']);
        $this->assertSame(25.0, (float) $data['progress_percentage']);
        $this->assertSame(4, (int) $data['estimated_time_hours']);
        $this->assertSame(30, (int) $data['logged_time_minutes']);
        $this->assertSame(0.5, (float) $data['logged_time_hours']);
    }

    public function test_members_summary_counts_tasks_per_assignee(): void
    {
        $member = $this->makeMember($this->workspace, ['view_projects'], $this->project);
        $todo = $this->getStatus('todo');

        $this->makeTask($this->project, $this->owner, ['status_id' => $todo->id, 'assignee_id' => $member->id]);
        $this->makeTask($this->project, $this->owner, ['status_id' => $todo->id, 'assignee_id' => $member->id]);

        Sanctum::actingAs($member);

        $summary = $this->getJson($this->projectUrl())
            ->assertSuccessful()
            ->json('data.members_summary');

        $row = collect($summary)->firstWhere('id', $member->id);

        $this->assertNotNull($row);
        $this->assertSame(2, $row['tasks_count']);
    }
}
