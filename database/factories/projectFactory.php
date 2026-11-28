<?php

namespace Database\Factories;

use App\Models\project;
use App\Models\User;
use App\Models\workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<project>
 */
class projectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    protected $model = project::class;
    public function definition(): array
    {
        return [
            'workspace_id' => workspace::factory(),
            'name' => $this->faker->sentence(3),
            'status'=>$this->faker->randomElement(['planning','active','on_hold','completed','cancelled']),
            'description' => $this->faker->text(),
            'created_by'=>User::factory(),
            'start_date'=>$this->faker->date(),
            'deadline'=>$this->faker->date(),
        ];
    }
}
