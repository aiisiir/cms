<?php

namespace App\Support;

use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Support\Facades\Cache;

/**
 * Single allow-list sanitizer for every rich-text field. Used when saving (admin input) and
 * when rendering (public output). iframes, scripts, forms, inline event handlers and
 * javascript:/data: URLs are never allowed; embeds are a separate, single-source module.
 */
final class HtmlSanitizer
{
    /** font sizes (px) and font families the editor offers; each becomes a class (fs-<px>, ff-<name>) */
    private const SIZES = [12, 14, 18, 24, 32];

    private const FONTS = ['sans-serif' => 'sans', 'serif' => 'serif', 'monospace' => 'mono'];

    private const ALLOWED = 'p[dir|style],br,strong,b,em,i,u,s,sub,sup,span[dir|style],ul,ol,li,h2[style],h3[style],h4[style],blockquote,hr,'
        .'a[href|title|target|download],img[src|alt|title|width|height],'
        .'video[src|controls|width|height|poster|preload],audio[src|controls|preload],'
        .'table,thead,tbody,tr,th[colspan|rowspan|scope|style],td[colspan|rowspan|style]';

    private static ?HTMLPurifier $purifier = null;

    public static function clean(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        // Output is cached by content hash, so purifying on every render costs one cache read.
        return Cache::rememberForever('purify2.'.sha1($html), function () use ($html): string {
            $clean = self::purifier()->purify($html);

            // CSP forbids inline style attributes: each allowed style becomes a class (see public/content.css), the rest is dropped.
            return (string) preg_replace_callback('/\sstyle="([^"]*)"/i', fn ($m) => ($c = self::classes($m[1])) === '' ? '' : ' class="'.$c.'"', $clean);
        });
    }

    private static function classes(string $style): string
    {
        $out = [];
        foreach (explode(';', $style) as $declaration) {
            [$prop, $value] = array_pad(array_map('trim', explode(':', strtolower($declaration), 2)), 2, '');
            $class = match ($prop) {
                'text-align' => in_array($value, ['left', 'right', 'center', 'justify'], true) ? 'ta-'.$value : null,
                'color', 'background-color' => ($hex = self::hex($value)) !== null && in_array($hex, config('cms.editor_colors'), true) ? ($prop === 'color' ? 'c-' : 'bg-').$hex : null,
                'font-size' => preg_match('/^(\d+)px$/', $value, $m) && in_array((int) $m[1], self::SIZES, true) ? 'fs-'.$m[1] : null,
                'font-family' => isset(self::FONTS[$first = trim(explode(',', $value)[0], " '\"")]) ? 'ff-'.self::FONTS[$first] : null,
                default => null,
            };
            $class !== null && $out[] = $class;
        }

        return implode(' ', $out);
    }

    /** #rgb, #rrggbb or rgb(r, g, b) -> rrggbb */
    private static function hex(string $v): ?string
    {
        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $v, $m)) {
            return strlen($m[1]) === 3 ? preg_replace('/./', '$0$0', $m[1]) : $m[1];
        }

        return preg_match('/^rgb\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*\)$/', $v, $m) ? sprintf('%02x%02x%02x', min(255, $m[1]), min(255, $m[2]), min(255, $m[3])) : null;
    }

    private static function purifier(): HTMLPurifier
    {
        if (self::$purifier) {
            return self::$purifier;
        }

        $cache = storage_path('framework/purifier');
        is_dir($cache) || mkdir($cache, 0775, true);

        $config = HTMLPurifier_Config::createDefault();
        $config->set('Core.Encoding', 'UTF-8');
        $config->set('Cache.SerializerPath', $cache);
        $config->set('HTML.Allowed', self::ALLOWED);
        $config->set('CSS.AllowedProperties', ['text-align', 'color', 'background-color', 'font-size', 'font-family']);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('HTML.TargetBlank', true);          // adds rel="noopener noreferrer"
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        $config->set('URI.DisableExternalResources', true); // no hot-linked images (privacy + CSP)
        // Absolute URLs of this very site (pasted from the editor's source view) are not "external", otherwise their <img> is stripped on save.
        $config->set('URI.Host', parse_url((string) config('app.url'), PHP_URL_HOST) ?: null);
        $config->set('AutoFormat.RemoveEmpty', true);
        // An empty <video>/<audio> with a src is the point of the tag; the rest keep HTMLPurifier's defaults.
        $config->set('AutoFormat.RemoveEmpty.Predicate', ['colgroup' => ['span'], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'], 'video' => ['src'], 'audio' => ['src']]);

        // video/audio are not in HTMLPurifier's HTML 4 set; src/poster are checked like <img src> (no external hosts).
        $config->set('HTML.DefinitionID', 'cms-media');
        $config->set('HTML.DefinitionRev', 1);
        if ($def = $config->maybeGetRawHTMLDefinition()) {
            $embedded = new \HTMLPurifier_AttrDef_URI(true);
            $def->addElement('video', 'Inline', 'Flow', 'Common', ['src' => $embedded, 'poster' => $embedded, 'controls' => 'Bool#controls', 'width' => 'Length', 'height' => 'Length', 'preload' => 'Enum#none,metadata,auto']);
            $def->addElement('audio', 'Inline', 'Flow', 'Common', ['src' => $embedded, 'controls' => 'Bool#controls', 'preload' => 'Enum#none,metadata,auto']);
            $def->addAttribute('a', 'download', 'Text');
        }

        return self::$purifier = new HTMLPurifier($config);
    }
}
