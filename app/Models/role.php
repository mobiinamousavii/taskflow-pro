<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class role extends Model
{
   use HasFactory;
   protected $guarded = ['id'];

   public function permissions()
   {
      return $this->belongsToMany(permission::class, 'role_permissions', 'role_id', 'permission_id');
   }

   public function workspaces()
   {
      return $this->hasMany(workspace::class);
   }
}
