<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translation_groups', function (Blueprint $t) {
            $t->id();
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('pages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('parent_id')->nullable(); // panel tree only; URLs stay flat
            $t->unsignedInteger('position')->default(0);
            $t->string('language', 8);
            $t->unsignedBigInteger('template_id')->nullable(); // FK added with templates (M2)
            $t->foreignId('translation_group_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->string('name', 160)->nullable();
            $t->string('slug', 160);
            $t->longText('content')->nullable();
            $t->string('status', 12)->default('draft');
            $t->timestamp('publish_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->foreign('parent_id')->references('id')->on('pages')->restrictOnDelete();
            $t->foreign(['site_id', 'language'])->references(['site_id', 'code'])->on('locales')->restrictOnDelete();
            $t->unique(['site_id', 'language', 'slug']);
            $t->unique(['translation_group_id', 'language']);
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
