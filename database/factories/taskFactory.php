<?php

namespace Database\Factories;

use App\Models\project;
use App\Models\project_status;
use App\Models\task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<task>
 */
class taskFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id'=>project::factory(),
            'status_id'=>project_status::factory(),
            'creator_id'=>User::factory(),
            'title'=>$this->faker->sentence(3),
            'description'=>$this->faker->text(),
            'priority'=>'medium',
            'position'=>0,
        ];
    }
}
