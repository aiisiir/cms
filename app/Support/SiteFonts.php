<?php

namespace App\Support;

/**
 * The site's uploaded fonts as @font-face rules. A template and a page each choose the families they use (their `fonts` column); only those are printed, so a template's CSS only
 * writes `font-family: 'Vazirmatn'`. Family names are validated on upload (letters, digits, space, - and _), file names are generated,
 * so nothing from a user ends up in the CSS unchecked.
 *
 * Called by: App\Rendering\PageRenderer.  Managed by: Admin\FontController.
 */
final class SiteFonts
{
    /** extension => [CSS format name, the file's first bytes (any of)] */
    public const TYPES = [
        'woff2' => ['woff2', ['wOF2']],
        'woff' => ['woff', ['wOFF']],
        'ttf' => ['truetype', ["\x00\x01\x00\x00", 'true']],
        'otf' => ['opentype', ['OTTO']],
    ];

    public const WEIGHTS = [100, 200, 300, 400, 500, 600, 700, 800, 900];

    public const FAMILY_RULE = '/^[A-Za-z0-9][A-Za-z0-9 _-]{0,39}$/';

    /** @param list<array{family: string, weight: int, style: string, file: string}> $fonts @param list<string> $families only these families are printed */
    public static function css(array $fonts, array $families): string
    {
        $fonts = array_filter($fonts, fn ($f) => in_array($f['family'] ?? '', $families, true));

        return implode("\n", array_map(fn ($f) => sprintf(
            '@font-face{font-family:"%s";font-weight:%d;font-style:%s;font-display:swap;src:url("/fonts/%s") format("%s")}',
            $f['family'], $f['weight'], $f['style'] === 'italic' ? 'italic' : 'normal', $f['file'], self::TYPES[pathinfo($f['file'], PATHINFO_EXTENSION)][0] ?? 'woff2',
        ), array_filter($fonts, fn ($f) => preg_match(self::FAMILY_RULE, $f['family'] ?? '') === 1 && preg_match('/^[a-z0-9-]+\.(woff2|woff|ttf|otf)$/', $f['file'] ?? '') === 1)));
    }
}
