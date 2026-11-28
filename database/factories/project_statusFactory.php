<?php

namespace Database\Factories;

use App\Models\Model;
use App\Models\project;
use App\Models\project_status;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Model>
 */
class project_statusFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */

    protected $model=project_status::class;
    public function definition(): array
    {
        return [
            'project_id'=>project::factory(),
            'name'=>$this->faker->word(),
            'is_completed'=>false,
        ];
    }
}
