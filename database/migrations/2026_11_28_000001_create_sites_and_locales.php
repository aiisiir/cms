<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Site and locale registry (design: cms-data-design.md §1).
 *
 * Every content table carries `site_id`; 0.0.2 runs one site, multi-site later needs no schema change.
 * `locales` is the single source of truth for which language codes a site may use: pages, records,
 * categories and keywords reference it with a composite foreign key (site_id, language).
 *
 * Known gap: `sites.default_language` cannot be a foreign key to `locales` (circular dependency);
 * the seeder and the settings UI keep it consistent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sites', function (Blueprint $t) {
            $t->comment('Websites served by this installation (one in 0.0.2).');
            $t->id();
            $t->string('name', 120);
            $t->string('domain', 190)->nullable()->unique()->comment('Null = not bound to a host yet.');
            $t->string('default_language', 8)->comment('Locale code used when content is created without a language.');
            $t->boolean('is_active')->default(true);
            $t->boolean('builder_css')->default(true)->comment('Page-builder (json) templates get the column-grid css automatically; off = for no template.');
            $t->string('theme_allowed', 600)->nullable()->comment('Zip of a full-HTML template: extensions that may be extracted (space separated); null = App\\Services\\ThemeZip::DEFAULT_ALLOWED.');
            $t->string('theme_blocked', 800)->nullable()->comment('Extensions refused in any part of a file name (a.php.jpg); null = ThemeZip::DEFAULT_BLOCKED. ThemeZip::FLOOR is blocked whatever is saved here.');
            $t->unsignedInteger('theme_max_zip_mb')->default(20)->comment('Largest zip upload, before extraction.');
            $t->unsignedInteger('theme_max_unzipped_mb')->default(100)->comment('Largest total size after extraction (declared and really read).');
            $t->unsignedInteger('theme_max_files')->default(500)->comment('Most entries in one zip.');
            $t->unsignedTinyInteger('theme_max_depth')->default(6)->comment('Deepest folder nesting inside a zip.');
            $t->string('theme_traversal', 6)->default('reject')->comment('A "../" or absolute path in a zip: reject = refuse the whole zip, skip = skip only that entry (always logged).');
            $t->timestamps();
        });

        Schema::create('locales', function (Blueprint $t) {
            $t->comment('Languages of a site, each with its own direction, calendar and font.');
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->string('code', 8)->comment('URL prefix and content language, e.g. fa, en.');
            $t->string('name', 80);
            $t->enum('direction', ['rtl', 'ltr'])->default('rtl');
            $t->enum('calendar', ['jalali', 'gregorian'])->default('jalali')->comment('Calendar shown on output; dates are stored Gregorian/UTC.');
            $t->string('font_token', 60)->nullable()->comment('Design-token name of the font, resolved by the CSS variables.');
            $t->boolean('is_default')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();

            // Also the parent key of the composite foreign keys (site_id, language) in other tables.
            $t->unique(['site_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locales');
        Schema::dropIfExists('sites');
    }
};
