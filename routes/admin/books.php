<?php

use App\Http\Controllers\Admin\BookController;
use Illuminate\Support\Facades\Route;

Route::get('/books', [BookController::class, 'index'])->name('books.index');
Route::get('/books/create', [BookController::class, 'create'])->name('books.create');
Route::post('/books', [BookController::class, 'store'])->name('books.store');
Route::get('/books/{book}/edit', [BookController::class, 'edit'])->name('books.edit');
Route::put('/books/{book}', [BookController::class, 'update'])->name('books.update');
Route::delete('/books/{book}', [BookController::class, 'destroy'])->name('books.destroy');
Route::post('/books/blueprint', [BookController::class, 'createFromBlueprint'])->name('books.blueprint');
Route::post('/books/{book}/clone', [BookController::class, 'cloneBook'])->name('books.clone');
Route::put('/books/{book}/modules/{module}/config', [BookController::class, 'updateModuleConfig'])
    ->name('books.modules.config.update');
