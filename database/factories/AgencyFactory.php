<?php

namespace Database\Factories;

use App\Models\Agency;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Agency>
 */
class AgencyFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->company().' Inmobiliaria';

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(100, 99999),
            'city' => 'Rosario',
            'address' => fake()->streetAddress(),
            'phone' => fake()->phoneNumber(),
            'whatsapp' => fake()->phoneNumber(),
            'email' => fake()->unique()->companyEmail(),
            'commission_rate' => 10.00,
            'suspended_at' => null,
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn () => [
            'suspended_at' => now(),
        ]);
    }
}
