<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pages and translation groups (design §1, §3).
 *
 * The tree (`parent_id` + `position`) exists for the panel only: public URLs are the flat
 * `/{language}/{slug}`. Deleting a page that still has children is refused (RESTRICT); move or
 * delete the children first, so a tree is never silently orphaned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translation_groups', function (Blueprint $t) {
            $t->comment('Anchor for manual hreflang: items sharing a group are each other\'s alternates.');
            $t->id();
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('pages', function (Blueprint $t) {
            $t->comment('Pages; one template each, filled with modules through module_placements.');
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('parent_id')->nullable()->comment('Panel tree only; never part of a URL.');
            $t->unsignedInteger('position')->default(0)->comment('Order among siblings, 0-based and contiguous.');
            $t->string('language', 8);
            // RESTRICT: a template in use cannot be deleted, or its pages would silently lose their layout.
            $t->foreignId('template_id')->nullable()->constrained()->restrictOnDelete();
            // Own layouts of the content and archive pages of this page's modules. Null = they use the home layout (template + placements) as it is.
            $t->foreignId('content_template_id')->nullable()->constrained('templates')->restrictOnDelete();
            $t->foreignId('archive_template_id')->nullable()->constrained('templates')->restrictOnDelete();
            $t->foreignId('translation_group_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title')->nullable()->comment('Optional. Page title for visitors; when empty the SEO title falls back to name.');
            $t->string('name', 160)->comment('Required identifier. Last fallback of the SEO title.');
            $t->string('slug', 160);
            $t->boolean('is_home')->nullable()->comment('1 = the home page of its language (served at /{lang}); NULL otherwise. Never 0: NULLs may repeat under the unique key, so a language has at most one home page.');
            $t->longText('content')->nullable()->comment('Sanitised HTML from the editor (optional).');
            $t->json('head_items')->nullable()->comment('Page-level head items (SEO): override the template\'s; see App\\Support\\TemplateHead.');
            $t->enum('status', ['draft', 'published', 'scheduled', 'archived'])->default('draft');
            $t->timestamp('publish_at')->nullable()->comment('Used by status=scheduled; cron publishing arrives in 0.0.3.');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->softDeletes()->comment('Moved to the trash at this time; purged for good (with history) after cms.trash_days.');
            $t->timestamps();

            $t->foreign('parent_id')->references('id')->on('pages')->restrictOnDelete();
            $t->foreign(['site_id', 'language'])->references(['site_id', 'code'])->on('locales')->restrictOnDelete();
            $t->unique(['site_id', 'language', 'slug']);
            $t->unique(['site_id', 'language', 'is_home']);
            $t->unique(['translation_group_id', 'language']); // one alternate per language in a group
            $t->index(['site_id', 'parent_id', 'position']);
            $t->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pages');
        Schema::dropIfExists('translation_groups');
    }
};
