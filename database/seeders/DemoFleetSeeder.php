<?php

namespace Database\Seeders;

use App\Models\MachineProductStock;
use App\Models\Product;
use App\Models\VendigoSetting;
use App\Models\VendingMachine;
use App\Services\LowStockAlertService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Add 17 varied demo machines alongside the original three.
 * Existing machines and their stock are never changed when this seeder is run again.
 */
class DemoFleetSeeder extends Seeder
{
    public function run(): void
    {
        $productCount = Product::count();
        if ($productCount < 6) {
            Product::factory()->count(6 - $productCount)->create();
        }

        $products = Product::orderBy('id')->take(12)->get()->all();
        $offlineAfterHours = max(1, (int) VendigoSetting::current()->offline_after_hours);
        $areas = [
            'Gulshan 1', 'Banani', 'Uttara', 'Mirpur 10', 'Mohakhali', 'Farmgate',
            'Motijheel', 'Shahbag', 'New Market', 'Wari', 'Tejgaon', 'Bashundhara',
            'Paltan', 'Khilgaon', 'Elephant Road', 'Jatrabari', 'Lalmatia',
        ];
        $models = ['VendPro X2', 'SnackBox 300', 'QuickVend Mini'];

        // Shuffling with a fixed seed gives varied but repeatable demo scenarios.
        $statuses = (new Randomizer(new Mt19937(4712026)))->shuffleArray([
            'normal', 'normal', 'normal', 'normal', 'normal',
            'needs_restocking', 'needs_restocking', 'needs_restocking', 'needs_restocking', 'needs_restocking',
            'offline', 'offline', 'offline', 'offline', 'offline',
            'out_of_stock', 'out_of_stock',
        ]);

        DB::transaction(function () use ($areas, $models, $offlineAfterHours, $products, $statuses) {
            foreach ($areas as $index => $area) {
                $number = $index + 4;
                $code = sprintf('VM-DEMO-%02d', $number);
                $random = new Randomizer(new Mt19937(4712026 + $number));
                $status = $statuses[$index];

                $lastReport = $status === 'offline'
                    ? now()->subHours($offlineAfterHours + $random->getInt(2, 5))
                    : now()->subMinutes($random->getInt(5, 40));

                $machine = VendingMachine::firstOrCreate(['code' => $code], [
                    'name' => $area.' Vending Point',
                    'location' => 'Road '.$random->getInt(1, 30).', '.$area.', Dhaka',
                    'model' => $models[$random->getInt(0, count($models) - 1)],
                    'contact_person' => fake()->name(),
                    'threshold' => $random->getInt(3, 6),
                    'last_reported_at' => $lastReport,
                    'is_active' => true,
                ]);

                if (! $machine->wasRecentlyCreated) {
                    continue;
                }

                foreach (array_slice($random->shuffleArray($products), 0, 6) as $slot => $product) {
                    $capacity = $random->getInt(20, 30);

                    // The first item establishes the planned status; other items stay healthy.
                    $quantity = match (true) {
                        $status === 'out_of_stock' && $slot === 0 => 0,
                        $status === 'needs_restocking' && $slot === 0 => $random->getInt(1, 2),
                        $status === 'offline' => $random->getInt(0, $capacity),
                        default => $random->getInt(10, $capacity),
                    };

                    $stock = MachineProductStock::create([
                        'vending_machine_id' => $machine->id,
                        'product_id' => $product->id,
                        'quantity' => $quantity,
                        'capacity' => $capacity,
                    ]);
                    app(\App\Services\MachineStockService::class)->recordInitial($stock);
                }
            }
        });

        app(LowStockAlertService::class)->sync();
    }
}
