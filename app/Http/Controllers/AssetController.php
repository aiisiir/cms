<?php

namespace App\Http\Controllers;

use App\Support\AssetBundle;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** GET /assets/{hash}.{css|js} : sends a bundle written by App\Support\AssetBundle. The route pattern allows only a 32-char hex name. */
class AssetController extends Controller
{
    public function show(string $hash, string $ext): BinaryFileResponse
    {
        $path = AssetBundle::path($hash, $ext);
        is_file($path) || abort(404);

        return response()->file($path, [
            'Content-Type' => $ext === 'css' ? 'text/css; charset=utf-8' : 'text/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable', // the name is the content's hash
        ]);
    }
}
