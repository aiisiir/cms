<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit trail (design §2). Rows are only inserted, never updated.
 * `user_id` is nulled (not cascaded) when a user is deleted so the history survives.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $t) {
            $t->comment('Append-only log of sensitive operations: who, what, on which subject.');
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 80)->comment('"<subject>.<verb>", e.g. page.updated.');
            $t->string('subject_type', 30)->nullable()->comment('Morph alias (see AppServiceProvider), not a class name.');
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->json('meta')->nullable()->comment('Changed field NAMES only; never values, passwords or rich text.');
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();

            $t->index(['subject_type', 'subject_id']);
            $t->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};
