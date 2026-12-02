<?php

namespace App\Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Actions\SaveContent;
use App\Modules\Content\Actions\StoreUpload;
use App\Modules\Content\Http\Requests\SaveContentRequest;
use App\Modules\Content\Models\StoredFile;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Models\WorkItem;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Editor endpoints. Autosave and upload answer JSON (the editor calls them in the
 * background); downloads stream private files after the policy check. Every route
 * sits under the scoped {workspace} chain and its own `can:` middleware.
 */
class ContentController extends Controller
{
    public function saveDescription(SaveContentRequest $request, Workspace $workspace, Project $project, WorkItem $item, SaveContent $save): JsonResponse
    {
        $content = $save->forItem($item, $request->blocks(), (int) $request->integer('revision'));

        return response()->json(['revision' => $content->revision]);
    }

    public function saveNotes(SaveContentRequest $request, Workspace $workspace, Project $project, SaveContent $save): JsonResponse
    {
        $content = $save->forProjectNotes($project, $request->blocks(), (int) $request->integer('revision'));

        return response()->json(['revision' => $content->revision]);
    }

    public function upload(Request $request, Workspace $workspace, Project $project, StoreUpload $store): JsonResponse
    {
        $request->validate([
            // `image` excludes SVG; mimetypes checks the content, not the extension.
            'file' => ['required', 'file', 'image', 'mimetypes:'.implode(',', StoredFile::IMAGE_MIMES), 'max:'.StoredFile::MAX_KB],
        ]);

        $file = $store->store($project, $request->user(), $request->file('file'));

        return response()->json(['id' => $file->id, 'url' => $file->url()], 201);
    }

    public function download(Workspace $workspace, StoredFile $file): StreamedResponse
    {
        // Stored type, never re-sniffed; nosniff and a sandboxing CSP keep the browser from
        // treating the bytes as anything but the image they were validated as.
        return Storage::disk($file->disk)->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=3600',
        ], 'inline');
    }
}
