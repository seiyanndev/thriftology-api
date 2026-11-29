<?php

use App\Http\Controllers\ItemController;
use App\Http\Controllers\ItemPhotoController;
use App\Http\Controllers\ItemPhotoUploadController;
use App\Http\Controllers\MeController;
use App\Http\Controllers\StatsSummaryController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['auth:supabase', 'throttle:api'])->group(function (): void {
    Route::get('me', [MeController::class, 'show'])->name('me.show');
    Route::patch('me', [MeController::class, 'update'])->name('me.update');

    Route::get('items', [ItemController::class, 'index'])->name('items.index');
    Route::post('items', [ItemController::class, 'store'])->name('items.store');
    // A non-UUID id is a 404, not a database error on Postgres.
    Route::get('items/{item}', [ItemController::class, 'show'])->whereUuid('item')->name('items.show');
    Route::patch('items/{item}', [ItemController::class, 'update'])->whereUuid('item')->name('items.update');
    Route::delete('items/{item}', [ItemController::class, 'destroy'])->whereUuid('item')->name('items.destroy');

    Route::post('items/{item}/photos/upload-url', ItemPhotoUploadController::class)
        ->whereUuid('item')->name('items.photos.upload-url');
    Route::post('items/{item}/photos', [ItemPhotoController::class, 'store'])
        ->whereUuid('item')->name('items.photos.store');
    // scopeBindings: the photo must belong to this item, or it's a 404.
    Route::delete('items/{item}/photos/{photo}', [ItemPhotoController::class, 'destroy'])
        ->whereUuid(['item', 'photo'])->scopeBindings()->name('items.photos.destroy');

    Route::get('stats/summary', StatsSummaryController::class)->name('stats.summary');
});
