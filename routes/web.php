<?php

use App\Http\Controllers\MediaController;
use Illuminate\Support\Facades\Route;

Route::get('/media/{asset}', MediaController::class)->whereNumber('asset')->name('media.show');
