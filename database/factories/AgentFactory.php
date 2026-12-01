<?php

namespace Database\Factories;

use App\Models\Agent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Agent>
 */
class AgentFactory extends Factory
{
    protected $model = Agent::class;

    public function definition(): array
    {
        return [
            'identifier' => Str::lower(fake()->unique()->bothify('agent-????-####')),
            'name' => fake()->company().' Agent',
            'description' => fake()->sentence(),
            'provider' => fake()->company(),
            'status' => 'active',
            'rate_limit_per_minute' => 60,
        ];
    }
}
