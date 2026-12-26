<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The site's own fonts (files in public/fonts, listed here) and which families a template / a page prints. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $t) {
            $t->json('fonts')->nullable()->after('script_hosts')->comment('[{id, family, weight, style, file}] — uploaded in the panel.');
        });
        foreach (['templates' => 'inline_events', 'pages' => 'head_items'] as $table => $after) {
            Schema::table($table, fn (Blueprint $t) => $t->json('fonts')->nullable()->after($after)->comment('Font families (of sites.fonts) this one prints as @font-face.'));
        }
    }

    public function down(): void
    {
        foreach (['sites', 'templates', 'pages'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('fonts'));
        }
    }
};
