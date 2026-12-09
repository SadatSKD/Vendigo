<?php

use App\Http\Controllers\Assistant\ChatController;
use Illuminate\Support\Facades\Route;

// This read-only endpoint is public for site visitors, with CSRF and a small quota guard.
Route::post('/assistant/message', ChatController::class)
    ->middleware('throttle:8,1')
    ->name('assistant.message');
