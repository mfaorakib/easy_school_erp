<?php

use Illuminate\Support\Facades\Route;
use Modules\Lesson\Http\Controllers\LessonController;
use Modules\Lesson\Http\Controllers\OverviewController;
use Modules\Lesson\Http\Controllers\TopicController;

Route::middleware('auth')->prefix('lesson')->name('lesson.')->group(function () {
    Route::trashRoutes('lessons', LessonController::class, 'lessons');
    Route::resource('lessons', LessonController::class)->parameters(['lessons' => 'lesson']);

    // Topics hang under a lesson: `topics/create?lesson_id=` replaces the old inline form (which
    // 404'd as a page of its own); toggle marks a topic done/undone.
    Route::trashRoutes('topics', TopicController::class, 'topics');
    Route::post('topics/{topic}/toggle', [TopicController::class, 'toggle'])->name('topics.toggle');
    Route::resource('topics', TopicController::class)->parameters(['topics' => 'topic']);

    Route::get('overview', [OverviewController::class, 'index'])->name('overview.index');
});
