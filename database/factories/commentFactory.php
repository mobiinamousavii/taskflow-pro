<?php

namespace Database\Factories;

use App\Models\comment;
use App\Models\project;
use App\Models\task;
use App\Models\User;
use App\Models\workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<comment>
 */
class commentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // 'workspace_id'=>workspace::factory(),
            // 'project_id'=>project::factory(),
            'task_id'=>task::factory(),
            'user_id'=>User::factory(),
            'body'=>$this->faker->text(),
        ];
    }
}
