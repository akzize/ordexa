<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->string('status');
            $table->string('progress_mode');
            $table->unsignedTinyInteger('manual_progress')->nullable();
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->string('icon')->nullable();
            $table->string('color')->nullable();
            // FK to files is added once the files table exists (docs/database.md, step 3).
            $table->unsignedBigInteger('cover_file_id')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['workspace_id', 'slug']);
            // Target for child tables' composite FKs, so a child can't point into another workspace.
            $table->unique(['workspace_id', 'id']);
            $table->index(['workspace_id', 'parent_id']);

            // A parent must belong to the same workspace, enforced by the database.
            $table->foreign(['workspace_id', 'parent_id'])
                ->references(['workspace_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
        });

        Schema::create('project_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('module_key');
            $table->boolean('enabled');
            $table->json('settings');
            $table->timestamps();

            $table->unique(['project_id', 'module_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_modules');
        Schema::dropIfExists('projects');
    }
};
