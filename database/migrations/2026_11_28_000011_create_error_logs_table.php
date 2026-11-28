<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Server error log with a public reference code (App\Support\Diag). Deliberately has no foreign keys:
 * a log row must survive whatever it describes. Readable by the super admin only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('error_logs', function (Blueprint $t) {
            $t->comment('Server-side errors. The visitor sees only `code`; the super admin finds the details by it.');
            $t->id();
            $t->string('code', 16)->unique()->comment('Reference shown on the error page, e.g. E-7KQ4M2XA.');
            $t->string('class', 255);
            $t->text('message');
            $t->string('file', 500)->nullable();
            $t->unsignedInteger('line')->nullable();
            $t->mediumText('trace')->nullable()->comment('Truncated stack trace.');
            $t->string('method', 10)->nullable();
            $t->string('path', 2048)->nullable()->comment('Path only; the query string is never stored (it may carry tokens).');
            $t->unsignedBigInteger('user_id')->nullable()->comment('Plain number, no FK: the log outlives the user.');
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->json('context')->nullable()->comment('What the caller knew, e.g. module_id and page_id of a broken view.');
            $t->timestamp('created_at')->useCurrent();

            $t->index('created_at');
            $t->index('class');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_logs');
    }
};
