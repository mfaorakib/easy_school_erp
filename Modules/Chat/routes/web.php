<?php

use Illuminate\Support\Facades\Route;
use Modules\Chat\Http\Controllers\ChatController;
use Modules\Chat\Http\Controllers\ContactController;
use Modules\Chat\Http\Controllers\FileController;
use Modules\Chat\Http\Controllers\GroupChatController;
use Modules\Chat\Http\Controllers\GroupManageController;

Route::middleware('auth')->prefix('chat')->name('chat.')->group(function () {
    // --- Direct messaging (Agent A) ---
    Route::get('/', [ChatController::class, 'index'])->name('index');
    Route::get('with/{user}', [ChatController::class, 'show'])->name('show');
    Route::get('with/{user}/older', [ChatController::class, 'older'])->name('older');
    Route::post('with/{user}', [ChatController::class, 'send'])->name('send');

    // --- Attachments: the only way to open one (they sit on the private disk, QA item D-1) ---
    Route::get('files/direct/{message}', [FileController::class, 'direct'])->name('files.direct');
    Route::get('files/group/{message}', [FileController::class, 'group'])->name('files.group');

    // --- Contacts + block/unblock (Agent D) ---
    Route::get('contacts', [ContactController::class, 'index'])->name('contacts');
    Route::post('block/{user}', [ContactController::class, 'block'])->name('block');
    Route::delete('block/{user}', [ContactController::class, 'unblock'])->name('unblock');

    // --- Groups: list, create, edit, delete / restore / delete forever -------------------
    // The literal segments (create, bulk, {id}/restore ...) are declared BEFORE the {group}
    // routes below so they are never read as a group id.
    Route::get('groups', [GroupChatController::class, 'index'])->name('groups.index');
    Route::get('groups/create', [GroupManageController::class, 'create'])->name('groups.create');
    Route::post('groups', [GroupManageController::class, 'store'])->name('groups.store');
    Route::trashRoutes('groups', GroupManageController::class, 'groups');

    // The old, inconsistent URL still works: GET goes to the new form, POST still saves (QA item CH-2).
    Route::get('groups-create', fn () => redirect()->route('chat.groups.create'))->name('groups.create.legacy');
    Route::post('groups-create', [GroupManageController::class, 'store'])->name('groups.store.legacy');

    Route::get('groups/{group}/edit', [GroupManageController::class, 'edit'])->name('groups.edit');
    Route::put('groups/{group}', [GroupManageController::class, 'update'])->name('groups.update');
    Route::delete('groups/{group}', [GroupManageController::class, 'destroy'])->name('groups.destroy');

    Route::get('groups/{group}/members', [GroupManageController::class, 'members'])->name('groups.members');
    Route::post('groups/{group}/members', [GroupManageController::class, 'addMember'])->name('groups.members.add');
    Route::put('groups/{group}/members/{user}', [GroupManageController::class, 'setRole'])->name('groups.members.role');
    Route::delete('groups/{group}/members/{user}', [GroupManageController::class, 'removeMember'])->name('groups.members.remove');

    // --- Group thread (Agent B) --- ({group} routes last so they don't shadow the above) ---
    Route::get('groups/{group}', [GroupChatController::class, 'show'])->name('groups.show');
    Route::get('groups/{group}/older', [GroupChatController::class, 'older'])->name('groups.older');
    Route::post('groups/{group}', [GroupChatController::class, 'send'])->name('groups.send');
});
