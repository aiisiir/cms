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
     * A part without an entry (no modules) becomes an empty string.
     *
     * @param  array<string, string>  $renderedParts  part name => HTML
     */
    public static function fill(string $html, array $renderedParts): string
    {
        return (string) preg_replace_callback(self::PATTERN, fn (array $m): string => $renderedParts[$m[1]] ?? '', $html);
    }
}
