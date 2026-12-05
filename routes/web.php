<?php

use App\Http\Controllers\Admin\AdminChatController;
use App\Http\Controllers\Admin\SupportMediaController;
use App\Http\Controllers\StorageProxyController;
use App\Http\Controllers\TelegramLinkController;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/privacy-policy', function () {
    return view('privacy-policy');
})->name('privacy-policy');

Route::get('/terms', function () {
    return view('terms');
})->name('terms');

// Telegram profil ulash — web link (mobil da deep linkga redirect)
Route::get('/telegram-link', TelegramLinkController::class)->name('telegram.link');

// Admin chat media — rasm va voice xabarlar uchun
Route::get('/admin/chat/media/{message}', [AdminChatController::class, 'media'])
    ->middleware(['web', 'auth', EnsureUserIsAdmin::class])
    ->name('admin.chat.media');

// Admin support — Telegram fayllari (rasm, ovoz, video, hujjat)
Route::get('/admin/support/media/{message}', SupportMediaController::class)
    ->middleware(['web', 'auth', EnsureUserIsAdmin::class])
    ->name('admin.support.media');

// R2 rasmlarini proxy orqali berish (R2_PUBLIC_URL bo'sh bo'lsa)
Route::get('/media/{path}', [StorageProxyController::class, 'show'])
    ->where('path', '.*')
    ->name('media.show');
