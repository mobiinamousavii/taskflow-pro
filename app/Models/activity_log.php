<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class activity_log extends Model
{
    protected $guarded = ['id'];


    // ویژگی cast در الکوانت ها به این خاطر نوشته میشه که به لاراول میگه این ستون هارو موقع ذخیره در دیتابیس
    // و موقع خوندن از دیتابیس خودکار به چه نوع داده ای  تبدیل کنه
    protected $casts = [
        'old_value'=>'array',
        'new_value'=>'array',
    ];

    public function task(){
        return $this->belongsTo(task::class);
    }

   public function user(){
        return $this->belongsTo(User::class);
    }  
}
