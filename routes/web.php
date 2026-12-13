<?php

use App\Http\Controllers\DemoSiteController;
use App\Http\Controllers\PreviewController;
use Illuminate\Support\Facades\Route;

// Demo website that shows the CMS content. Replace it with the client's design.
Route::get('/', DemoSiteController::class)->name('home');

// Live preview of a page for the editor's iframe. Opened with the signed preview_url from the page API.
Route::get('/preview/pagina/{page}', [PreviewController::class, 'page'])->middleware('signed')->name('preview.page');

// The admin panel is a Vue app; Vue Router handles every path under /admin.
Route::view('/admin/{path?}', 'admin')->where('path', '.*')->name('admin');
