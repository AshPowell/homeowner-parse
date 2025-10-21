<?php

use App\Http\Controllers\ProcessCSVController;
use Illuminate\Support\Facades\Route;

Route::get('/', ProcessCSVController::class);
