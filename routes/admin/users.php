<?php

use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/users', [UserController::class, 'index'])->name('users.index');
Route::put('/users/{user}/role', [UserController::class, 'updateRole'])->name('users.role.update');
Route::put('/users/{user}/loa', [UserController::class, 'updateLoa'])->name('users.loa.update');
Route::post('/users/{user}/ping', [UserController::class, 'pingPlayer'])->name('users.ping');
Route::post('/users/{user}/temporary-password', [UserController::class, 'issueTemporaryPassword'])->name('users.temporary_password');
Route::post('/users/{user}/reset-link', [UserController::class, 'generateResetLink'])->name('users.reset_link');
