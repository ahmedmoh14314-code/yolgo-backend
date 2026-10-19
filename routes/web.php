<?php

use App\Http\Controllers\PublicSupportController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'pages.home')->name('home');
Route::view('/privacy', 'pages.privacy')->name('privacy');
Route::view('/terms', 'pages.terms')->name('terms');
Route::view('/contact', 'pages.contact')->name('contact');

Route::get('/support', fn () => view('pages.support', ['deletionMode' => false]))
    ->name('support');

Route::get('/account-deletion', fn () => view('pages.support', ['deletionMode' => true]))
    ->name('account-deletion');

Route::post('/support', PublicSupportController::class)
    ->middleware('throttle:5,10')
    ->name('support.submit');
