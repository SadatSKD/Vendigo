<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Models\VendingMachine;
use App\Services\CloudinaryImageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class CloudinaryImagesTest extends TestCase
{
    use RefreshDatabase;

    private function png(): UploadedFile
    {
        // A real 1-pixel PNG lets Laravel check file content without needing GD.
        return UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lJ0AAAAASUVORK5CYII='));
    }

    public function test_admin_can_add_a_product_image(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $images = Mockery::mock(CloudinaryImageService::class);
        $images->shouldReceive('replace')->once()->withArgs(function (Product $product, UploadedFile $file, string $folder) {
            $this->assertSame('products', $folder);
            $product->forceFill(['image_public_id' => 'vendigo/products/test', 'image_url' => 'https://res.cloudinary.com/demo/image/upload/test.png'])->save();
            return true;
        });
        $this->app->instance(CloudinaryImageService::class, $images);

        $this->actingAs($admin)->post('/products/create', [
            'name' => 'Water', 'price' => 1.50, 'quantity_available' => 10, 'image' => $this->png(),
        ])->assertRedirect('/products')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['name' => 'Water', 'image_public_id' => 'vendigo/products/test']);
    }

    public function test_invalid_product_upload_is_rejected_before_reaching_cloudinary(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $images = Mockery::mock(CloudinaryImageService::class);
        $images->shouldNotReceive('replace');
        $this->app->instance(CloudinaryImageService::class, $images);

        $response = $this->actingAs($admin)->post('/products/create', [
            'name' => 'Water', 'price' => 1.50, 'quantity_available' => 10,
            'image' => UploadedFile::fake()->create('fake.pdf', 5, 'application/pdf'),
        ]);
        $response->assertSessionHasErrors('image');

        $this->assertDatabaseMissing('products', ['name' => 'Water']);
    }

    public function test_failed_upload_does_not_leave_a_new_product(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $images = Mockery::mock(CloudinaryImageService::class);
        $images->shouldReceive('replace')->once()->andThrow(new RuntimeException('Connection failed'));
        $this->app->instance(CloudinaryImageService::class, $images);

        $this->actingAs($admin)->post('/products/create', [
            'name' => 'Water', 'price' => 1.50, 'quantity_available' => 10, 'image' => $this->png(),
        ])->assertSessionHasErrors('image');

        $this->assertDatabaseMissing('products', ['name' => 'Water']);
    }

    public function test_manager_can_create_a_machine_with_an_image(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
        $images = Mockery::mock(CloudinaryImageService::class);
        $images->shouldReceive('replace')->once()->withArgs(function (VendingMachine $machine, UploadedFile $file, string $folder) {
            $this->assertSame('machines', $folder);
            $machine->forceFill(['image_public_id' => 'vendigo/machines/created', 'image_url' => 'https://res.cloudinary.com/demo/image/upload/created.png'])->save();
            return true;
        });
        $this->app->instance(CloudinaryImageService::class, $images);

        $this->actingAs($manager)->post('/machines', [
            'code' => 'VM-NEW', 'name' => 'New Machine', 'location' => 'Lobby', 'image' => $this->png(),
        ])->assertRedirect('/machines')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('vending_machines', ['code' => 'VM-NEW', 'image_public_id' => 'vendigo/machines/created']);
    }

    public function test_manager_can_change_machine_image_but_replenisher_cannot(): void
    {
        $machine = VendingMachine::create(['code' => 'VM-IMG', 'name' => 'Image Test', 'location' => 'Lobby']);
        $manager = User::factory()->create(['role' => 'operator']);
        $fieldWorker = User::factory()->create(['role' => 'replenisher']);
        $images = Mockery::mock(CloudinaryImageService::class);
        $images->shouldReceive('replace')->once()->withArgs(function (VendingMachine $record, UploadedFile $file, string $folder) {
            $this->assertSame('machines', $folder);
            $record->forceFill(['image_public_id' => 'vendigo/machines/test', 'image_url' => 'https://res.cloudinary.com/demo/image/upload/test.png'])->save();
            return true;
        });
        $this->app->instance(CloudinaryImageService::class, $images);

        $this->actingAs($manager)->patch(route('machines.image.update', $machine), ['image' => $this->png()])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('vendigo/machines/test', $machine->fresh()->image_public_id);

        $this->actingAs($fieldWorker)->patch(route('machines.image.update', $machine), ['image' => $this->png()])
            ->assertForbidden();
    }

    public function test_user_can_add_a_profile_image(): void
    {
        $user = User::factory()->create(['role' => 'replenisher']);
        $images = Mockery::mock(CloudinaryImageService::class);
        $images->shouldReceive('replace')->once()->withArgs(function (User $record, UploadedFile $file, string $folder) {
            $this->assertSame('profiles', $folder);
            $record->forceFill(['image_public_id' => 'vendigo/profiles/test', 'image_url' => 'https://res.cloudinary.com/demo/image/upload/test.png'])->save();
            return true;
        });
        $this->app->instance(CloudinaryImageService::class, $images);

        $this->actingAs($user)->patch('/profile', [
            'name' => 'Field Worker', 'email' => $user->email, 'image' => $this->png(),
        ])->assertRedirect('/profile')->assertSessionHasNoErrors();

        $this->assertSame('vendigo/profiles/test', $user->fresh()->image_public_id);
        $this->assertSame('Field Worker', $user->fresh()->name);
    }

    public function test_replacing_and_removing_an_image_cleans_up_the_previous_asset(): void
    {
        $product = Product::factory()->create(['image_public_id' => 'vendigo/products/old']);
        $images = Mockery::mock(CloudinaryImageService::class)->makePartial();
        $images->shouldReceive('upload')->once()->andReturn([
            'public_id' => 'vendigo/products/new',
            'url' => 'https://res.cloudinary.com/demo/image/upload/new.png',
        ]);
        $images->shouldReceive('delete')->once()->with('vendigo/products/old');
        $images->shouldReceive('delete')->once()->with('vendigo/products/new');

        $images->replace($product, $this->png(), 'products');
        $this->assertSame('vendigo/products/new', $product->fresh()->image_public_id);
        $images->remove($product);
        $this->assertNull($product->fresh()->image_public_id);
        $this->assertNull($product->fresh()->image_url);
    }
}
