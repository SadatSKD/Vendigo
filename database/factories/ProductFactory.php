<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        static $counter = 0;
        $productNames = [
            'Coke',
            'Pepsi',
            'Water',
            'Sprite',
            'Fanta',
            'Mountain Dew',
            'Dr Pepper',
            'Gatorade',
            'Red Bull',
            'Monster',
            '7 Up',
            'Lipton Iced Tea',
            'Vitamin Water',
            'Snapple',
            'Arizona Tea',
            'Minute Maid',
            'Tropicana',
            'Nestea',
            'Powerade',
            'Brisk'
        ];

        return [
            'name' => $this->nextName($productNames, $counter++),
            'price' => $this->faker->randomFloat(2, 0.5, 10), // Prices between 0.5 and 10
            'quantity_available' => $this->faker->numberBetween(1, 100),
        ];
    }

    /** Cycle through the names; once they run out, add a number so the name is never null. */
    private function nextName(array $names, int $index): string
    {
        $round = intdiv($index, count($names));

        return $names[$index % count($names)].($round ? ' '.($round + 1) : '');
    }
}
