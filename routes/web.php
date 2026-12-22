<?php

use App\Http\Controllers\CrawlRunController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\WatchController;
use Illuminate\Support\Facades\Route;

// Single-user local tool: no login. The app port is bound to 127.0.0.1 only (docker-compose.yml);
// CSRF protection of the "web" middleware group still applies to every form.

Route::redirect('/', '/posts');

Route::post('/groups/crawl-all', [GroupController::class, 'crawlAll'])->name('groups.crawl-all');
Route::resource('groups', GroupController::class)->except('show');
Route::patch('/groups/{group}/toggle', [GroupController::class, 'toggle'])->name('groups.toggle');
Route::post('/groups/{group}/crawl', [GroupController::class, 'crawl'])->name('groups.crawl');

Route::get('/posts', [PostController::class, 'index'])->name('posts.index');
Route::get('/posts/pulse', [PostController::class, 'pulse'])->name('posts.pulse');
Route::post('/posts/{post}/status', [PostController::class, 'status'])->name('posts.status');
Route::post('/posts/{post}/block-author', [PostController::class, 'blockAuthor'])->name('posts.block-author');
Route::get('/posts/{post}/open', [PostController::class, 'open'])->name('posts.open');

Route::get('/crawl-runs', [CrawlRunController::class, 'index'])->name('crawl-runs.index');
Route::get('/crawl-runs/{crawlRun}', [CrawlRunController::class, 'show'])->name('crawl-runs.show');

Route::resource('watches', WatchController::class)->except(['show', 'create']);

Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
Route::put('/settings/auto-crawl', [SettingsController::class, 'autoCrawl'])->name('settings.auto-crawl');
Route::put('/settings/telegram', [SettingsController::class, 'telegram'])->name('settings.telegram');
Route::delete('/settings/telegram', [SettingsController::class, 'removeTelegram'])->name('settings.telegram.remove');
Route::put('/settings/message', [SettingsController::class, 'message'])->name('settings.message');
Route::delete('/settings/blocked-authors/{author}', [SettingsController::class, 'unblock'])->name('settings.unblock');
