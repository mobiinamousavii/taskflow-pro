<?php

namespace Tests\Feature;

use App\Mail\WorkspaceInvitationMail;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Workspace;
use App\Models\workspace_invitation;
use App\Notifications\WorkspaceInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsWorkspace;
use Tests\TestCase;

class WorkspaceInvitationTest extends TestCase
{
    use RefreshDatabase, BuildsWorkspace;

    private function memberWithAddPermission(Workspace $workspace): User
    {
        $user = User::factory()->create();
        $permission = Permission::firstOrCreate(['name' => 'add_member'], ['slug' => 'add_member']);
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $role->permissions()->attach($permission->id, ['workspace_id' => $workspace->id]);
        $workspace->users()->attach($user->id, ['role_id' => $role->id]);

        return $user;
    }

    public function test_member_with_permission_can_invite_external_email_and_queues_mail(): void
    {
        Mail::fake();
        Notification::fake();

        [$owner, $workspace] = $this->makeWorkspace();
        $inviter = $this->memberWithAddPermission($workspace);
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);

        Sanctum::actingAs($inviter);
        $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
            'email' => 'test@example.com',
            'role_id' => $role->id,
        ])->assertSuccessful()
            ->assertJson([
                'status' => 'success',
                'message' => 'دعوت نامه با موفقیت ایجاد و به صف ارسال شد',
            ]);

        $this->assertDatabaseHas('workspace_invitations', [
            'workspace_id' => $workspace->id,
            'email' => 'test@example.com',
            'role_id' => $role->id,
            'status' => 'pending',
        ]);

        Mail::assertQueued(WorkspaceInvitationMail::class, fn($mail) => $mail->hasTo('test@example.com'));
        Notification::assertNothingSent();
    }

    public function test_member_with_permission_can_invite_existing_user_and_sends_notification(): void
    {
        Mail::fake();
        Notification::fake();

        [$owner, $workspace] = $this->makeWorkspace();
        $inviter = $this->memberWithAddPermission($workspace);
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $existingUser = User::factory()->create(['email' => 'existing@example.com']);

        Sanctum::actingAs($inviter);
        $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
            'email' => $existingUser->email,
            'role_id' => $role->id,
        ])->assertSuccessful();

        Notification::assertSentTo([$existingUser], WorkspaceInvitationNotification::class);
        Mail::assertNothingQueued();
    }

    public function test_user_without_permission_cannot_send_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $normalUser = User::factory()->create();

        Sanctum::actingAs($normalUser);
        $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
            'email' => 'test@example.com',
            'role_id' => $role->id,
        ])->assertStatus(403);
    }

    public function test_cannot_send_duplicate_pending_invitation(): void
    {
        Mail::fake();

        [$owner, $workspace] = $this->makeWorkspace();
        $inviter = $this->memberWithAddPermission($workspace);
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $payload = ['email' => 'duplicate@example.com', 'role_id' => $role->id];

        Sanctum::actingAs($inviter);
        $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", $payload)->assertSuccessful();

        $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", $payload)
            ->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'message' => 'یک دعوت نامه قبلا برای این ایمیل ارسال شده',
            ]);

        Mail::assertQueuedCount(1);
    }

    public function test_cannot_invite_existing_workspace_member(): void
    {
        Mail::fake();
        Notification::fake();

        [$owner, $workspace] = $this->makeWorkspace();
        $inviter = $this->memberWithAddPermission($workspace);
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $existingMember = User::factory()->create(['email' => 'member@example.com']);
        $workspace->users()->attach($existingMember->id, ['role_id' => $role->id]);

        Sanctum::actingAs($inviter);
        $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
            'email' => $existingMember->email,
            'role_id' => $role->id,
        ])->assertSuccessful()
            ->assertJson([
                'status' => 'error',
                'message' => 'این کاربر هم اکنون عضو ورک اسپیس است',
            ]);

        Mail::assertNothingQueued();
        Notification::assertNothingSent();
    }

    public function test_invitation_rejects_role_from_another_workspace(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $inviter = $this->memberWithAddPermission($workspace);
        [, $otherWorkspace] = $this->makeWorkspace();
        $otherRole = Role::factory()->create(['workspace_id' => $otherWorkspace->id]);

        Sanctum::actingAs($inviter);
        $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
            'email' => 'x@example.com',
            'role_id' => $otherRole->id,
        ])->assertJsonValidationErrors(['role_id']);
    }

    public function test_user_can_accept_valid_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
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
        $this->postJson("/api/v1/invitations/{$invitation->token}/accept")
            ->assertSuccessful()
            ->assertJson([
                'status' => 'success',
                'message' => 'با موفقیت به ورک‌اسپیس ملحق شدید.',
            ]);

        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $invitation->id,
            'status' => 'accepted',
        ]);

        $this->assertDatabaseHas('workspace_users', [
            'workspace_id' => $workspace->id,
            'user_id' => $invitedUser->id,
            'role_id' => $role->id,
        ]);
    }

    public function test_user_cannot_accept_expired_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $invitedUser = User::factory()->create(['email' => 'expired@example.com']);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => $invitedUser->email,
            'role_id' => $role->id,
            'token' => 'expired-token-999',
            'status' => 'pending',
            'expires_at' => now()->subHour(),
        ]);

        Sanctum::actingAs($invitedUser);
        $this->postJson("/api/v1/invitations/{$invitation->token}/accept")
            ->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'message' => 'تاریخ انقضای این دعوت‌نامه به پایان رسیده است.',
            ]);

        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $invitation->id,
            'status' => 'expired',
        ]);
    }

    public function test_user_cannot_accept_invitation_belonging_to_another_email(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $wrongUser = User::factory()->create(['email' => 'wrong@example.com']);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => 'target@gmail.com',
            'role_id' => $role->id,
            'token' => 'other-token-888',
            'status' => 'pending',
            'expires_at' => now()->addHours(72),
        ]);

        Sanctum::actingAs($wrongUser);
        $this->postJson("/api/v1/invitations/{$invitation->token}/accept")
            ->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'message' => 'این دعوت‌نامه متعلق به حساب کاربری شما نیست.',
            ]);
    }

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
        $this->postJson('/api/v1/invitations/used-token-123/accept')
            ->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'message' => 'دعوت‌نامه نامعتبر است یا قبلاً استفاده شده است.',
            ]);

        $this->postJson('/api/v1/invitations/non-existent-token/accept')
            ->assertStatus(422);
    }

    public function test_member_with_permission_can_cancel_pending_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $inviter = $this->memberWithAddPermission($workspace);
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => 'cancel@example.com',
            'role_id' => $role->id,
            'token' => 'cancel-token-123',
            'status' => 'pending',
            'expires_at' => now()->addHours(72),
        ]);

        Sanctum::actingAs($inviter);
        $this->deleteJson("/api/v1/workspaces/{$workspace->id}/invitations/{$invitation->id}")
            ->assertSuccessful()
            ->assertJson([
                'status' => 'success',
                'message' => 'دعوت‌نامه با موفقیت لغو شد.',
            ]);

        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $invitation->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_cannot_cancel_non_pending_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $inviter = $this->memberWithAddPermission($workspace);
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => 'accepted@example.com',
            'role_id' => $role->id,
            'token' => 'accepted-token-123',
            'status' => 'accepted',
            'expires_at' => now()->addHours(72),
        ]);

        Sanctum::actingAs($inviter);
        $this->deleteJson("/api/v1/workspaces/{$workspace->id}/invitations/{$invitation->id}")
            ->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'message' => 'فقط دعوت‌نامه‌های معلق قابل لغو هستند.',
            ]);
    }

    public function test_non_member_cannot_cancel_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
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
        $this->deleteJson("/api/v1/workspaces/{$workspace->id}/invitations/{$invitation->id}")
            ->assertStatus(403);
    }

    public function test_invited_user_can_view_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $invitedUser = User::factory()->create(['email' => 'view@example.com']);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => $invitedUser->email,
            'role_id' => $role->id,
            'token' => 'view-token-123',
            'status' => 'pending',
            'expires_at' => now()->addHours(72),
        ]);

        Sanctum::actingAs($invitedUser);
        $this->getJson("/api/v1/invitations/{$invitation->token}")
            ->assertSuccessful()
            ->assertJsonPath('data.workspace.id', $workspace->id);
    }

    public function test_other_user_cannot_view_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $otherUser = User::factory()->create(['email' => 'other-view@example.com']);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => 'target-view@example.com',
            'role_id' => $role->id,
            'token' => 'other-view-token',
            'status' => 'pending',
            'expires_at' => now()->addHours(72),
        ]);

        Sanctum::actingAs($otherUser);
        $this->getJson("/api/v1/invitations/{$invitation->token}")
            ->assertNotFound();
    }

    public function test_guest_cannot_view_invitation_api(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => 'guest@example.com',
            'role_id' => $role->id,
            'token' => 'guest-view-token',
            'status' => 'pending',
            'expires_at' => now()->addHours(72),
        ]);

        $this->getJson("/api/v1/invitations/{$invitation->token}")
            ->assertUnauthorized();
    }

    public function test_invited_user_can_reject_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $invitedUser = User::factory()->create(['email' => 'reject@example.com']);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => $invitedUser->email,
            'role_id' => $role->id,
            'token' => 'reject-token-123',
            'status' => 'pending',
            'expires_at' => now()->addHours(72),
        ]);

        Sanctum::actingAs($invitedUser);
        $this->postJson("/api/v1/invitations/{$invitation->token}/reject")
            ->assertSuccessful();

        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $invitation->id,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseMissing('workspace_users', [
            'workspace_id' => $workspace->id,
            'user_id' => $invitedUser->id,
        ]);
    }

    public function test_other_user_cannot_reject_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $otherUser = User::factory()->create(['email' => 'other-reject@example.com']);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => 'target-reject@example.com',
            'role_id' => $role->id,
            'token' => 'other-reject-token',
            'status' => 'pending',
            'expires_at' => now()->addHours(72),
        ]);

        Sanctum::actingAs($otherUser);
        $this->postJson("/api/v1/invitations/{$invitation->token}/reject")
            ->assertNotFound();
        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $invitation->id,
            'status' => 'pending',
        ]);
    }

    public function test_cannot_reject_already_accepted_invitation(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);
        $invitedUser = User::factory()->create(['email' => 'accepted-reject@example.com']);

        workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => $invitedUser->email,
            'role_id' => $role->id,
            'token' => 'accepted-reject-token',
            'status' => 'accepted',
            'expires_at' => now()->addHours(72),
        ]);

        Sanctum::actingAs($invitedUser);
        $this->postJson('/api/v1/invitations/accepted-reject-token/reject')
            ->assertNotFound();
    }

    public function test_guest_cannot_accept_invitation_api(): void
    {
        [$owner, $workspace] = $this->makeWorkspace();
        $role = Role::factory()->create(['workspace_id' => $workspace->id]);

        $invitation = workspace_invitation::create([
            'workspace_id' => $workspace->id,
            'email' => 'guest-accept@example.com',
            'role_id' => $role->id,
            'token' => 'guest-accept-token',
            'status' => 'pending',
            'expires_at' => now()->addHours(72),
        ]);

        $this->postJson("/api/v1/invitations/{$invitation->token}/accept")
            ->assertUnauthorized();
    }
}
