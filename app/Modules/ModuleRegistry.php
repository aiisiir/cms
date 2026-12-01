<?php

namespace App\Modules;

use InvalidArgumentException;

/**
 * Every module type the CMS knows, in one place. Adding a type = adding one entry here (and its
 * default view file). Unknown keys fail loudly instead of rendering something unexpected.
 *
 * Used by: App\Models\Module::type(), App\Rendering\ModuleRenderer, database seeders (preset views).
 */
final class ModuleRegistry
{
    /** What a view prints: a module in a page (list), one record (content, print) or all records paged (archive). */
    public const VIEW_KINDS = ['list', 'content', 'archive', 'print'];

    /** @return list<string> */
    public static function viewTypes(): array
    {
        return array_keys(self::all());
    }

    /** Built-in markup of a non-list kind (resources/module-views/{kind}.mustache); the list default belongs to the module type. */
    public static function kindHtml(string $kind): string
    {
        return (string) file_get_contents(resource_path("module-views/{$kind}.mustache"));
    }

    /** The script of lazy archives: loads the next page when the visitor reaches the end of the list. */
    public static function lazyJs(): string
    {
        return (string) file_get_contents(resource_path('module-views/archive-lazy.js'));
    }

    /** @return array<string, ModuleType> keyed by type key */
    public static function all(): array
    {
        return [
            // A list of records from the chosen categories (news, links, FAQ, ...): title, summary, link, date.
            'records' => new ModuleType('records', 'Record list', 'records'),
            // Contact channels (phone, fax, address, Telegram, ...): one record per channel; add a record to add a channel.
            // name = channel key, title = label, summary = the value, icon = its icon, url (link_mode external) = tel:/mailto:/https link.
            'contact' => new ModuleType('contact', 'Contact info', 'contact'),
            // One rich-text block: prints the `content` of the first record.
            'richtext' => new ModuleType('richtext', 'Rich text', 'richtext', defaultLimit: 1),
        ];
    }

    public static function get(string $key): ModuleType
    {
        return self::all()[$key] ?? throw new InvalidArgumentException("Unknown module type: {$key}");
    }
}
