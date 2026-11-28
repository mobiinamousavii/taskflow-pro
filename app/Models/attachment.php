<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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

}
