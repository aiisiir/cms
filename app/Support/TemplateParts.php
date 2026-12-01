<?php

namespace App\Support;

/**
 * Template parts: `[{PART_name}]` marks where the modules of part "name" are printed.
 *
 * `name` is English only (letters, digits, underscore; must start with a letter) and is the key
 * stored in module_placements.part_key. The same name written twice prints the same modules twice
 * (the template author's call: duplicate element ids are theirs to avoid).
 */
final class TemplateParts
{
    private const PATTERN = '/\[\{PART_([A-Za-z][A-Za-z0-9_]*)\}\]/';

    /** One pass over both kinds, so printed content is never scanned again for placeholders. */
    private const FILL = '/\[\{(?:PART_([A-Za-z][A-Za-z0-9_]*)|(RECORD|ARCHIVE))\}\]/';

    /**
     * @return list<string> distinct part names in order of first appearance
     */
    public static function extract(string $html): array
    {
        preg_match_all(self::PATTERN, $html, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * Replaces every placeholder with the HTML rendered for that part.
     * A part without an entry (no modules) becomes an empty string. `[{RECORD}]` and `[{ARCHIVE}]` are where a content page
     * prints its record and an archive page its list (each empty on every other page).
     *
     * @param  array<string, string>  $renderedParts  part name => HTML
     * @param  array<string, string>  $slots  RECORD / ARCHIVE => HTML
     */
    public static function fill(string $html, array $renderedParts, array $slots = []): string
    {
        return (string) preg_replace_callback(self::FILL, fn (array $m): string => ($m[2] ?? '') !== '' ? (string) ($slots[$m[2]] ?? '') : ($renderedParts[$m[1]] ?? ''), $html);
    }
}
