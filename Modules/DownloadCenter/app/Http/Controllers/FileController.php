<?php

namespace Modules\DownloadCenter\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\PrivateFile;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\DownloadCenter\Models\DownloadContent;

/**
 * Streams an uploaded file to someone allowed to have it (QA item D-1).
 *
 * Uploads used to sit in the PUBLIC disk, so /storage/downloads/<name> answered
 * to anybody who held the URL - signed in or not, in the audience or not, before
 * the publish date or after. They now live on the private disk and are only
 * reachable through here, which applies the same rule that lists the Download
 * Center: published, due, aimed at one of the user's roles (and their class).
 * Someone who may manage the content can always open it.
 */
class FileController extends Controller
{
    public function show(Request $request, DownloadContent $content)
    {
        $user = $request->user();

        $allowed = $user->can('download_center.edit')
            || DownloadContent::visibleTo($user)->whereKey($content->getKey())->exists();

        // 404, not 403: do not confirm that a hidden entry exists.
        abort_unless($allowed && $content->hasFile(), 404);

        $extension = strtolower(pathinfo($content->file_path, PATHINFO_EXTENSION));
        $name = Str::slug($content->title) ?: 'download';
        $name .= $extension !== '' ? '.'.$extension : '';

        return PrivateFile::response($content->file_path, $name);
    }
}
