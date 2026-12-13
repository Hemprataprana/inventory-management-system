<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');
Route::view('/login', 'auth.login')->name('login');
Route::view('/register', 'auth.register');

Route::prefix('admin')->group(function () {
    Route::view('dashboard', 'admin.dashboard');
    Route::view('users', 'admin.users');
    Route::view('stores', 'admin.stores');
    Route::view('categories', 'admin.categories');
    Route::view('products', 'admin.products');
    Route::view('warehouse', 'admin.warehouse');
    Route::view('ledger', 'admin.ledger');
    Route::view('allocations', 'admin.allocations');
    Route::view('damage-reports', 'admin.damage-reports');
    Route::view('requests', 'admin.requests');
    Route::view('reports', 'admin.reports');
    Route::view('audit-log', 'admin.audit-log');
Route::view('profile', 'admin.profile');
});

Route::prefix('store')->group(function () {
    Route::view('dashboard', 'store.dashboard');
    Route::view('incoming', 'store.incoming');
    Route::view('stock', 'store.stock');
    Route::view('history', 'store.history');
    Route::view('requests', 'store.requests');
    Route::view('profile', 'store.profile');
});