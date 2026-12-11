<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Media library (M3). One row per uploaded file; files themselves live on the private media disk.
 * Attachments link a file to any content item (record, page, ...) in a chosen order; the same file may
 * be attached to many items. A file that is still attached cannot be deleted (RESTRICT); deleting an item removes
 * its attachments through the HasMedia trait (polymorphic rows have no foreign key).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $t) {
            $t->comment('Uploaded files (images, documents, video, audio). Content never changes after upload; replace = upload anew.');
            $t->id();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->string('language', 8)->comment('Language of the texts below (title, alt, summary).');
            $t->enum('kind', ['image', 'file', 'video', 'audio'])->comment('Derived from the REAL mime type, never from the client.');
            $t->string('path', 255)->comment('Generated path on the media disk; the client file name is never used.');
            $t->string('original_name', 255)->comment('Client file name, for display only.');
            $t->string('mime', 100)->comment('Detected from the file content.');
            $t->unsignedBigInteger('size')->comment('Bytes.');
            $t->unsignedInteger('width')->nullable();
            $t->unsignedInteger('height')->nullable();
            $t->unsignedInteger('duration')->nullable()->comment('Seconds, for audio/video; filled by the panel (no media probe on the server).');
            $t->string('title')->nullable();
            $t->string('name', 160)->comment('Required internal name (the stored file name is random). Title is optional.');
            $t->string('alt')->nullable()->comment('Alternative text of images (accessibility, SEO).');
            $t->text('summary')->nullable()->comment('Description.');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->softDeletes()->comment('In the trash since; purged for good (file included) after cms.trash_days. Only unattached files can be trashed.');
            $t->timestamps();

            $t->foreign(['site_id', 'language'])->references(['site_id', 'code'])->on('locales')->restrictOnDelete();
            $t->index(['site_id', 'kind', 'created_at']);
        });

        Schema::create('media_attachments', function (Blueprint $t) {
            $t->comment('Which files are attached to which content item, and in what order.');
            $t->id();
            // RESTRICT: a file that is still attached cannot vanish under its content (MediaAsset::deleteEverywhere detaches first, on purpose).
            $t->foreignId('media_id')->constrained('media_assets')->restrictOnDelete();
            $t->string('subject_type', 30)->comment('Morph alias, e.g. record or page.');
            $t->unsignedBigInteger('subject_id');
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_featured')->default(false)->comment('The featured image of the item; at most one per item (kept by HasMedia).');
            $t->boolean('is_visible')->default(true)->comment('Switched off = kept on the item but not given to views (ModuleData sends only visible files).');

            $t->unique(['subject_type', 'subject_id', 'media_id']);
            $t->index(['subject_type', 'subject_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_attachments');
        Schema::dropIfExists('media_assets');
    }
};
