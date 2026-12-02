<?php

namespace Database\Factories;

use App\Enums\CategoryUsage;
use App\Models\Category;
use App\Support\Slug;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'name' => $name,
            'slug' => Slug::fromName($name).'-'.fake()->unique()->numerify('####'),
            'description' => fake()->optional()->sentence(),
            'image' => null,
            'is_active' => true,
            'usage' => CategoryUsage::Product,
        ];
    }

    public function forPosts(): static
    {
        return $this->state(fn (): array => [
            'usage' => CategoryUsage::Post,
        ]);
    }

    public function forBoth(): static
    {
        return $this->state(fn (): array => [
            'usage' => CategoryUsage::Both,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
