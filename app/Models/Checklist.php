<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Checklist extends Model
{
    use HasFactory;
    protected $guarded = ['id'];
    protected $appends = ['progress']; // برای اینکه درصد پیشرفت  JSON خروجی بشه

    public function task()
    {
        return $this->belongsTo(task::class);
    }

    public function items()
    {
        return $this->hasMany(ChecklistItem::class);
    }

    // برای محاسبه درصد پیشرفت چک لیست
    // اکسسور یه ویژگی محاسبه شدست روی مدله که تو جدول دیتابیسی ستونی با اسم اون وجود مداره
    // ولی هربار بخام بخونمش  لاراول یه محاسبه یا فرمت دهی روی اون انجام میده و نتیجه رو تحویل میده
    public function getProgressAttribute()
    {
        $total = $this->items()->count();
        if ($total === 0) {
            return 0;
        }

        $completedItems = $this->items()->where('is_completed', true)->count();

        return round(($completedItems / $total) * 100);
    }
}
