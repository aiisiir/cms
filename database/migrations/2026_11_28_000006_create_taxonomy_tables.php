<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->foreignId('collection_id')->nullable()->constrained()->cascadeOnDelete(); // null = shared
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->string('language', 8);
            $t->string('title');
            $t->string('name', 100);
            $t->timestamps();

            $t->foreign('parent_id')->references('id')->on('categories')->restrictOnDelete();
            $t->foreign(['site_id', 'language'])->references(['site_id', 'code'])->on('locales')->restrictOnDelete();
            $t->index(['site_id', 'collection_id', 'parent_id', 'position']);
        });

        Schema::create('categorizables', function (Blueprint $t) {
            $t->foreignId('category_id')->constrained()->cascadeOnDelete();
            $t->string('subject_type', 30);
            $t->unsignedBigInteger('subject_id');
            $t->primary(['category_id', 'subject_type', 'subject_id']);
            $t->index(['subject_type', 'subject_id']);
        });

        Schema::create('keywords', function (Blueprint $t) {
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->string('language', 8);
            $t->string('word', 100);
            $t->foreign(['site_id', 'language'])->references(['site_id', 'code'])->on('locales')->restrictOnDelete();
            $t->unique(['site_id', 'language', 'word']);
        });

        Schema::create('keywordables', function (Blueprint $t) {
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
