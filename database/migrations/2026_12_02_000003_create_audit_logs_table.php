<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            // SET NULL rather than RESTRICT: the audit trail must outlive deleted users and workspaces.
            $table->foreignId('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event');
            $table->string('target_kind')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('metadata');
            $table->dateTime('occurred_at');

            $table->index(['workspace_id', 'occurred_at']);
            $table->index(['actor_id', 'occurred_at']);
            $table->index(['event', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
