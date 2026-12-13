<?php

use App\Http\Controllers\ContactFormController;
use App\Http\Controllers\PreviewController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SitePageController;
use Illuminate\Support\Facades\Route;

// Live preview of a page for the editor's iframe. Opened with the signed preview_url from the page API.
Route::get('/preview/pagina/{page}', [PreviewController::class, 'page'])->middleware('signed')->name('preview.page');

// The contact form block of the public site posts here (with CSRF, no JavaScript needed).
Route::post('/formularios/contacto', ContactFormController::class)->name('forms.contact');

// For search engines: the published pages, and whether this install may be indexed (only in production).
Route::get('/sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');

// The admin panel is a Vue app; Vue Router handles every path under /admin.
Route::view('/admin/{path?}', 'admin')->where('path', '.*')->name('admin');

// The client's site: published pages by path. "/" shows the demo website until a home page is published.
Route::get('/', SitePageController::class)->name('home');
Route::fallback(SitePageController::class)->name('page');
