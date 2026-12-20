<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two opt-in relaxations of the public pages' Content-Security-Policy, both off by default and both confirmed in the panel:
 * a template may use inline event attributes (onclick=…), and the site may load scripts from listed external hosts (CDNs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('templates', function (Blueprint $t) {
            $t->boolean('inline_events')->default(false)->after('js_enabled')->comment('Pages of this template may use inline event attributes (onclick…): script-src-attr unsafe-inline.');
        });
        Schema::table('sites', function (Blueprint $t) {
            $t->string('script_hosts', 600)->nullable()->after('theme_traversal')->comment('Space-separated hosts (cdn.example.com, *.example.com) public pages may load scripts from. Empty = same origin only.');
        });
    }

    public function down(): void
    {
        Schema::table('templates', fn (Blueprint $t) => $t->dropColumn('inline_events'));
        Schema::table('sites', fn (Blueprint $t) => $t->dropColumn('script_hosts'));
    }
};
