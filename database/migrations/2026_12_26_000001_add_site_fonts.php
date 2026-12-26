<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The site's own fonts: files in public/fonts, listed here so every public page gets its @font-face rules automatically. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $t) {
            $t->json('fonts')->nullable()->after('script_hosts')->comment('[{id, family, weight, style, file}] — uploaded in the panel; printed as @font-face on every public page.');
        });
    }

    public function down(): void
    {
        Schema::table('sites', fn (Blueprint $t) => $t->dropColumn('fonts'));
    }
};
