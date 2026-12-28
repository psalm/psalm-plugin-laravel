<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use IndirectMethodReferencesFixture\Controllers\GroupRouted;
use IndirectMethodReferencesFixture\Controllers\PlainResourceController;
use IndirectMethodReferencesFixture\Controllers\ResourceWithoutSuffix;
use IndirectMethodReferencesFixture\Models\Invoice;

Route::resource('plain', PlainResourceController::class);
Route::resource('without-suffix', ResourceWithoutSuffix::class);
Route::model('invoice', Invoice::class);

Route::get('/export', 'IndirectMethodReferencesFixture\\Controllers\\StringRoutedAction@export');
Route::get('/image', ['uses' => '\IndirectMethodReferencesFixture\Controllers\StringRoutedAction@GetImage']);
Route::get('/show', 'IndirectMethodReferencesFixture\\Controllers\\IlluminateRoutedAction@show');

// Nothing to record: a private method, a missing one, an unknown class.
Route::get('/private', 'IndirectMethodReferencesFixture\\Controllers\\StringRoutedAction@privateOnly');
Route::get('/missing', 'IndirectMethodReferencesFixture\\Controllers\\StringRoutedAction@missing');
Route::get('/unknown', 'IndirectMethodReferencesFixture\\Controllers\\Unknown@export');

Route::controller(GroupRouted::class)->prefix('group')->group(function (): void {
    Route::get('/category', 'category');
    Route::get('/hidden', 'hidden');
    Route::get('/missing', 'missing');
});
