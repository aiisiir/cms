<?php

namespace App\Services;

use App\Models\MediaAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Safe upload and on-the-fly resizing.
 *
 * Safety: the type comes from the file CONTENT (finfo), never from the client's name or header; only the
 * list below is accepted (no SVG, no HTML, no scripts, no archives); the stored name is random, the
 * client name is kept as text only; size and pixel count are limited; files sit on a private disk and are
 * only ever sent by MediaController with their detected type.
 */
final class MediaStore
{
    /** real mime => [kind, extension] */
    public const TYPES = [
        'image/jpeg' => ['image', 'jpg'], 'image/png' => ['image', 'png'], 'image/webp' => ['image', 'webp'], 'image/gif' => ['image', 'gif'],
        'application/pdf' => ['file', 'pdf'], 'video/mp4' => ['video', 'mp4'], 'video/webm' => ['video', 'webm'],
        'audio/mpeg' => ['audio', 'mp3'], 'audio/ogg' => ['audio', 'ogg'], 'application/ogg' => ['audio', 'ogg'],
    ];

    /**
     * Office documents: finfo often reports them as a plain zip / OLE container, so for THESE extensions only,
     * a generic container type is accepted and the stored type becomes the proper one. Macro formats
     * (docm, xlsm, pptm) are not listed on purpose. Never accepted: svg, html, xml, srt, php, scripts.
     * shortcut: the container is not opened to check its parts; add that when untrusted users may upload.
     */
    private const OFFICE = [
        'doc' => 'application/msword', 'xls' => 'application/vnd.ms-excel', 'ppt' => 'application/vnd.ms-powerpoint',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    /** @param  array<string, mixed>  $meta  title, name, alt, summary, language, created_by */
    public static function store(UploadedFile $file, array $meta = []): MediaAsset
    {
        if (! $file->isValid()) {
            throw new InvalidArgumentException('The upload failed.');
        }
        if ($file->getSize() > config('cms.media.max_kb') * 1024) {
            throw new InvalidArgumentException('The file is larger than the allowed size.');
        }
        $mime = (string) $file->getMimeType(); // from content, not from the client
        $mime = self::officeMime($mime, strtolower($file->getClientOriginalExtension())) ?? $mime;
        [$kind, $ext] = self::TYPES[$mime] ?? self::officeType($mime) ?? throw new InvalidArgumentException("File type not allowed: {$mime}");
        $meta['name'] ??= mb_substr(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 0, 160) ?: 'file';

        $width = $height = null;
        if ($kind === 'image') {
            [$width, $height] = @getimagesize($file->getRealPath()) ?: throw new InvalidArgumentException('The image is unreadable.');
            if ($width * $height > config('cms.media.max_pixels')) {
                throw new InvalidArgumentException('The image has too many pixels.');
            }
        }

        $disk = Storage::disk(config('cms.media.disk'));
        $path = $disk->putFileAs('media/'.date('Y/m'), $file, Str::random(40).'.'.$ext);

        try {
            return DB::transaction(fn () => MediaAsset::create($meta + [
                'kind' => $kind, 'path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime' => $mime, 'size' => $file->getSize(), 'width' => $width, 'height' => $height,
            ]));
        } catch (\Throwable $e) {
            $disk->delete($path); // no orphan file when the row could not be written
            throw $e;
        }
    }

    /** The Office type for a generic container (zip / OLE) uploaded with an Office extension; null otherwise. */
    private static function officeMime(string $detected, string $extension): ?string
    {
        $generic = $detected === 'application/zip' || $detected === 'application/octet-stream' || str_starts_with($detected, 'application/CDFV2') || in_array($detected, ['application/x-ole-storage', 'application/x-cfb', 'application/vnd.ms-office'], true);

        return $generic && isset(self::OFFICE[$extension]) ? self::OFFICE[$extension] : null;
    }

    /** @return array{0: string, 1: string}|null */
    private static function officeType(string $mime): ?array
    {
        $ext = array_search($mime, self::OFFICE, true);

        return $ext === false ? null : ['file', $ext];
    }

    /**
     * Path (on the media disk) of a resized copy, made once and kept. Sizes are rounded UP to steps of 50 px
     * and capped, so a visitor cannot make the server render thousands of different copies.
     * Two sizes = "cover" (scaled to fill, centre-cropped); one = keep the ratio. No upscaling.
     * shortcut: GIFs are served as uploaded (GD would flatten the animation); rotate/crop editing comes with the panel.
     */
    public static function variant(MediaAsset $asset, int $w, int $h): string
    {
        if ($asset->kind !== 'image' || $asset->mime === 'image/gif') {
            return $asset->path;
        }
        $w = self::step($w, $asset->width);
        $h = self::step($h, $asset->height);
        if ($w === 0 && $h === 0) {
            return $asset->path;
        }

        $disk = Storage::disk(config('cms.media.disk'));
        $cache = "media-cache/{$asset->id}/{$w}x{$h}.".pathinfo($asset->path, PATHINFO_EXTENSION);
        if ($disk->exists($cache)) {
            return $cache;
        }

        $src = imagecreatefromstring($disk->get($asset->path)) ?: throw new InvalidArgumentException('The image is unreadable.');
        [$ow, $oh] = [imagesx($src), imagesy($src)];
        if ($w === 0 || $h === 0) { // keep ratio
            $w = $w ?: (int) round($h * $ow / $oh);
            $h = $h ?: (int) round($w * $oh / $ow);
            [$cx, $cy, $cw, $ch] = [0, 0, $ow, $oh];
        } else { // cover
            $scale = max($w / $ow, $h / $oh);
            [$cw, $ch] = [(int) round($w / $scale), (int) round($h / $scale)];
            [$cx, $cy] = [intdiv($ow - $cw, 2), intdiv($oh - $ch, 2)];
        }
        $dst = imagecreatetruecolor($w, $h);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, $cx, $cy, $w, $h, $cw, $ch);

        ob_start();
        match ($asset->mime) {
            'image/png' => imagepng($dst),
            'image/webp' => imagewebp($dst, null, 82),
            default => imagejpeg($dst, null, 82),
        };
        $disk->put($cache, (string) ob_get_clean());

        return $cache;
    }

    /** 0 = not requested; otherwise rounded up to 50, never above the original or the configured maximum. */
    private static function step(int $requested, int $original): int
    {
        return $requested <= 0 ? 0 : min((int) (ceil($requested / 50) * 50), $original, (int) config('cms.media.max_width'));
    }
}
