<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Attachment extends Model
{
    protected $guarded = ['id'];

    public function task()
    {
        return $this->belongsTo(task::class);
    }

    public function project()
    {
        return $this->belongsTo(project::class);
    }

    // public function subtasks()
    // {
    //     return $this->belongsTo(subtask::class);
    // }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // وقتی رکورد پاک شد فایل روهم پاک کن
    // protected static function booted(): void
    // {
    //     static::deleted(function (Attachment $attachment) {
    //         Storage::disk('private')->delete($attachment->file_path);
    //     });
    // }

    protected static function booted(): void
    {
        static::deleted(function (Attachment $attachment) {
            $filePath = $attachment->file_path;

            if (!$filePath) {
                return;
            }

            DB::afterCommit(function () use ($filePath) {
                if (Storage::exists($filePath)) {
                    Storage::delete($filePath);
                }
            });
        });
    }
}
