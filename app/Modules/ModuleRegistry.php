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
    /** @return array<string, ModuleType> keyed by type key */
    public static function all(): array
    {
        return [
            // The module type IS the record type: a module shows every record of its own type (in the page's language).
            // News: title, summary, link, date.
            'news' => new ModuleType('news', 'اخبار', 'records', icon: 'newspaper'),
            // Links: name/title = the label, url (link_mode external) = the address.
            'link' => new ModuleType('link', 'لینک‌ها', 'records', icon: 'link'),
            // Contact channels (phone, fax, address, Telegram, ...): one record per channel; add a record to add a channel.
            // name = channel key, title = label, summary = the value, icon = its icon, url (link_mode external) = tel:/mailto:/https link.
            'contact' => new ModuleType('contact', 'تماس', 'contact', icon: 'mail'),
            // One rich-text block: prints the `content` of the first record.
            'richtext' => new ModuleType('richtext', 'متن', 'richtext', defaultLimit: 1, icon: 'type'),
        ];
    }

    public static function get(string $key): ModuleType
    {
        return self::all()[$key] ?? throw new InvalidArgumentException("Unknown module type: {$key}");
    }
}
