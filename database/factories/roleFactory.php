<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class roleFactory extends Factory
{
    protected $model = Role::class;
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => workspace::factory(),
            'name' => $this->faker->unique()->word(),
            'label' => $this->faker->sentence(2),
        ];
    }
}
