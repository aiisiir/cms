<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use App\Services\MediaStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** GET /media/{id}/{file}?w=&h= : sends an uploaded file (or a resized copy) with its detected type. The {file} part is only cosmetic. */
class MediaController extends Controller
{
    public function show(Request $request, int $id): StreamedResponse
    {
        $asset = MediaAsset::query()->findOrFail($id);
        $path = MediaStore::variant($asset, $request->integer('w'), $request->integer('h'));

        // The file never changes (replace = new upload), so browsers and CDNs may keep it for a year.
        return Storage::disk(config('cms.media.disk'))->response($path, null, [
            'Content-Type' => $asset->mime,
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
