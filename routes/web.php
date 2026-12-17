<?php

use App\Http\Controllers\MediaController;
use Illuminate\Support\Facades\Route;

Route::prefix((string) config('app.subpath', ''))->group(function (): void {
    Route::get('/media/{asset}', MediaController::class)->whereNumber('asset')->name('media.show');
});
