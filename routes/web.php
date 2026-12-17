<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\BrandLogoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

/*
| Guests: the login page only. There is no self-registration.
*/
Route::middleware('guest')->group(function (): void {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->name('login.store');
});

/*
| The company logo, open to everyone: an invoice pasted into an e-mail shows it in the customer's mail program.
*/
Route::get('brand/logo', BrandLogoController::class)->name('brand.logo');

/*
| Signed-in pages that need no feature switch (listed under "always" in config/permissions.php).
| The area files (sales, people, finance, admin) are loaded in bootstrap/app.php.
*/
Route::middleware(['auth', 'app'])->group(function (): void {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('password/change', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('password/change', [PasswordController::class, 'update'])->name('password.update');

    Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::get('profile/photo/{user}', [ProfileController::class, 'photo'])->name('profile.photo');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('notifications/{notification}', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
});
