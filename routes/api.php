<?php

use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\QuestionController;
use Illuminate\Support\Facades\Route;

Route::apiResource('documents', DocumentController::class)->only(['index', 'store', 'show', 'destroy']);

Route::get('questions', [QuestionController::class, 'index'])->name('questions.index');
Route::post('questions', [QuestionController::class, 'store'])
    ->middleware('throttle:questions')
    ->name('questions.store');
