<?php

namespace Database\Factories;

use App\Domains\Identity\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        $roleId = Role::query()->where('name', Role::EMPLOYEE)->value('id')
            ?? Role::query()->value('id')
            ?? Role::query()->create([
                'name' => Role::EMPLOYEE,
                'label' => 'Employee',
                'description' => 'Self-service employee access',
                'is_system' => true,
            ])->id;

        return [
            'username' => fake()->unique()->userName(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('Password@123'),
            'role_id' => $roleId,
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function withRole(string $roleName): static
    {
        return $this->state(function () use ($roleName) {
            $roleId = Role::query()->where('name', $roleName)->value('id');

            return ['role_id' => $roleId];
        });
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
