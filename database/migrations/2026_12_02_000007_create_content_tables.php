<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Block editor (M06): editor documents (contents), private uploads (files) and
 * the files each document references (attachments). Expand-only: new tables and
 * nullable columns, so the previous release keeps working against this schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->json('blocks'); // validated BlockNote JSON (App\Modules\Content\BlockDocument)
            $table->longText('plain_text'); // extracted for search (M14)
            $table->unsignedInteger('schema_version');
            // Optimistic concurrency: a save must name the revision it started from.
            $table->unsignedInteger('revision');
            $table->timestamps();

            $table->index(['workspace_id', 'project_id']);

            if (Schema::getConnection()->getDriverName() === 'mysql') {
                $table->fullText('plain_text');
            }
        });

        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('uploader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk');
            $table->string('path')->unique();
            $table->string('original_name');
            $table->string('mime');
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->timestamps();

            $table->index(['workspace_id', 'project_id']);
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_id')->constrained()->cascadeOnDelete();

            $table->unique(['file_id', 'content_id']);
            $table->index('content_id');
        });

        // The description column was reserved in M02; it now references contents.
        Schema::table('work_items', function (Blueprint $table) {
            $table->foreign('content_id')->references('id')->on('contents')->restrictOnDelete();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('notes_content_id')->nullable()->after('color')->constrained('contents')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('notes_content_id');
        });

        Schema::table('work_items', function (Blueprint $table) {
            $table->dropForeign(['content_id']);
        });

        Schema::dropIfExists('attachments');
        Schema::dropIfExists('files');
        Schema::dropIfExists('contents');
    }
};
