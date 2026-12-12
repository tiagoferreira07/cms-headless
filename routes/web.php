<?php

use App\Http\Controllers\DemoSiteController;
use Illuminate\Support\Facades\Route;

// Demo website that shows the CMS content. Replace it with the client's design.
Route::get('/', DemoSiteController::class)->name('home');

// The admin panel is a Vue app; Vue Router handles every path under /admin.
Route::view('/admin/{path?}', 'admin')->where('path', '.*')->name('admin');
