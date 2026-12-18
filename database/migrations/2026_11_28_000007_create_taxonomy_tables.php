<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Categories (tree) and keywords, attached to any content type through polymorphic pivots (design §5).
 *
 * `subject_type` holds a morph alias ('page', 'record', ...). A polymorphic reference cannot be a
 * database foreign key, so the models detach their pivot rows when a subject is deleted (see Taxonomy).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $t) {
            $t->comment('One category tree per site; records, pages and modules use the leaves, whatever their type.');
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->string('language', 8);
            $t->string('title');
            $t->string('name', 100);
            $t->timestamps();
            $t->softDeletes()->comment('Moved to the trash at this time; purged for good after cms.trash_days. Only a category without live sub-categories or uses can be moved there.');

            // RESTRICT: a category with children cannot disappear under them. Same-site parents are
            // guaranteed by the application (IsTree::moveTo), not by the database.
            $t->foreign('parent_id')->references('id')->on('categories')->restrictOnDelete();
            $t->foreign(['site_id', 'language'])->references(['site_id', 'code'])->on('locales')->restrictOnDelete();
            $t->index(['site_id', 'parent_id', 'position']);
        });

        Schema::create('categorizables', function (Blueprint $t) {
            $t->comment('Polymorphic pivot: which categories a page/record/media item belongs to.');
            $t->foreignId('category_id')->constrained()->cascadeOnDelete();
            $t->string('subject_type', 30);
            $t->unsignedBigInteger('subject_id');
            $t->primary(['category_id', 'subject_type', 'subject_id']);
            $t->index(['subject_type', 'subject_id']);
        });

        Schema::create('keywords', function (Blueprint $t) {
            $t->comment('Normalised keywords, unique per site and language; reused across content.');
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->string('language', 8);
            $t->string('word', 100)->comment('Normalised by Keyword::normalize().');

            $t->foreign(['site_id', 'language'])->references(['site_id', 'code'])->on('locales')->restrictOnDelete();
            $t->unique(['site_id', 'language', 'word']);
        });

        Schema::create('keywordables', function (Blueprint $t) {
            $t->comment('Polymorphic pivot: keywords of a page/record/media item.');
            $t->foreignId('keyword_id')->constrained()->cascadeOnDelete();
            $t->string('subject_type', 30);
            $t->unsignedBigInteger('subject_id');
            $t->primary(['keyword_id', 'subject_type', 'subject_id']);
            $t->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('keywordables');
        Schema::dropIfExists('keywords');
        Schema::dropIfExists('categorizables');
        Schema::dropIfExists('categories');
    }
};
