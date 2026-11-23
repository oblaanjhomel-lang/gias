<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 11: GIAS Assistant conversations, messages (text turns + token usage) and the
 * read-only tool calls made for each assistant reply. Pruned after gias.assistant.retention_days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 60)->nullable(); // first 60 characters of the first message
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('assistant_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role'); // user | assistant
            $table->text('content');
            $table->string('model')->nullable();
            $table->string('stop_reason')->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('cache_creation_tokens')->nullable();
            $table->unsignedInteger('cache_read_tokens')->nullable();
            $table->timestamps();

            $table->index(['assistant_conversation_id', 'id']);
            $table->index(['role', 'created_at']);
        });

        Schema::create('assistant_tool_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_message_id')->constrained()->cascadeOnDelete(); // the assistant reply
            $table->string('tool_name');
            $table->jsonb('input');
            $table->string('status'); // ok | denied | error
            $table->unsignedInteger('duration_ms');
            $table->timestamp('created_at')->nullable();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_tool_calls');
        Schema::dropIfExists('assistant_messages');
        Schema::dropIfExists('assistant_conversations');
    }
};
