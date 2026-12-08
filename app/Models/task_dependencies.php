<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class task_dependencies extends Model
{
    public function task(){
        return $this->belongsTo(task::class , 'task_id');
    }
}
