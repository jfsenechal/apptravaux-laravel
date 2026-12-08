<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
final class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    private static ?string $password = null;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'username' => fake()->unique()->userName(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => self::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'roles' => [Role::Contributeur],
            'notify_by_email' => true,
        ];
    }

    public function withRoles(Role ...$roles): static
    {
        return $this->state(fn (): array => ['roles' => $roles]);
    }

    public function admin(): static
    {
        return $this->withRoles(Role::Admin);
    }

    public function redacteur(): static
    {
        return $this->withRoles(Role::Redacteur);
    }

    public function auteur(): static
    {
        return $this->withRoles(Role::Auteur);
    }

    public function contributeur(): static
    {
        return $this->withRoles(Role::Contributeur);
    }

    public function lecteur(): static
    {
        return $this->withRoles(Role::Lecteur);
    }

    public function planning(): static
    {
        return $this->withRoles(Role::Planning);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
        ]);
    }
}
