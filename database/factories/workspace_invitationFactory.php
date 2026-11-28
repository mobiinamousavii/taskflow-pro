<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Models\workspace;
use App\Models\role;
use App\Models\workspace_invitation;

class workspace_invitationFactory extends Factory
{
    protected $model = workspace_invitation::class;

    public function definition(): array
    {
        return [
            'workspace_id' => workspace::factory(), 
            'role_id' => role::factory(),
            'email' => $this->faker->unique()->safeEmail(),
            'token' => \Illuminate\Support\Str::random(64),
            'status' => 'pending',
            'expires_at' => now()->addDays(7),
        ];
    }
}