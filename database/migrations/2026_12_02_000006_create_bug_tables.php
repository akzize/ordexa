<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bug tracking (M05): bug_details is a one-to-one extension of a `bug` work item,
 * and item_links relates work items within one project (bug -> related tasks).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bug_details', function (Blueprint $table) {
            $table->id();
            // Part of its work item, so it goes with it when the item is purged.
            $table->foreignId('work_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('severity'); // critical | major | minor | trivial
            $table->text('steps')->nullable();
            $table->text('expected')->nullable();
            $table->text('actual')->nullable();
            $table->string('affected_version', 100)->nullable();
            $table->string('environment')->nullable();
            $table->text('resolution')->nullable();
            // Set when the bug enters a Done status, cleared when it is reopened (PRD §9).
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $table->index('resolved_at');
        });

        Schema::create('item_links', function (Blueprint $table) {
            $table->id();
            // Both ends reference work_items(project_id, id), so the database rejects
            // a link to an item of another project or tenant.
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('target_id');
            $table->string('kind'); // relates
            $table->timestamps();

            $table->unique(['source_id', 'target_id', 'kind']);
            $table->index(['project_id', 'target_id']);

            $table->foreign(['project_id', 'source_id'])->references(['project_id', 'id'])->on('work_items')->cascadeOnDelete();
            $table->foreign(['project_id', 'target_id'])->references(['project_id', 'id'])->on('work_items')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_links');
        Schema::dropIfExists('bug_details');
    }
};
