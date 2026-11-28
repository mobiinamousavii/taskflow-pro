<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use App\Models\Role;
use App\Models\workspace_invitation;
use Database\Factories\RoleFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Concerns\BuildsWorkspace;

class WorkspaceInvitationTest extends TestCase
{
    use RefreshDatabase, BuildsWorkspace;

    // ارسال موفق دعوت نامه توسط اونر و سیو  با وضعیت پندینگ تو ورک اسپیس اینوایتیشن
    public function test_owner_can_send_invitation_to_user(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = role::factory()->create(['workspace_id' => $workspace->id]);

        Sanctum::actingAs($owner);
        $response = $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
            'email' => 'test@example.com',
            'role_id' => $role->id,
        ]);

        $response->assertSuccessful()
            ->assertJson([
                'status' => 'success',
                'message' => 'دعوت نامه با موفقیت ایجاد و به صف ارسال شد',
            ]);

        $this->assertDatabaseHas('workspace_invitations', [
            'workspace_id' => $workspace->id,
            'email' => 'test@example.com',
            'status' => 'pending',
        ]);
    }

    // جلوگیری از ارسال تکراری دعوت نامه برای ایمیل
    public function test_owner_cannot_send_duplicate_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = role::factory()->create(['workspace_id' => $workspace->id]);
        $targetEmail = 'duplicate@example.com';

        Sanctum::actingAs($owner);

        $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
            'email' => $targetEmail,
            'role_id' => $role->id,
        ])->assertSuccessful();

        $response = $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
            'email' => $targetEmail,
            'role_id' => $role->id,
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'message' => 'یک دعوت نامه قبلا برای این ایمیل ارسال شده',
            ]);
    }

    // کاربر دعوتو قبول کنه وضعیت دعوتنامه اکسپت میشه و کاربر با نقش تعیین شده عضو میشه
    public function test_user_can_accept_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = role::factory()->create(['workspace_id' => $workspace->id]);

        $invitedUser = User::factory()->create(['email' => 'invited@example.com']);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => $invitedUser->email,
            'role_id' => $role->id,
            'token' => 'test-token-12345',
            'status' => 'pending',
            'expires_at' => now()->addHours(72),
        ]);

        Sanctum::actingAs($invitedUser);

        $response = $this->postJson("/api/v1/invitations/{$invitation->token}/accept");

        $response->assertSuccessful()
            ->assertJson([
                'status' => 'success',
                'message' => 'با موفقیت به ورک‌اسپیس ملحق شدید.',
            ]);

        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $invitation->id,
            'status' => 'accepted',
        ]);

        // بررسی اینکه کاربر به عنوان عضو با نقش مورد نظر به ورک‌اسپیس متصل شده
        $this->assertDatabaseHas('workspace_users', [
            'workspace_id' => $workspace->id,
            'user_id' => $invitedUser->id,
            'role_id' => $role->id,
        ]);
    }

    // اگه تاریخ انقضای دعوتنامه گذشته باشه  قبول نمیشه  وضعیتشم اکسپایر میشه
    public function test_user_cannot_accept_expired_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = role::factory()->create(['workspace_id' => $workspace->id]);

        $invitedUser = User::factory()->create(['email' => 'expired@example.com']);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => $invitedUser->email,
            'role_id' => $role->id,
            'token' => 'expired-token-999',
            'status' => 'pending',
            'expires_at' => now()->subHour(1),
        ]);

        Sanctum::actingAs($invitedUser);

        $response = $this->postJson("/api/v1/invitations/{$invitation->token}/accept");

        // $response->dd();
        // $this->assertDatabaseHas('workspace_invitations', ['token'=>'expired-token-999']);
        $response->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'message' => 'تاریخ انقضای این دعوت‌نامه به پایان رسیده است.'
            ]);

        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $invitation->id,
            'status' => 'expired',
        ]);
    }

    // کاربری که ایمیلش با ایمیل داخل دعوت‌نامه فرق داره نمیتونه دعوت‌نامه رو قبول کنه
    public function test_user_cannot_accept_invitation_belonging_to_another_email(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = role::factory()->create(['workspace_id' => $workspace->id]);

        $WrongUser = User::factory()->create(['email' => 'wrong@example.com']);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => 'target@gmail.com',
            'role_id' => $role->id,
            'token' => 'other-token-888',
            'status' => 'pending',
            'expires_at' => now()->addHours(72),
        ]);

        Sanctum::actingAs($WrongUser);

        $response = $this->postJson("/api/v1/invitations/{$invitation->token}/accept");

        $response->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'message' => 'این دعوت‌نامه متعلق به حساب کاربری شما نیست.'
            ]);
    }

    // اونر دعوتنامه رو تو حالت پندینگ لغو میکنه
    public function test_owner_can_cancel_pending_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = role::factory()->create(['workspace_id' => $workspace->id]);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => 'cancel@example.com',
            'role_id' => $role->id,
            'token' => 'cancel-token-123',
            'status' => 'pending',
            'expires_at' => now()->addHours(72),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->deleteJson("/api/v1/workspaces/{$workspace->id}/invitations/{$invitation->id}");

        $response->assertSuccessful()
            ->assertJson([
                'status' => 'success',
                'message' => 'دعوت‌نامه با موفقیت لغو شد.',
            ]);

        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $invitation->id,
            'status' => 'cancelled',
        ]);
    }

    // 
    public function test_non_owner_cannot_cancel_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = role::factory()->create(['workspace_id' => $workspace->id]);
        $randomUser = User::factory()->create();

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => 'test@example.com',
            'role_id' => $role->id,
            'token' => 'token-123',
            'status' => 'pending',
            'expires_at' => now()->addHours(72),
        ]);

        Sanctum::actingAs($randomUser);

        $response = $this->deleteJson("/api/v1/workspaces/{$workspace->id}/invitations/{$invitation->id}");

        $response->assertStatus(403);
    }

    // انتخاب رول ایدی متعلق به ورک‌اسپیسِ دیگه موقع ارسال دعوت‌نامه با خطای ولیدیت رد میشه
    public function test_invitation_rejects_role_from_another_workspace(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        [, $otherWorkspace] = $this->makeWorkspace();
        $otherRole = Role::factory()->create(['workspace_id' => $otherWorkspace->id]);

        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
            'email' => 'x@example.com',
            'role_id' => $otherRole->id,
        ])->assertJsonValidationErrors(['role_id']);
    }

    // دعوتنامه ای که وجود نداره یا وضعیتش پندینگ نیس قابل قبول شدن نیس
    public function test_user_cannot_accept_invalid_or_already_used_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $user = User::factory()->create();

        workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => $user->email,
            'role_id' => $role->id,
            'token' => 'used-token-123',
            'status' => 'accepted',
            'expires_at' => now()->addHours(72),
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/invitations/used-token-123/accept');

        $response->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'message' => 'دعوت‌نامه نامعتبر است یا قبلاً استفاده شده است.',
            ]);
    }

    // دعوتنامه ای که پندینگ نیست  قابل  لغو شدن نیس
    public function test_cannot_cancel_non_pending_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => 'accepted@example.com',
            'role_id' => $role->id,
            'token' => 'accepted-token-123',
            'status' => 'accepted',
            'expires_at' => now()->addHours(72),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->deleteJson("/api/v1/workspaces/{$workspace->id}/invitations/{$invitation->id}");

        $response->assertSuccessful()
            ->assertJson([
                'status' => 'error',
                'message' => 'فقط دعوت‌نامه‌های معلق قابل لغو هستند.',
            ]);
    }

    // کاربر قبلا عضو بوده دیگه ایمیل ارسال نمیشه
    public function test_cannot_invite_user_who_is_already_workspace_member(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $existingMember = User::factory()->create(['email' => 'member@example.com']);

        $workspace->users()->attach($existingMember->id, ['role_id' => $role->id]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
            'email' => $existingMember->email,
            'role_id' => $role->id,
        ]);

        $response->assertSuccessful()
            ->assertJson([
                'status' => 'error',
                'message' => 'این کاربر هم اکنون عضو ورک اسپیس است',
            ]);
    }
}
