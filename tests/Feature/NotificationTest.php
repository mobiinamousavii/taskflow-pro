<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'sync']);
    }

    private function makeNotification(User $user, bool $read = false): string
    {
        $id = (string) Str::uuid();

        DB::table('notifications')->insert([
            'id' => $id,
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode(['message' => 'تست']),
            'read_at' => $read ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function unreadIn(User $user): int
    {
        return DB::table('notifications')
            ->where('notifiable_id', $user->id)
            ->whereNull('read_at')
            ->count();
    }

    // مهمان

    public function test_guest_cannot_access_notifications(): void
    {
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
        $this->getJson('/api/v1/notifications/unread')->assertUnauthorized();
    }

    // لیست اعلان‌ها

    public function test_index_returns_all_own_notifications_and_unread_count(): void
    {
        $user = User::factory()->create();
        $this->makeNotification($user, false);
        $this->makeNotification($user, false);
        $this->makeNotification($user, true);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/notifications')
            ->assertSuccessful()
            ->assertJsonPath('unread_count', 2)
            ->assertJsonPath('notifications.total', 3);
    }

    public function test_user_does_not_see_other_users_notifications(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->makeNotification($user, false);
        $this->makeNotification($other, false);
        $this->makeNotification($other, false);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/notifications')
            ->assertSuccessful()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.total', 1);
    }

    // اعلان‌های خوانده‌نشده (unread)

    public function test_unread_returns_only_unread_notifications(): void
    {
        $user = User::factory()->create();
        $this->makeNotification($user, false);
        $this->makeNotification($user, false);
        $this->makeNotification($user, true);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/notifications/unread')
            ->assertSuccessful()
            ->assertJsonCount(2, 'notifications');
    }

    // علامت‌زدن یک اعلان (markAsRead)

    public function test_user_can_mark_single_notification_as_read(): void
    {
        $user = User::factory()->create();
        $target = $this->makeNotification($user, false);
        $untouched = $this->makeNotification($user, false);

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/notifications/{$target}/read")
            ->assertSuccessful()
            ->assertJson(['status' => 'success']);

        $this->assertNotNull(DB::table('notifications')->where('id', $target)->value('read_at'));
        $this->assertNull(DB::table('notifications')->where('id', $untouched)->value('read_at'));
    }

    public function test_user_cannot_mark_other_users_notification_as_read(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $notification = $this->makeNotification($owner, false);

        Sanctum::actingAs($intruder);
        $this->postJson("/api/v1/notifications/{$notification}/read")
            ->assertJson(['status' => 'error']);

        $this->assertNull(DB::table('notifications')->where('id', $notification)->value('read_at'));
    }

    public function test_marking_unknown_notification_returns_error(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/notifications/' . Str::uuid() . '/read')
            ->assertJson(['status' => 'error']);
    }

    // علامت‌زدن همه (markAllAsRead)

    public function test_mark_all_as_read_only_affects_own_notifications(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->makeNotification($user, false);
        $this->makeNotification($user, false);
        $this->makeNotification($other, false);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/notifications/read-all')
            ->assertSuccessful()
            ->assertJson(['status' => 'success']);

        $this->assertSame(0, $this->unreadIn($user));
        $this->assertSame(1, $this->unreadIn($other));
    }
}