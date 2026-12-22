<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->nullable()->constrained();
            $table->foreignId('project_id')->constrained();
            $table->string('revisionable_type');
            $table->unsignedBigInteger('revisionable_id');
            $table->json('data')->nullable();
            $table->timestamp('timestamp', 6);
            $table->boolean('is_ai');

            $table->index(['project_id', 'id']);
            $table->index(['project_id', 'timestamp', 'id']);
            $table->index(['revisionable_type', 'revisionable_id', 'timestamp', 'id'], 'revisions_item_history');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revisions');
    }
};
