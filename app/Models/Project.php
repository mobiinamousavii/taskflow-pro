<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class project extends Model
{
    use HasFactory;
    protected $guarded = ['id'];

    protected $casts = [
        'start_date' => 'date',
        'deadline' => 'date'
    ];

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function workspace()
    {
        return $this->belongsTo(workspace::class, 'workspace_id');
    }

    public function status()
    {
        return $this->hasMany(project_status::class);
    }

    public function members()
    {
        return $this->belongsToMany(User::class, 'project_users', 'project_id', 'user_id')->withPivot('role_id')->withTimestamps();
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'project_users', 'project_id', 'user_id')->withPivot('role_id')->withTimestamps();
    }


    // موقع نوشتن تست اضافه کردم
    // public function hasMember($user): bool
    // {
    //     return $this->workspace->owner_id == $user->id
    //         || $this->created_by == $user->id
    //         || $this->users()->where('users.id', $user->id)->exists();
    // }

    public function hasMember($user): bool
    {
        if ($this->workspace->owner_id == $user->id) {
            return true;
        }

        return $this->users()->where('users.id', $user->id)->exists();
    }
    // یه سوالو جواب میده ایا کاربر عضو این پروژه هست یا نه


    // برای حذف شدن اتچمنت از روی دیسکه بعد اینکه تو دیتابیس حذف شد باید از دیسکم حذف شه
    // برای حذف پروژه تسک هاش یکی یکی حذف شه
    // protected  static function booted(): void
    // {
    //     static::deleting(function (project $project) {
    //         $project->tasks->each->delete();
    //     });
    // }

    protected static function booted(): void
    {
        static::deleting(function (Project $project) {
            $paths = Attachment::whereIn('task_id', $project->tasks()->select('id'))
                ->pluck('file_path');

            Attachment::whereIn('task_id', $project->tasks()->select('id'))->delete();

            $project->tasks()->delete();

            DB::afterCommit(function () use ($paths) {
                foreach ($paths as $path) {
                    if ($path && Storage::disk('local')->exists($path)) {
                        Storage::disk('local')->delete($path);
                    }
                }
            });
        });
    }
}
