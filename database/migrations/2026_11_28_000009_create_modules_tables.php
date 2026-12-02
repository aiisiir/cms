<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modules and their placements on pages (design §4, decision D2).
 *
 * A module is an independent object; `module_placements` puts it into a part of a page, so one module
 * (a footer, a menu) can appear on many pages. A placement points at a part KEY, not at a template row:
 * changing or restoring a template never deletes anything. A placement whose key is missing from the
 * page's current template is simply not rendered ("hidden") and is listed for the admin to move or delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modules', function (Blueprint $t) {
            $t->comment('Content blocks: a Module Registry type + a category source + views + settings.');
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->string('type_key', 60)->comment('Module Registry key (defined in code).');
            $t->string('title')->nullable()->comment('Heading of the block; printed only when show_title is on.');
            $t->boolean('show_title')->default(true);
            $t->json('icons')->nullable()->comment('[{"icon":"name-or-url","enabled":true}]');
            $t->boolean('is_enabled')->default(true);
            $t->boolean('show_date')->default(false)->comment('Off: records get no date object, so {{#date}} prints nothing.');
            $t->unsignedInteger('record_limit')->nullable()->comment('Null = all matching records.');
            // The records of a module come from its categories (module_categories). A deleted view makes the module
            // fall back to the built-in view of that kind.
            $t->foreignId('view_id')->nullable()->constrained('views')->nullOnDelete()->comment('List view: how the records look wherever the module is placed (home, any ordinary page).');
            $t->foreignId('content_view_id')->nullable()->constrained('views')->nullOnDelete()->comment('Content view: one record on its own page, /{lang}/{page}/{record}.');
            $t->foreignId('archive_view_id')->nullable()->constrained('views')->nullOnDelete()->comment('Archive view: all records, paged or lazy, /{lang}/{page}/archive/{module}.');
            $t->foreignId('print_view_id')->nullable()->constrained('views')->nullOnDelete()->comment('Print view: one record for printing, /{lang}/{page}/{record}/print.');
            $t->boolean('archive_enabled')->default(false)->comment('Off: the archive URL answers 404.');
            $t->enum('archive_mode', ['paged', 'lazy'])->default('paged')->comment('paged = numbered pages (?page=2); lazy = the next page loads as the visitor scrolls (falls back to paged without JS).');
            $t->unsignedSmallInteger('archive_per_page')->default(20)->comment('Records per archive page.');
            $t->json('settings')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->softDeletes()->comment('Moved to the trash at this time; purged for good after cms.trash_days. Its placements stay, hidden, so a restore puts it back in place.');
            $t->timestamps();
        });

        Schema::create('module_categories', function (Blueprint $t) {
            $t->comment('Categories a module filters its records by (leaf categories only; none chosen = the module shows no records).');
            $t->foreignId('module_id')->constrained()->cascadeOnDelete();
            $t->foreignId('category_id')->constrained()->cascadeOnDelete();
            $t->primary(['module_id', 'category_id']);
        });

        Schema::create('module_placements', function (Blueprint $t) {
            $t->comment('Which module sits in which part of which page, and in what order.');
            $t->id();
            $t->foreignId('page_id')->constrained()->cascadeOnDelete();
            $t->string('part_key', 60)->comment('Name after PART_ in the template, e.g. hero for [{PART_hero}].');
            $t->foreignId('module_id')->constrained()->cascadeOnDelete();
            $t->string('variant', 10)->default('home')->comment('Which layout of the page: home (the page itself), content or archive (the pages of its modules; used only when the page has its own template for that variant).');
            $t->unsignedInteger('position')->default(0)->comment('Order inside the part, 0-based.');

            // No unique key on (page, part, module): the same module may appear several times in one part.
            $t->index(['page_id', 'variant', 'part_key', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_placements');
        Schema::dropIfExists('module_categories');
        Schema::dropIfExists('modules');
    }
};
