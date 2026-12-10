<?php

namespace Database\Seeders;

use App\Models\MachineProductStock;
use App\Models\Product;
use App\Models\Replenishment;
use App\Models\User;
use App\Models\VendigoSetting;
use App\Models\VendingMachine;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Demo data for the Low Stock Alerts and Replenishment History screens.
 * Run with: php artisan db:seed --class=VendigoDemoSeeder
 */
class VendigoDemoSeeder extends Seeder
{
    public function run(): void
    {
        VendigoSetting::current();

        $staff = collect([
            ['Rafi Replenisher', 'replenisher@gmail.com', 'replenisher'],
            ['Olivia Operator', 'operator@gmail.com', 'operator'],
        ])->map(fn ($u) => User::firstOrCreate(['email' => $u[1]], ['name' => $u[0], 'password' => Hash::make('12345678'), 'role' => $u[2]]));
        $replenisher = $staff[0];

        if (Product::count() === 0) {
            $this->call(BangladeshProductSeeder::class);
        }
        $products = Product::orderBy('id')->take(6)->get();

        $machines = [
            ['VM-001', 'BRAC University', 'Merul Badda, Dhaka', 'VendPro X2', null],
            ['VM-002', 'Bashundhara City', 'Panthapath, Dhaka', 'VendPro X2', 8],
            ['VM-003', 'Dhanmondi Lake', 'Road 8, Dhanmondi', 'SnackBox 300', null],
        ];

        foreach ($machines as $i => [$code, $name, $location, $model, $threshold]) {
            $machine = VendingMachine::firstOrCreate(['code' => $code], [
                'name' => $name, 'location' => $location, 'model' => $model,
                'contact_person' => 'Site contact', 'threshold' => $threshold, 'last_reported_at' => now()->subMinutes(10 * ($i + 1)),
            ]);

            foreach ($products as $j => $product) {
                // A mix of healthy, low and empty slots so alerts show up straight away.
                $quantity = [18, 2, 0, 12, 4, 15][($i + $j) % 6];
                $stock = MachineProductStock::firstOrCreate(
                    ['vending_machine_id' => $machine->id, 'product_id' => $product->id],
                    ['quantity' => $quantity, 'capacity' => 20]
                );
                if ($stock->wasRecentlyCreated) app(\App\Services\MachineStockService::class)->recordInitial($stock);
            }
        }

        // Fill out the rest of the demo fleet before opening any low-stock alerts.
        $this->call(DemoFleetSeeder::class);

        // One completed restock so Replenishment History has a record.
        if (! Replenishment::where('reference', 'RH-DEMO01')->exists()) {
            $machine = VendingMachine::where('code', 'VM-003')->first();
            $record = Replenishment::create([
                'reference' => 'RH-DEMO01', 'vending_machine_id' => $machine->id, 'assigned_to' => $replenisher->id,
                'assigned_at' => now()->subDay(), 'completed_by' => $replenisher->id, 'completed_at' => now()->subHours(20),
                'status' => 'completed', 'duration_minutes' => 25, 'notes' => 'Restocked after weekend rush.',
            ]);
            foreach ($machine->stocks()->take(3)->get() as $stock) {
                $record->items()->create(['product_id' => $stock->product_id, 'quantity_before' => 2, 'quantity_added' => 18, 'quantity_after' => 20]);
            }
        }

        $this->call(DemoAssignedStopsSeeder::class);
    }
}
