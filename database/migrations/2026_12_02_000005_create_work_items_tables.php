<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statuses', function (Blueprint $table) {
            $table->id();
            // Statuses are part of their project's configuration and go with it.
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('category'); // todo | in_progress | done
            $table->string('color');
            $table->unsignedInteger('position');
            $table->timestamps();

            $table->unique(['project_id', 'name']);
            $table->unique(['project_id', 'id']);
        });

        Schema::create('work_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedBigInteger('status_id');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type'); // task | bug (bug details arrive with M05)
            $table->string('category');
            $table->string('title');
            $table->string('priority');
            $table->decimal('position', 20, 8);
            $table->dateTime('due_at')->nullable();
            $table->unsignedInteger('estimated_minutes')->nullable();
            $table->dateTime('completed_at')->nullable();
            // FKs to contents/files are added with those tables (M06).
            $table->unsignedBigInteger('content_id')->nullable();
            $table->unsignedBigInteger('cover_file_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['project_id', 'id']);
            $table->index(['project_id', 'status_id', 'position']);
            $table->index(['project_id', 'due_at']);
            $table->index(['project_id', 'parent_id']);

            // Subtasks and statuses must belong to the same project, enforced by the database.
            $table->foreign(['project_id', 'parent_id'])->references(['project_id', 'id'])->on('work_items')->restrictOnDelete();
            $table->foreign(['project_id', 'status_id'])->references(['project_id', 'id'])->on('statuses')->restrictOnDelete();
        });

        Schema::create('item_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('field');
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->dateTime('occurred_at');

            $table->index(['work_item_id', 'occurred_at']);
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            // A derived feed of workspace data, so it goes with the workspace or project.
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind');
            $table->string('source'); // manual | automatic
            $table->string('subject_kind');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('payload');
            $table->dateTime('occurred_at');

            $table->index(['workspace_id', 'occurred_at']);
            $table->index(['project_id', 'occurred_at']);
        });

        // Projects created before statuses existed get the default set.
        $now = now();

        foreach (DB::table('projects')->pluck('id') as $projectId) {
            DB::table('statuses')->insert([
                ['project_id' => $projectId, 'name' => 'To do', 'category' => 'todo', 'color' => 'slate', 'position' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['project_id' => $projectId, 'name' => 'In progress', 'category' => 'in_progress', 'color' => 'blue', 'position' => 2, 'created_at' => $now, 'updated_at' => $now],
                ['project_id' => $projectId, 'name' => 'Done', 'category' => 'done', 'color' => 'green', 'position' => 3, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
        Schema::dropIfExists('item_history');
        Schema::dropIfExists('work_items');
        Schema::dropIfExists('statuses');
    }
};
