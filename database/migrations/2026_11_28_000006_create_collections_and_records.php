<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Collections and records (design §5, decision D1).
 *
 * Records belong to a named collection; modules display a collection. A collection that still has
 * records cannot be deleted (RESTRICT). Dates are stored Gregorian/UTC; the Jalali form is derived.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collections', function (Blueprint $t) {
            $t->comment('Named lists of records, e.g. News or Footer links. Shared by any number of modules.');
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->string('type_key', 60)->comment('Kind of data the records hold, e.g. news, link, contact (free text; modules of ANY type may show any kind).');
            $t->string('title');
            $t->string('name', 100);
            $t->foreignId('detail_view_id')->nullable()->constrained('views')->nullOnDelete()->comment('View (type record_page) that arranges a record of this collection on its content page; null = the built-in one.');
            $t->timestamps();

            $t->unique(['site_id', 'name']);
        });

        Schema::create('records', function (Blueprint $t) {
            $t->comment('Content items of any collection; one naming convention for all (title, name, summary, content, url, icon, date).');
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->foreignId('collection_id')->constrained()->restrictOnDelete();
            $t->string('language', 8)->comment('A record shows only on pages of the same language.');
            $t->foreignId('translation_group_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title')->nullable()->comment('Optional display title; a view may hide or replace it.');
            $t->string('name', 160)->comment('Required identifier shown in the panel. NOT unique: two records may share a name.');
            $t->string('slug', 160)->comment('Content-page URL part; unique per site and language, made from the title (else the name) on create; a taken one gets -id.');
            $t->text('summary')->nullable();
            $t->longText('content')->nullable()->comment('Sanitised editor HTML (optional); rendered with {{{content}}}.');
            $t->string('url', 2048)->nullable()->comment('External source (e.g. the original news article); optional.');
            $t->enum('link_mode', ['detail', 'external'])->default('detail')->comment('Where a click on the record leads: its own content page, or the external source in url.');
            $t->string('icon', 120)->nullable();
            $t->dateTime('record_date')->useCurrent()->comment('Gregorian/UTC; shown only when the module enables dates.');
            $t->string('record_date_jalali', 10)->comment('The same day as record_date in the Jalali calendar (YYYY/MM/DD, display timezone); kept by Record.');
            $t->enum('status', ['draft', 'published', 'scheduled', 'archived'])->default('draft');
            $t->timestamp('publish_at')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->json('head_items')->nullable()->comment('Record-level head items (SEO) for its own page; override the page\'s and the template\'s; see App\\Support\\TemplateHead.');
            $t->json('extra')->nullable()->comment('Type-specific fields until custom fields exist (0.0.4+).');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->softDeletes()->comment('Moved to the trash at this time; purged for good (with history) after cms.trash_days.');
            $t->timestamps();

            $t->foreign(['site_id', 'language'])->references(['site_id', 'code'])->on('locales')->restrictOnDelete();
            $t->unique(['site_id', 'language', 'slug']);
            $t->unique(['translation_group_id', 'language']);
            // Serves the module query: one collection, one language, published, newest first.
            $t->index(['collection_id', 'language', 'status', 'record_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('records');
        Schema::dropIfExists('collections');
    }
};
