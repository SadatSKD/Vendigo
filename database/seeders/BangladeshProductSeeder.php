<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Stock the demo catalog with familiar, shelf-stable Bangladeshi products.
 * Cloudinary references are committed separately from credentials so fresh
 * installations can display the same catalog without uploading images again.
 */
class BangladeshProductSeeder extends Seeder
{
    /**
     * The old name identifies only untouched factory demo rows. Prices are
     * illustrative vending prices in BDT, not manufacturer retail prices.
     *
     * @var array<int, array{old: string, name: string, category: string, price: int, image: int}>
     */
    private const PRODUCTS = [
        ['old' => 'Coke', 'name' => 'PRAN Frooto Mango 250 ml', 'category' => 'Beverages', 'price' => 35, 'image' => 29],
        ['old' => 'Pepsi', 'name' => 'PRAN Drinking Water 500 ml', 'category' => 'Beverages', 'price' => 20, 'image' => 21],
        ['old' => 'Water', 'name' => 'PRAN Up Lemon Lime 250 ml', 'category' => 'Beverages', 'price' => 25, 'image' => 16],
        ['old' => 'Sprite', 'name' => 'PRAN Mango Fruit Drink 250 ml', 'category' => 'Beverages', 'price' => 35, 'image' => 28],
        ['old' => 'Fanta', 'name' => 'FruitFun Mango 250 ml', 'category' => 'Beverages', 'price' => 30, 'image' => 25],
        ['old' => 'Mountain Dew', 'name' => 'PRAN Fruitix Mango 250 ml', 'category' => 'Beverages', 'price' => 30, 'image' => 26],
        ['old' => 'Dr Pepper', 'name' => 'PRAN Chanachur 35 g', 'category' => 'Snacks', 'price' => 20, 'image' => 107],
        ['old' => 'Gatorade', 'name' => 'PRAN Jhal Chanachur 30 g', 'category' => 'Snacks', 'price' => 20, 'image' => 112],
        ['old' => 'Red Bull', 'name' => 'PRAN Potato Cracker 15 g', 'category' => 'Snacks', 'price' => 15, 'image' => 89],
        ['old' => 'Monster', 'name' => 'PRAN Jhal Muri 25 g', 'category' => 'Snacks', 'price' => 20, 'image' => 105],
        ['old' => '7 Up', 'name' => 'PRAN Mango Bar 14 g', 'category' => 'Snacks', 'price' => 15, 'image' => 102],
        ['old' => 'Lipton Iced Tea', 'name' => 'Bisk Club Shero Biscuit 85 g', 'category' => 'Biscuits', 'price' => 50, 'image' => 281],
        ['old' => 'Vitamin Water', 'name' => 'Fazlee Mango Fruit Drink 250 ml', 'category' => 'Beverages', 'price' => 35, 'image' => 24],
        ['old' => 'Snapple', 'name' => 'Maxx Cola 250 ml', 'category' => 'Beverages', 'price' => 25, 'image' => 13],
        ['old' => 'Arizona Tea', 'name' => 'PRAN Puff Corn Spicy 8 g', 'category' => 'Snacks', 'price' => 10, 'image' => 87],
        ['old' => 'Minute Maid', 'name' => 'PRAN Badam Bhaja 18 g', 'category' => 'Snacks', 'price' => 15, 'image' => 119],
        ['old' => 'Tropicana', 'name' => 'PRAN Litchi Drink 250 ml', 'category' => 'Beverages', 'price' => 30, 'image' => 22],
        ['old' => 'Nestea', 'name' => 'PRAN Fried Peas 11 g', 'category' => 'Snacks', 'price' => 15, 'image' => 120],
        ['old' => 'Powerade', 'name' => 'PRAN Potato Sticks 12 g', 'category' => 'Snacks', 'price' => 15, 'image' => 90],
        ['old' => 'Brisk', 'name' => 'PRAN Chocolate Milk Tetra', 'category' => 'Dairy', 'price' => 35, 'image' => 135],
    ];

    public function run(): void
    {
        $images = json_decode(file_get_contents(database_path('seeders/data/bangladesh_product_images.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach (self::PRODUCTS as $item) {
            // Preserve machine stock links by renaming only untouched factory rows.
            $demo = Product::query()
                ->where('name', $item['old'])
                ->where('id', '<=', 20)
                ->whereNull('image_url')
                ->whereBetween('price', [0.5, 10])
                ->whereDoesntHave('transactions')
                ->first();

            $product = $demo ?? Product::firstOrNew(['name' => $item['name']]);

            if ($demo || ! $product->exists) {
                $product->name = $item['name'];
                $product->price = $item['price'];
                if (! $product->exists) {
                    $product->quantity_available = 40;
                }
            }

            if ($demo || ! $product->exists) {
                $product->category = $item['category'];
            }

            // A manually uploaded image always wins over the demo artwork.
            if (! $product->image_url) {
                $image = $images[(string) $item['image']];
                $product->forceFill(['image_public_id' => $image['public_id'], 'image_url' => $image['url']]);
            }

            $product->save();
        }
    }
}
