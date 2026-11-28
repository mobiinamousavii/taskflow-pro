<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class workspace_invitation extends Model
{
    use HasFactory;
    protected $guarded = ['id'];
    protected $casts = ['expires_at'=>'datetime'];

    public function workspace()
    {
        return $this->belongsTo(workspace::class);
    }

    public function role()
    {
        return $this->belongsTo(Role::class, 'role_id');
    }
}
