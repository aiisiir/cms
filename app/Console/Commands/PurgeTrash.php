<?php

namespace App\Console\Commands;

use App\Models\{Category, MediaAsset, Module, ModuleView, Page, Record, Template};
use App\Support\Diag;
use Illuminate\Console\Command;

/**
 * Deletes for good (with history, categories, keywords, attachments) whatever has been in the trash longer than
 * config cms.trash_days. Scheduled daily in routes/console.php; the host must run `php artisan schedule:run`
 * every minute (see docs/deployment-checklist.md).
 * An item that cannot be purged yet (e.g. a trashed page whose trashed sub-pages are younger) is skipped and
 * retried the next day; the reason goes to the error log.
 */
class PurgeTrash extends Command
{
    protected $signature = 'cms:purge-trash';

    protected $description = 'Permanently delete items that stayed in the trash longer than the retention period';

    public function handle(): int
    {
        $cutoff = now()->subDays(config('cms.trash_days'));
        $purged = 0;

        // Newest-first so children go before their parents (pages, categories); views after modules, templates after pages.
        foreach ([Record::class, MediaAsset::class, Module::class, Page::class, Template::class, ModuleView::class, Category::class] as $model) {
            $model::onlyTrashed()->where('deleted_at', '<', $cutoff)->orderByDesc('id')->each(function ($item) use (&$purged): void {
                try {
                    $item->forceDelete();
                    $purged++;
                } catch (\Throwable $e) {
                    Diag::report($e, ['purge' => $item::class, 'id' => $item->id]);
                }
            });
        }
        // Bundles are named by content hash, so an edited css/js leaves its old file behind; a live one is simply rewritten on the next render.
        foreach (glob(storage_path('app/bundles/*')) ?: [] as $file) {
            filemtime($file) < now()->subDays(90)->timestamp && unlink($file);
        }
        $this->info("Purged {$purged} item(s).");

        return self::SUCCESS;
    }
}
