<?php

use App\Http\Controllers\PreviewController;
use App\Http\Controllers\SitePageController;
use Illuminate\Support\Facades\Route;

// Live preview of a page for the editor's iframe. Opened with the signed preview_url from the page API.
Route::get('/preview/pagina/{page}', [PreviewController::class, 'page'])->middleware('signed')->name('preview.page');

// The admin panel is a Vue app; Vue Router handles every path under /admin.
Route::view('/admin/{path?}', 'admin')->where('path', '.*')->name('admin');

// The client's site: published pages by path. "/" shows the demo website until a home page is published.
Route::get('/', SitePageController::class)->name('home');
Route::fallback(SitePageController::class)->name('page');
