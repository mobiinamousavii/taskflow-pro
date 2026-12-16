<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvitationPageController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthController::class, 'index'])->name('welcome');

Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// صفحه ی دعوت از ایمیل
Route::get('/invitations/{token}', [InvitationPageController::class, 'show'])->name('invitations.show');
Route::post('/invitations/{token}/accept', [InvitationPageController::class, 'accept'])->name('invitations.accept');
Route::post('/invitations/{token}/reject', [InvitationPageController::class, 'reject'])->name('invitations.reject');
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'personaldashboard'])->name('dashboard');
});
