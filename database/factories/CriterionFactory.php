<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class CriterionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => $this->faker->sentence(),
            'is_complete' => $this->faker->boolean(),
            'weight' => null,
        ];
    }
}
