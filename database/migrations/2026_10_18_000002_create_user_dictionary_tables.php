<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_vocabulary', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('language', 32);
            $table->string('lookup', 255);
            $table->char('lookup_hash', 64);
            $table->timestamps();
            $table->unique(['user_id', 'language', 'lookup_hash']);
            $table->index(['user_id', 'created_at', 'id']);
        });
        Schema::create('user_vocabulary_examples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_vocabulary_id')->constrained('user_vocabulary')->cascadeOnDelete();
            $table->text('text');
            $table->timestamps();
            $table->index(['user_vocabulary_id', 'id']);
        });
        Schema::create('search_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_event_id');
            $table->string('language', 32);
            $table->string('lookup', 255);
            $table->timestamp('searched_at');
            $table->timestamp('expires_at');
            $table->unique(['user_id', 'client_event_id']);
            $table->index(['user_id', 'searched_at', 'id']);
            $table->index(['expires_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_history');
        Schema::dropIfExists('user_vocabulary_examples');
        Schema::dropIfExists('user_vocabulary');
    }
};
