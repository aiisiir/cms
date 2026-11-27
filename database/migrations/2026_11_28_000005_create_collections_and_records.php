<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->string('type_key', 60);
            $t->string('title');
            $t->string('name', 100);
            $t->timestamps();
            $t->unique(['site_id', 'name']);
        });

        Schema::create('records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->foreignId('collection_id')->constrained()->restrictOnDelete();
            $t->string('language', 8);
            $t->foreignId('translation_group_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->string('name', 160)->nullable();
            $t->text('summary')->nullable();
            $t->longText('content')->nullable();
            $t->string('url', 2048)->nullable();
            $t->string('icon', 120)->nullable();
            $t->unsignedBigInteger('media_id')->nullable(); // FK added with media_assets (M3)
            $t->dateTime('record_date')->useCurrent(); // stored Gregorian; Jalali is derived on output
            $t->string('status', 12)->default('draft');
            $t->timestamp('publish_at')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->json('extra')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->foreign(['site_id', 'language'])->references(['site_id', 'code'])->on('locales')->restrictOnDelete();
            $t->unique(['collection_id', 'language', 'name']);
            $t->unique(['translation_group_id', 'language']);
            $t->index(['collection_id', 'language', 'status', 'record_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('records');
        Schema::dropIfExists('collections');
    }
};
