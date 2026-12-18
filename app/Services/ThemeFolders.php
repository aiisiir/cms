<?php

namespace App\Services;

use App\Models\{ModuleView, Page, Site, Template};
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The folders under public/theme, one per full-HTML template name: what a template's zip is extracted into.
 * Several templates may share one folder. A folder is deleted only when nothing refers to it any more, either by
 * `templates.theme_name` or by its address ("theme/name/") written in another template, view or page.
 *
 * Trash life of a folder: deleting a template that is the folder's last user renames the folder (and the template's theme_name) to
 * "name--orphan" (then "name--orphan-2"...); the double dash cannot be typed in a name, so it never collides. Restoring gives
 * the old name back when it is free, else the orphan name stays and the admin fixes it. Purging the template deletes the folder.
 *
 * Used by: Template (trash events), TemplateAdminController, ThemeFolderController (the list screen).
 */
final class ThemeFolders
{
    /** a-z, 0-9, single "-" or "_" between parts: no "--" (the orphan marker), no dots, no slashes. */
    public const NAME_RULE = '/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/';

    public const MAX_NAME = 50;

    private const ORPHAN = '/^(.+)--orphan(?:-\d+)?$/';

    public static function root(): string
    {
        return public_path('theme');
    }

    /** The folder of a name, which must be a valid (or orphan) name: nothing else ever reaches the file system. */
    public static function path(string $name): string
    {
        $base = preg_match(self::ORPHAN, $name, $m) ? $m[1] : $name;
        if (preg_match(self::NAME_RULE, $base) !== 1 || strlen($name) > 80) {
            throw new InvalidArgumentException('Invalid theme folder name.');
        }

        return self::root().'/'.$name;
    }

    public static function isOrphan(string $name): bool
    {
        return preg_match(self::ORPHAN, $name) === 1;
    }

    public static function exists(string $name): bool
    {
        return is_dir(self::path($name));
    }

    /** The zip extractor with this site's rules; every refusal and skipped entry goes to the log. */
    public static function extractor(): ThemeZip
    {
        $site = Site::query()->find(Site::defaultId());

        return new ThemeZip($site?->themeRules() ?? [], storage_path('app/theme-tmp'), function (string $level, string $message, array $context): void {
            Log::log($level, '[theme-zip] '.$message, $context + ['user' => auth()->id(), 'ip' => request()?->ip()]);
        });
    }

    /** Another LIVE template (not this one) that uses the same folder name. */
    public static function takenBy(string $name, ?int $exceptId = null): ?Template
    {
        return Template::query()->where('theme_name', $name)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->first();
    }

    /** Is the folder still needed by anything other than this template? */
    public function usedElsewhere(string $name, ?int $exceptTemplateId): bool
    {
        return self::takenBy($name, $exceptTemplateId) !== null || $this->written($name, $exceptTemplateId);
    }

    /** "theme/name/" written in the code of another template, in a view, or in a page's content. */
    private function written(string $name, ?int $exceptTemplateId): bool
    {
        $like = '%theme/'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $name).'/%';
        $match = function ($query, array $columns) use ($like) {
            foreach ($columns as $i => $column) {
                $query->{$i === 0 ? 'whereRaw' : 'orWhereRaw'}("{$column} like ? escape '!'", [$like]);
            }

            return $query;
        };

