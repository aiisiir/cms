<?php

namespace App\Support;

/**
 * One CSS file and one JS file per page (the views' code + the template's), written once under a name made from
 * its own content hash and served by App\Http\Controllers\AssetController with a one-year immutable cache.
 * Why a file and not inline: the browser keeps it across pages (the HTML stays small), it is same-site so the CSP
 * needs no nonce for it, and a changed text gets a new URL, so nothing stale is ever served.
 * CSS is minified here (comments and whitespace, strings untouched). shortcut: JS is NOT minified: a hand-made JS minifier can silently break code
 * (regex literals, ASI, template strings), so it waits for an approved dependency.
 */
final class AssetBundle
{
    /** URL of the bundle for this code, writing the file if it is not there yet; null when there is no code. */
    public static function url(string $code, string $ext): ?string
    {
        if (trim($code) === '') {
            return null;
        }
        $ext === 'css' && $code = self::minifyCss($code);
        $hash = substr(hash('sha256', $code), 0, 32);
        $path = self::path($hash, $ext);
        if (! is_file($path)) {
            is_dir(dirname($path)) || mkdir(dirname($path), 0775, true);
            file_put_contents($tmp = $path.'.'.bin2hex(random_bytes(4)), $code);
            rename($tmp, $path); // atomic: a reader never sees half a file
        }

        return "/assets/{$hash}.{$ext}";
    }

    /** Drops comments and extra whitespace outside quoted strings; keeps the one space that separates selectors/values. */
    private static function minifyCss(string $css): string
    {
        return trim(preg_replace_callback(
            '~("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')|/\*.*?\*/|\s*([{};,>])\s*|\s+~s',
            fn (array $m) => ($m[1] ?? '') !== '' ? $m[1] : (($m[2] ?? '') !== '' ? $m[2] : (str_starts_with($m[0], '/*') ? '' : ' ')),
            $css
        ));
    }

    public static function path(string $hash, string $ext): string
    {
        return storage_path("app/bundles/{$hash}.{$ext}");
    }
}
