<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One history table for pages, records, templates and views (decision D4): each row is a full JSON
 * snapshot, so compare = diff of two snapshots and restore = write a snapshot back as a new version.
 * Versions are written in the same transaction as the change they describe (see Revisable).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revisions', function (Blueprint $t) {
            $t->comment('Version history: full JSON snapshots of revisable content.');
            $t->id();
            $t->string('subject_type', 30)->comment('Morph alias, e.g. page, record, template, view.');
            $t->unsignedBigInteger('subject_id');
            $t->unsignedInteger('version_no')->comment('1-based, gap-free per subject.');
            $t->json('data');
            $t->string('note')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();

            // Also the safety net against two concurrent saves choosing the same version number.
            $t->unique(['subject_type', 'subject_id', 'version_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revisions');
    }
};
