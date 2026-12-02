<?php

use App\Support\PrivateFile;
use Illuminate\Database\Migrations\Migration;

/**
 * QA item D-1: complaint and postal attachments were stored on the PUBLIC disk, so /storage/<path> opened for
 * anyone - no login, no authorisation. New uploads now go to the private disk and
 * are streamed by an authorised route; this moves the ones already there.
 *
 * The stored path is the same on both disks, so the rows need no change - only the
 * file moves. Copy first, delete the public copy only once the private copy is
 * confirmed, so an interrupted run loses nothing and a re-run finishes the job (the
 * stream route falls back to the public disk for a file not yet moved).
 */
return new class extends Migration
{
    /** table => column holding the stored path */
    private const FILES = [
        'complaints' => 'attachment_path',
        'postal_records' => 'attachment_path',
    ];

    public function up(): void
    {
        foreach (self::FILES as $table => $column) {
            PrivateFile::moveColumnToPrivate($table, $column);
        }
    }

    /** Rolling back puts the files back where the old code expects them. */
    public function down(): void
    {
        foreach (self::FILES as $table => $column) {
            PrivateFile::moveColumnToPublic($table, $column);
        }
    }
};
