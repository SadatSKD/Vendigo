<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Database\Seeders\BangladeshProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BangladeshProductSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_is_repeatable_and_preserves_existing_demo_product_ids(): void
    {
        $legacy = Product::factory()->create([
            'name' => 'Coke',
            'price' => 8.21,
            'quantity_available' => 7,
        ]);

        $this->seed(BangladeshProductSeeder::class);
        $this->seed(BangladeshProductSeeder::class);

        $this->assertSame(20, Product::count());
        $updated = $legacy->fresh();
        $this->assertSame('PRAN Frooto Mango 250 ml', $updated->name);
        $this->assertSame('Beverages', $updated->category);
        $this->assertSame(7, $updated->quantity_available);
        $this->assertStringStartsWith('https://res.cloudinary.com/', $updated->image_url);
    }

    public function test_catalog_category_filter_shows_local_product_images_and_taka_prices(): void
    {
        $this->seed(BangladeshProductSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('products.index', ['category' => 'Snacks']))
            ->assertOk()
            ->assertSee('PRAN Chanachur 35 g')
            ->assertSee('res.cloudinary.com')
            ->assertSee('৳20.00')
            ->assertDontSee('PRAN Frooto Mango 250 ml');
    }
}
