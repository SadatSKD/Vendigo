<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('alerts:reconcile', function () {
    app(\App\Services\LowStockAlertService::class)->sync();
    $this->info('Low-stock alerts reconciled.');
})->purpose('Repair stock alerts after imports or interrupted writes');

Schedule::command('alerts:reconcile')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('replenishments:plan', function () {
    $counts = app(\App\Services\ReplenishmentPlanningService::class)->planAll();
    $this->info(sprintf('Created %d, extended %d, flagged %d for review; %d unchanged.',
        $counts['created'], $counts['updated'], $counts['review'], $counts['skipped']));
})->purpose('Repair missing replenishment plans from open stock alerts');

Schedule::command('replenishments:plan')->everyFiveMinutes()->withoutOverlapping();
