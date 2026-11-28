<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationTest extends TestCase
{
    use RefreshDatabase;

    // ───────── وجود جدول‌ها ─────────

    public function test_all_required_tables_exist(): void
    {
        $tables = [
            'users',
            'workspaces',
            'workspace_users',
            'workspace_invitations',
            'projects',
            'project_users',
            'project_statuses',
            'tasks',
            'task_dependencies',
            'subtasks',
            'checklists',
            'checklist_items',
            'comments',
            'attachments',
            'time_logs',
            'activity_logs',
            'notifications',
            'permissions',
            'roles',
            'role_permissions',
            'jobs',
            'failed_jobs',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "جدول {$table} وجود ندارد");
        }
    }

    // ───────── ستون‌های مهم ─────────

    public function test_tasks_table_has_important_columns(): void
    {
        foreach (['project_id', 'status_id', 'creator_id', 'assignee_id', 'position', 'deadline', 'completed_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('tasks', $column), "ستون {$column} در tasks نیست");
        }
    }

    public function test_project_statuses_has_completion_flag(): void
    {
        $this->assertTrue(Schema::hasColumn('project_statuses', 'is_completed'));
    }

    // ───────── ایندکس‌ها ─────────

    // ستون‌های کلیدی باید ایندکس داشته باشند تا جستجو سریع باشد
    public function test_tasks_has_index_on_foreign_keys_and_filters(): void
    {
        $indexedColumns = collect(Schema::getIndexes('tasks'))
            ->pluck('columns')
            ->flatten()
            ->unique()
            ->all();

        foreach (['project_id', 'status_id', 'assignee_id'] as $column) {
            $this->assertContains($column, $indexedColumns, "روی {$column} ایندکس نیست");
        }
    }

    // ───────── قیدهای یکتا ─────────

    // یک وابستگی تکراری نباید در دیتابیس ثبت شود
    public function test_task_dependencies_pair_is_unique(): void
    {
        $hasUniquePair = collect(Schema::getIndexes('task_dependencies'))
            ->contains(fn($index) => $index['unique'] && $index['columns'] === ['task_id', 'depends_on_task_id']);

        $this->assertTrue($hasUniquePair, 'قید یکتا برای (task_id, depends_on_task_id) وجود ندارد');
    }
}
