<?php

namespace Database\Factories;

use App\Models\Task;
use App\Models\Checklist;
use Illuminate\Database\Eloquent\Factories\Factory;

class ChecklistFactory extends Factory
{
    protected $model = Checklist::class;

    public function definition(): array
    {
        return [
            // چون چک‌لیست به تسک وصله، یه تسک فیک هم می‌سازیم
            'task_id' => Task::factory(),
            'title'   => $this->faker->sentence(3),
        ];
    }
}