<?php

use Illuminate\Support\Facades\Route;

// Auth-first: root must redirect to login (no public pages).
Route::get('/', function () {
    return redirect('/login');
})->name('home');
