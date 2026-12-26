<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A website served by this installation (one in 0.0.2). `defaultId()` resolves the active site for new content. */
class Site extends Model
{
    protected $fillable = ['name', 'domain', 'default_language', 'is_active', 'builder_css', 'theme_allowed', 'theme_blocked', 'theme_max_zip_mb', 'theme_max_unzipped_mb', 'theme_max_files', 'theme_max_depth', 'theme_traversal', 'script_hosts'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'builder_css' => 'boolean', 'fonts' => 'array'];
    }

    /** One host of the script allow-list: cdn.example.com or *.example.com (no scheme, port or path; at least one dot). */
    public const HOST_RULE = '/^(\*\.)?[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/';

    /** @return list<string> the external hosts public pages may load scripts from (empty = same origin only) */
    public function scriptHosts(): array
    {
        return array_values(array_filter(preg_split('/\s+/', trim((string) $this->script_hosts)) ?: [], fn ($h) => preg_match(self::HOST_RULE, $h) === 1));
    }

    /** @return list<string> the family names of the uploaded fonts (what a template or a page may choose) */
    public function fontFamilies(): array
    {
        return array_values(array_unique(array_column($this->fonts ?? [], 'family')));
    }

    /** The zip-extraction rules saved in the site settings, in the shape App\Services\ThemeZip takes. */
    public function themeRules(): array
    {
        $bytes = fn (?int $mb) => $mb === null ? null : $mb * 1048576;

        return array_filter([ // a null (a site object built in memory, columns not loaded) falls back to the ThemeZip default
            'allowed' => $this->theme_allowed,
            'blocked' => $this->theme_blocked,
            'max_zip' => $bytes($this->theme_max_zip_mb),
            'max_unzipped' => $bytes($this->theme_max_unzipped_mb),
            'max_files' => $this->theme_max_files,
            'max_depth' => $this->theme_max_depth,
            'traversal' => $this->theme_traversal,
        ], fn ($v) => $v !== null);
    }

    /** 0.0.2 runs a single site; multi-site later only needs to pass site_id explicitly. */
    public static function defaultId(): int
    {
        return (int) static::query()->where('is_active', true)->orderBy('id')->value('id');
    }
}
