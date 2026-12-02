<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sensitive uploads (chat attachments, student and admission documents, complaint
 * and postal scans, accounting vouchers, Download Center files) live on the PRIVATE
 * disk (storage/app/private), never the public one. The public disk is served as
 * /storage/<path> with no login and no check, so anything kept there opens for
 * anyone who holds - or guesses - the URL (QA item D-1).
 *
 * Each module keeps its own named route and its own authorisation (permission,
 * ownership or membership) and then hands the stored path to {@see self::response()},
 * which does the streaming. School branding (logos, certificate / ID-card artwork)
 * and people's photos stay on the public disk: they are printed into PDFs and shown
 * on the public site, and are not secrets.
 *
 * Rows written before the move still point at a file that may sit on the public
 * disk until the module's data migration has run, so reads fall back to it and
 * deletes clear both copies.
 */
final class PrivateFile
{
    /** The private disk (config/filesystems.php). */
    public const DISK = 'local';

    /** Types a browser can show in place; everything else is offered as a download. */
    private const INLINE = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'mp3', 'mp4', 'txt'];

    /** Saves an upload on the private disk and returns the stored path (e.g. `chat/<hash>.pdf`). */
    public static function store(UploadedFile $file, string $directory): string
    {
        return $file->store($directory, self::DISK);
    }

    /** Removes the file from the private disk and any older copy still on the public one. */
    public static function delete(?string $path): void
    {
        if (blank($path)) {
            return;
        }

        Storage::disk(self::DISK)->delete($path);
        Storage::disk('public')->delete($path);
    }

    /** The disk currently holding the file: private first, public only for a file not yet moved. */
    public static function diskHolding(?string $path): ?string
    {
        if (blank($path) || str_contains($path, '..')) {
            return null;
        }

        foreach ([self::DISK, 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }

        return null;
    }

    public static function exists(?string $path): bool
    {
        return self::diskHolding($path) !== null;
    }

    /**
     * Streams the stored file, or 404s when it is gone. Call this only AFTER the
     * caller has authorised the request.
     *
     * Pass the original filename when the model keeps one (chat `attachment_name`);
     * otherwise the stored name is used. Images, PDFs and plain text open in the
     * browser, anything else downloads - judged by the STORED extension (derived from
     * the file's content when it was saved), never by the name a user supplied.
     */
    public static function response(?string $path, ?string $downloadName = null): StreamedResponse
    {
        $disk = self::diskHolding($path);
        abort_unless($disk, 404);

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        // A header filename may not carry a path separator or a control character.
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/', '-', filled($downloadName) ? $downloadName : basename($path));

        return Storage::disk($disk)->response(
            $path,
            $name,
            ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=0, must-revalidate'],
            in_array($extension, self::INLINE, true) ? 'inline' : 'attachment',
        );
    }

    /** A readable download name: the label (a title, a type) with the stored file's extension. */
    public static function nameFor(?string $label, ?string $path, string $fallback = 'file'): string
    {
        $label = trim((string) $label) !== '' ? trim($label) : $fallback;
        $extension = pathinfo((string) $path, PATHINFO_EXTENSION);

        return $extension !== '' && ! str_ends_with(strtolower($label), '.'.strtolower($extension)) ? $label.'.'.$extension : $label;
    }

    // ------------------------------------------------------------------ data migrations

    /**
     * Moves every file a table column points at from the public disk to the private one.
     * For a module's "move to the private disk" migration.
     *
     * The stored path is the same on both disks, so rows need no change - only the file
     * moves. Copy first, delete the public copy only once the private copy is confirmed,
     * so an interrupted run loses nothing and a re-run finishes the job (reads fall back
     * to the public disk for a file not yet moved). A table or column that does not
     * exist is skipped. A path shared by two rows (an admission document and the student
     * document made from it) moves once.
     */
    public static function moveColumnToPrivate(string $table, string $column): void
    {
        self::moveColumn($table, $column, Storage::disk('public'), Storage::disk(self::DISK));
    }

    /** The reverse of {@see self::moveColumnToPrivate()}, for a migration's down(). */
    public static function moveColumnToPublic(string $table, string $column): void
    {
        self::moveColumn($table, $column, Storage::disk(self::DISK), Storage::disk('public'));
    }

    private static function moveColumn(string $table, string $column, $from, $to): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        DB::table($table)
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->orderBy('id')
            ->each(function ($row) use ($column, $from, $to) {
                $path = $row->{$column};

                if (str_contains($path, '..') || ! $from->exists($path)) {
                    return; // already moved, or never existed
                }

                if (! $to->exists($path)) {
                    $stream = $from->readStream($path);

                    if (! $stream || ! $to->writeStream($path, $stream)) {
                        return; // leave it where it is; the next run retries
                    }

                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }

                if ($to->exists($path)) {
                    $from->delete($path);
                }
            });
    }
}
