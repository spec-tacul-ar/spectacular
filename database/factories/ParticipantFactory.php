<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Enums\Role;
use App\Models\Account;

class ParticipantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'role' => $this->faker->randomElement(Role::COLLABORATORS),
            'account_id' => Account::factory(),
        ];
    }
}
