<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * QA item D-1: Download Center uploads were stored on the PUBLIC disk, so
 * /storage/downloads/<name> opened for anyone - no login, any audience, before
 * the publish date. New uploads now go to the private disk and are streamed by
 * an authorised route; this moves the ones already there.
 *
 * The stored path (`downloads/<hash>.pdf`) is the same on both disks, so the
 * rows need no change - only the file moves. Copy first, delete the public copy
 * only once the private copy is confirmed, so an interrupted run loses nothing
 * (the stream route falls back to the public disk for a file not yet moved).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('download_contents')) {
            return;
        }

        $public = Storage::disk('public');
        $private = Storage::disk('local');

        DB::table('download_contents')
            ->whereNotNull('file_path')
            ->orderBy('id')
            ->each(function ($row) use ($public, $private) {
                $path = $row->file_path;

                if (! $public->exists($path)) {
                    return; // already private, or never existed
                }

                if (! $private->exists($path)) {
                    $stream = $public->readStream($path);

                    if (! $stream || ! $private->writeStream($path, $stream)) {
                        return; // leave it where it is; the next run retries
                    }

                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }

                if ($private->exists($path)) {
                    $public->delete($path);
                }
            });
    }

    /** Rolling back puts the files back where the old code expects them. */
    public function down(): void
    {
        if (! Schema::hasTable('download_contents')) {
            return;
        }

        $public = Storage::disk('public');
        $private = Storage::disk('local');

        DB::table('download_contents')
            ->whereNotNull('file_path')
            ->orderBy('id')
            ->each(function ($row) use ($public, $private) {
                $path = $row->file_path;

                if ($private->exists($path) && ! $public->exists($path)) {
                    $stream = $private->readStream($path);

                    if ($stream && $public->writeStream($path, $stream)) {
                        $private->delete($path);
                    }

                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            });
    }
};
