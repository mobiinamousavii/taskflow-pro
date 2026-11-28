<?php

namespace Tests\Feature\Models;

use App\Models\Project;
use App\Models\role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\User;
use App\Models\Workspace;
use App\Models\workspace_invitation;

class WorkspaceTest extends TestCase
{
    use RefreshDatabase;

    // این تست چک میکنه تنظیمات مایگریشن ها درستن یا نه و فکتوری میتونه داده بسازه یا نه
    public function test_workspace_can_be_inserted()
    {
        //makeدیتای فیک میسازه ولی تو دیتابیس ذخیره نمیکنه
        $data = Workspace::factory()->make()->toArray();
        Workspace::create($data);
        // assertDatabaseHas تو دیتابیس چک میکنه که تو جدول وجود داره یا نه
        $this->assertDatabaseHas('workspaces', $data);
    }

    public function test_workspace_belongs_to_an_owner()
    {
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create([
            'owner_id' => $user->id
        ]);
        // assertEqualsچک میکنه  ایدی اون کاربر با ایدی کاربری که اول ساختم یکیه یا نه
        $this->assertEquals($user->id, $workspace->owner->id);
        // assertInstanceOfچککن ارگومان دوم از نوع ارگومان اول هست یا نه
        $this->assertInstanceOf(User::class, $workspace->owner);
    }


      public function test_workspace_has_many_projects()
    {
        $workspace = workspace::factory()->create();
        Project::factory()->count(2)->create(['workspace_id' => $workspace->id]);
        $this->assertCount(2, $workspace->projects);
        $this->assertInstanceOf(Project::class, $workspace->projects->first());
    }

    
    public function test_workspace_has_users()
    {
        $workspace = workspace::factory()->create();
        $user = User::factory()->create();
        $role =role::factory()->create([
            'workspace_id' => $workspace->id 
        ]);
        // کاربر رو به جدول واسط (workspace_user) وصل می‌کنیم همراه با نقش
        $workspace->users()->attach($user->id, ['role_id'=>$role->id]);

        // چک می‌کنیم آیا کاربر توی لیست اعضا هست
        $this->assertCount(1, $workspace->users);
        $this->assertTrue($workspace->users->contains($user));
        
        // چک می‌کنیم آیا نقش (role) توی جدول pivot درست ذخیره شده
        $this->assertEquals($role->id, $workspace->users->first()->pivot->role_id);
    }

    
    public function test_workspace_has_invitations()
    {
        $workspace = workspace::factory()->create();
        
        // یه دعوت‌نامه برای این ورک‌اسپیس می‌سازیم
        workspace_invitation::factory()->create(['workspace_id' => $workspace->id]);

        $this->assertCount(1, $workspace->invitations);
        $this->assertInstanceOf(workspace_invitation::class, $workspace->invitations->first());
    }
}
