<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sites', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('domain', 190)->nullable()->unique();
            $t->string('default_language', 8);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('locales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->string('code', 8);
            $t->string('name', 80);
            $t->string('direction', 3)->default('rtl'); // rtl | ltr
            $t->string('calendar', 10)->default('jalali'); // jalali | gregorian
            $t->string('font_token', 60)->nullable();
            $t->boolean('is_default')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['site_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locales');
        Schema::dropIfExists('sites');
    }
};
