<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// The admin panel is a Vue app; Vue Router handles every path under /admin.
Route::view('/admin/{path?}', 'admin')->where('path', '.*')->name('admin');
