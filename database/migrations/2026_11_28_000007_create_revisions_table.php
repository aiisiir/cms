<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revisions', function (Blueprint $t) {
            $t->id();
            $t->string('subject_type', 30);
            $t->unsignedBigInteger('subject_id');
            $t->unsignedInteger('version_no');
            $t->json('data');
            $t->string('note')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['subject_type', 'subject_id', 'version_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revisions');
    }
};
