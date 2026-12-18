<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Templates (page layouts) and views (how a module prints its data) (design §3, decision D4).
 *
 * Both hold code written by the super admin only. Their history lives in `revisions`
 * (subject_type 'template' / 'view'), so these tables always hold just the CURRENT version.
 * Created before `pages` because pages.template_id references templates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('templates', function (Blueprint $t) {
            $t->comment('Page layouts: free markup with [{PART_name}] placeholders, plus head items/css/js.');
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->string('name', 100);
            $t->string('theme_name', 80)->nullable()->index()->comment('Mode document: folder under public/theme holding this template\'s images, css, js, fonts (a-z 0-9 - _). "x--orphan" = its template is in the trash. Templates may share a folder.');
            $t->string('mode', 10)->default('body')->comment('body = html is the page body and the CMS wraps it in <html>; document = html is the whole page (needs </head> and </body>); json = body markup generated from the page-builder JSON (layout), not edited by hand.');
            $t->longText('html')->comment('Body markup (mode body) or the complete document (mode document); [{PART_name}] marks where a part\'s modules render.');
            $t->json('layout')->nullable()->comment('Page-builder JSON {"rows":[{"columns":[..]}]}: when set, html is generated from it on save; see App\\Support\\TemplateLayout.');
            $t->boolean('layout_css')->default(true)->comment('Mode json: print the column-grid css (App\\Support\\TemplateLayout::CSS) with the template css; also needs sites.builder_css.');
            $t->json('head_items')->nullable()->comment('Structured <head> items: [{"tag":"meta","attrs":{..}},{"tag":"link",..},{"tag":"script",..},{"tag":"title","text":".."}]; see App\\Support\\TemplateHead.');
            $t->boolean('css_enabled')->default(true)->comment('Print this template\'s internal css.');
            $t->boolean('js_enabled')->default(true)->comment('Print this template\'s internal js.');
            $t->longText('css')->nullable()->comment('Internal stylesheet, printed in <head> with the CSP nonce.');
            $t->longText('js')->nullable()->comment('Internal script, printed before </body> with the CSP nonce.');
            $t->json('parts')->comment('PART names found in html; derived on every save (Template::booted).');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('views', function (Blueprint $t) {
            $t->comment('Module views: Mustache html + css + js. Presets ship with the CMS and can be duplicated.');
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->string('name', 100);
            $t->string('module_type', 60)->nullable()->comment('Module Registry key this view is made for; null = any module.');
            $t->boolean('is_preset')->default(false);
            $t->longText('html')->comment('Mustache markup; see the data convention in cms-next-requirements.md.');
            $t->longText('css')->nullable();
            $t->longText('js')->nullable();
            $t->json('settings_schema')->nullable()->comment('Module settings this view understands (drives the settings form).');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes()->comment('Moved to the trash at this time; purged for good after cms.trash_days. The name stays taken while it is there (unique key).');

            $t->unique(['site_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('views');
        Schema::dropIfExists('templates');
    }
};
