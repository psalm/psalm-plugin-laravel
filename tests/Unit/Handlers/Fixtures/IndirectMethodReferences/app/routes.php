<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use IndirectMethodReferencesFixture\Controllers\PlainResourceController;
use IndirectMethodReferencesFixture\Controllers\ResourceWithoutSuffix;

Route::resource('plain', PlainResourceController::class);
Route::resource('without-suffix', ResourceWithoutSuffix::class);
