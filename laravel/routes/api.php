<?php
use App\Http\Controllers\LessonController;
use Illuminate\Support\Facades\Route;

Route::post('/aulas/planejar', [LessonController::class, 'plan']);
Route::post('/series/resumo', [LessonController::class, 'series']);