        return Template::query()->when($exceptTemplateId, fn ($q) => $q->whereKeyNot($exceptTemplateId))->where(fn ($q) => $match($q, ['html', 'css', 'js']))->exists()
            || ModuleView::query()->where(fn ($q) => $match($q, ['html', 'css', 'js']))->exists()
            || Page::query()->where(fn ($q) => $match($q, ['content']))->exists();
    }

    /** Template moved to the trash: its folder, if nobody else needs it, becomes "name--orphan". */
    public function orphan(Template $template): void
    {
        $name = $template->theme_name;
        if (! $name || self::isOrphan($name) || $this->usedElsewhere($name, $template->id)) {
            return;
        }
        $to = $this->freeOrphanName($name);
        if (self::exists($name) && ! @rename(self::path($name), self::path($to))) {
            Log::warning('[theme-zip] folder could not be renamed to orphan', ['from' => $name, 'to' => $to]);

            return;
        }
        $this->setName($template, $to);
    }

    /** Template restored: the original name comes back when it is free (no template, no folder), else the orphan name stays. */
    public function unorphan(Template $template): void
    {
        $name = $template->theme_name;
        if (! $name || ! preg_match(self::ORPHAN, $name, $m) || self::takenBy($m[1], $template->id) || self::exists($m[1])) {
            return;
        }
        if (self::exists($name) && ! @rename(self::path($name), self::path($m[1]))) {
            Log::warning('[theme-zip] folder could not be renamed back', ['from' => $name, 'to' => $m[1]]);

            return;
        }
        $this->setName($template, $m[1]);
    }

    /** Template deleted for good: its folder goes too, unless something else still refers to it. */
    public function purge(Template $template): void
    {
        $name = $template->theme_name;
        if (! $name || Template::withTrashed()->where('theme_name', $name)->whereKeyNot($template->id)->exists() || $this->written($name, $template->id)) {
            return;
        }
        $this->extractor()->remove(self::path($name));
        Log::info('[theme-zip] folder deleted with its template', ['folder' => $name, 'template' => $template->id]);
    }

    /** The template now points at $new. Its folder moves along when nothing else needs the old one and the new name is free. */
    public function move(Template $template, string $old, string $new): bool
    {
        if ($old === $new || ! self::exists($old) || self::exists($new) || $this->usedElsewhere($old, $template->id)) {
            return false;
        }
        if (! @rename(self::path($old), self::path($new))) {
            Log::warning('[theme-zip] folder could not be renamed', ['from' => $old, 'to' => $new]);

            return false;
        }

        return true;
    }

    private function freeOrphanName(string $name): string
    {
        $to = $name.'--orphan';
        for ($n = 2; self::exists($to) || Template::withTrashed()->where('theme_name', $to)->exists(); $n++) {
            $to = $name.'--orphan-'.$n;
        }

        return $to;
    }

    /** Written straight to the row: a trash move is not a new version of the template. */
    private function setName(Template $template, string $name): void
    {
        Template::withTrashed()->whereKey($template->id)->toBase()->update(['theme_name' => $name]);
        $template->setRawAttributes(['theme_name' => $name] + $template->getAttributes(), true);
    }

    /**
     * Every folder on disk and every name a template points at, for the list screen.
     *
     * @return list<array{name: string, exists: bool, files: int, bytes: int, templates: list<array{id: int, title: string, trashed: bool}>, pages: list<array{id: int, title: string}>, status: string}>
     */
    public function listing(): array
    {
        $rows = [];
        foreach (glob(self::root().'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $rows[basename($dir)] = ['name' => basename($dir), 'exists' => true] + $this->size($dir) + ['templates' => [], 'pages' => []];
        }
        foreach (Template::withTrashed()->whereNotNull('theme_name')->with('pages:id,template_id,title,name')->orderBy('title')->get() as $t) {
            $row = &$rows[$t->theme_name];
            $row ??= ['name' => $t->theme_name, 'exists' => false, 'files' => 0, 'bytes' => 0, 'templates' => [], 'pages' => []];
            $row['templates'][] = ['id' => $t->id, 'title' => $t->title, 'trashed' => $t->trashed()];
            foreach ($t->pages as $p) {
                $row['pages'][] = ['id' => $p->id, 'title' => $p->title ?: $p->name];
            }
            unset($row);
        }
        ksort($rows);

        return array_values(array_map(function (array $row): array {
            $row['status'] = match (true) {
                ! $row['exists'] => 'missing',
                $row['templates'] === [] => self::isOrphan($row['name']) ? 'orphan' : 'unused',
                collect($row['templates'])->every(fn ($t) => $t['trashed']) => 'orphan',
                default => 'used',
            };

            return $row;
        }, $rows));
    }

    /** @return array{files: int, bytes: int} */
    private function size(string $dir): array
    {
        $files = $bytes = 0;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)) as $f) {
            $f->isFile() && ++$files && $bytes += $f->getSize();
        }

        return ['files' => $files, 'bytes' => $bytes];
    }
}
