<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsWorkspace;
use Tests\TestCase;

class AttachmentTest extends TestCase
{
    use RefreshDatabase, BuildsWorkspace;

    private User $owner;
    private $workspace;
    private $project;
    private $task;

    // قبل از هر تست، استوریج فیک می‌سازه و یک ورک‌اسپیس، پروژه و تسک آماده می‌کنه
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake();

        [$this->owner, $this->workspace] = $this->makeWorkspace();
        $this->project = $this->makeProject($this->workspace, $this->owner);
        $this->task = $this->makeTask($this->project, $this->owner);
    }

    // آدرس اصلی اتچمنت‌های تسک رو می‌سازه؛ اگه آی‌دی یا اکشن بدی می‌چسبونه تهش
    private function url(?string $suffix = null): string
    {
        $base = "/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/tasks/{$this->task->id}/attachments";

        return $suffix ? "{$base}/{$suffix}" : $base;
    }

    // یک کاربر عضو همین پروژه با پرمیشن‌های دلخواه می‌سازه
    private function memberWith(array $slugs): User
    {
        return $this->makeMember($this->workspace, $slugs, $this->project);
    }

    // هم توی دیتابیس رکورد اتچمنت می‌سازه و اگه بخوایم فایل تستی هم توی استوریج می‌ذاره
    private function makeAttachment(User $uploader, string $name = 'spec.pdf', bool $writeFile = true): Attachment
    {
        $path = "attachments/{$name}";

        if ($writeFile) {
            Storage::put($path, 'content');
        }

        $attachment = new Attachment();
        $attachment->forceFill([
            'task_id' => $this->task->id,
            'user_id' => $uploader->id,
            'original_name' => $name,
            'file_path' => $path,
            'file_size' => 1024,
            'file_type' => 'application/pdf',
        ]);
        $attachment->save();

        return $attachment;
    }

    //ایندکس

    // کاربر مجاز بتونه لیست فایل‌های ضمیمه‌ی تسک رو ببینه
    public function test_index_returns_task_attachments(): void
    {
        $attachment = new Attachment();
        $attachment->forceFill([
            'task_id'       => $this->task->id,
            'user_id'       => $this->owner->id,
            'original_name' => 'design.png',
            'file_path'     => 'attachments/design.png',
            'file_size'     => 1024,
            'file_type'     => 'image/png',
        ])->save();

        Sanctum::actingAs($this->owner);

        $response = $this->getJson("/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/tasks/{$this->task->id}/attachments");

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.original_name', 'design.png');
    }

    // کسی که اصلاً تو این ورک‌اسپیس و پروژه نیست نتونه لیست فایل‌ها رو ببینه و ۴۰۳ بگیره
    public function test_index_forbidden_for_unauthorized_user_on_attachments(): void
    {
        $unauthorizedUser = User::factory()->create();

        Sanctum::actingAs($unauthorizedUser);

        $response = $this->getJson("/api/v1/workspaces/{$this->workspace->id}/projects/{$this->project->id}/tasks/{$this->task->id}/attachments");

        $response->assertStatus(403);
    }

    //آپلود (store)

    // مهمان (بدون لاگین) نتونه فایل آپلود کنه و ۴۰۱ بگیره
    public function test_guest_cannot_upload_attachment(): void
    {
        $file = UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf');

        $this->postJson($this->url(), ['file' => $file])->assertUnauthorized();
    }

    // عضو پروژه که دسترسی آپلود داره بتونه فایل معتبر آپلود کنه و هم توی دیتابیس هم توی استوریج ذخیره بشه
    public function test_member_with_permission_can_upload_valid_file(): void
    {
        $member = $this->memberWith(['create_attachment']);
        Sanctum::actingAs($member);

        $file = UploadedFile::fake()->create('design.png', 300, 'image/png');

        $response = $this->postJson($this->url(), ['file' => $file])
            ->assertSuccessful()
            ->assertJsonPath('data.original_name', 'design.png')
            ->assertJsonPath('data.user_id', $member->id);

        $storedPath = $response->json('data.file_path');
        Storage::assertExists($storedPath);

        $this->assertDatabaseHas('attachments', [
            'task_id' => $this->task->id,
            'user_id' => $member->id,
            'original_name' => 'design.png',
        ]);
    }

    // عضو پروژه که فقط دسترسی دیدن داره ولی حق آپلود نداره نتونه فایل بفرسته
    public function test_member_without_create_permission_cannot_upload(): void
    {
        $member = $this->memberWith(['view_task']);
        Sanctum::actingAs($member);

        $file = UploadedFile::fake()->create('notes.pdf', 200, 'application/pdf');

        $this->postJson($this->url(), ['file' => $file])->assertForbidden();
    }

    // اگه فایلی نفرستیم ولیدیشن ارور بده
    public function test_upload_requires_file(): void
    {
        $member = $this->memberWith(['create_attachment']);
        Sanctum::actingAs($member);

        $this->postJson($this->url(), [])->assertJsonValidationErrors(['file']);
    }

    // فایل حجیم‌تر از ۱۰ مگابایت رد بشه
    public function test_file_larger_than_10mb_is_rejected(): void
    {
        $member = $this->memberWith(['create_attachment']);
        Sanctum::actingAs($member);

        $big = UploadedFile::fake()->create('big.zip', 10241, 'application/zip');

        $this->postJson($this->url(), ['file' => $big])->assertJsonValidationErrors(['file']);
    }

    // فرمت غیرمجاز مثل exe رد بشه
    public function test_disallowed_file_type_is_rejected(): void
    {
        $member = $this->memberWith(['create_attachment']);
        Sanctum::actingAs($member);

        $exe = UploadedFile::fake()->create('malware.exe', 100, 'application/x-msdownload');

        $this->postJson($this->url(), ['file' => $exe])->assertJsonValidationErrors(['file']);
    }

    //  حذف 

    // کسی که خودش فایل رو آپلود کرده بتونه پاکش کنه و از استوریج و دیتابیس حذف بشه
    public function test_uploader_can_delete_own_attachment(): void
    {
        $member = $this->memberWith([]);
        $attachment = $this->makeAttachment($member, 'mine.pdf');
        Sanctum::actingAs($member);

        $this->deleteJson($this->url($attachment->id))
            ->assertSuccessful()
            ->assertJson(['message' => 'فایل با موفقیت حذف شد']);

        Storage::assertMissing($attachment->file_path);
        $this->assertDatabaseMissing('attachments', ['id' => $attachment->id]);
    }

    // کاربری که پرمیشن حذف اتچمنت داره بتونه فایل بقیه رو هم پاک کنه
    public function test_user_with_delete_permission_can_delete_others_attachment(): void
    {
        $uploader = $this->memberWith([]);
        $attachment = $this->makeAttachment($uploader, 'other.pdf');

        $admin = $this->memberWith(['delete_attachment']);
        Sanctum::actingAs($admin);

        $this->deleteJson($this->url($attachment->id))->assertSuccessful();

        $this->assertDatabaseMissing('attachments', ['id' => $attachment->id]);
    }

    // کاربر عادی بدون پرمیشن نتونه فایل بقیه رو پاک کنه
    public function test_user_without_permission_cannot_delete_others_attachment(): void
    {
        $uploader = $this->memberWith([]);
        $attachment = $this->makeAttachment($uploader, 'keep.pdf');

        $viewer = $this->memberWith(['view_task']);
        Sanctum::actingAs($viewer);

        $this->deleteJson($this->url($attachment->id))->assertForbidden();

        $this->assertDatabaseHas('attachments', ['id' => $attachment->id]);
    }

    // حتی اگه فایل فیزیکی توی استوریج نباشه، رکورد دیتابیس موقع حذف پاک بشه و ارور نخوره
    public function test_row_is_deleted_even_when_file_is_missing_in_storage(): void
    {
        $uploader = $this->memberWith([]);
        $attachment = $this->makeAttachment($uploader, 'ghost.pdf', false);
        Sanctum::actingAs($uploader);

        $this->deleteJson($this->url($attachment->id))->assertSuccessful();

        $this->assertDatabaseMissing('attachments', ['id' => $attachment->id]);
    }

    //دانلود 

    // کاربر دارای دسترسی دانلود بتونه فایل رو دانلود کنه و هدرهای فایل درست باشن
    public function test_member_with_permission_can_download_file(): void
    {
        $uploader = $this->memberWith([]);
        $attachment = $this->makeAttachment($uploader, 'contract.pdf');

        $downloader = $this->memberWith(['download_attachment']);
        Sanctum::actingAs($downloader);

        $response = $this->get($this->url("{$attachment->id}/download"))->assertOk();

        $this->assertStringContainsString('contract.pdf', (string) $response->headers->get('content-disposition'));
    }

    // کسی که دسترسی دانلود نداره نتونه فایل رو دانلود کنه
    public function test_member_without_download_permission_cannot_download(): void
    {
        $uploader = $this->memberWith([]);
        $attachment = $this->makeAttachment($uploader, 'secret.pdf');

        $viewer = $this->memberWith(['view_task']);
        Sanctum::actingAs($viewer);

        $this->getJson($this->url("{$attachment->id}/download"))->assertForbidden();
    }

    // کسی که عضو ورک‌اسپیس هست ولی عضو این پروژه نیست نتونه فایل رو دانلود کنه
    public function test_workspace_member_outside_project_cannot_download(): void
    {
        $uploader = $this->memberWith([]);
        $attachment = $this->makeAttachment($uploader, 'private.pdf');

        $outsider = $this->makeMember($this->workspace, ['download_attachment']);
        Sanctum::actingAs($outsider);

        $this->getJson($this->url("{$attachment->id}/download"))->assertForbidden();
    }

    // اگه رکورد هست ولی فایلش توی استوریج نیست، پیام پیدا نشدن فایل بده
    public function test_download_returns_error_when_file_is_missing(): void
    {
        $uploader = $this->memberWith([]);
        $attachment = $this->makeAttachment($uploader, 'gone.pdf', false);

        $downloader = $this->memberWith(['download_attachment']);
        Sanctum::actingAs($downloader);

        $this->getJson($this->url("{$attachment->id}/download"))
            ->assertJson(['status' => 'error', 'message' => 'فایل یافت نشد.']);
    }

    // اگه آی‌دی اتچمنت مال یه تسک دیگه باشه، تو آدرس این تسک ۴۰۴ بده
    public function test_attachment_from_another_task_returns_not_found(): void
    {
        $uploader = $this->memberWith([]);
        $attachment = $this->makeAttachment($uploader, 'scoped.pdf');

        $otherTask = $this->makeTask($this->project, $this->owner);
        $attachment->update(['task_id' => $otherTask->id]);

        $downloader = $this->memberWith(['download_attachment']);
        Sanctum::actingAs($downloader);

        $this->getJson($this->url("{$attachment->id}/download"))->assertNotFound();
    }

    //     public function test_deleting_project_removes_file_from_disk(): void
    // {
    //     Storage::fake('local');
    //     [$owner, $workspace] = $this->makeWorkspace();
    //     $project = $this->makeProject($workspace, $owner);
    //     $task = $this->makeTask($project, $owner);

    //     Storage::disk('local')->put('attachments/doc.pdf', 'x');
    //     Attachment::create([
    //         'task_id' => $task->id,
    //         'user_id' => $owner->id,
    //         'original_name' => 'doc.pdf',
    //         'file_path' => 'attachments/doc.pdf',
    //         'file_size' => 1,
    //         'file_type' => 'application/pdf',
    //     ]);

    //     $project->delete();

    //     Storage::disk('local')->assertMissing('attachments/doc.pdf');
    // }
}
