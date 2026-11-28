<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();

            $table->foreignId('chat_id')->constrained()->onDelete('cascade');
            $table->foreignId('sender_id')->constrained('users')->onDelete('cascade');

            $table->text('body')->nullable();       // stored ENCRYPTED via Laravel Crypt
            $table->enum('type', ['text', 'image', 'video', 'file', 'audio', 'sticker'])->default('text');
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->string('attachment_path')->nullable();

            $table->boolean('view_once')->default(false);
            $table->timestamp('purge_after')->nullable();
            $table->json('mentions')->nullable();          // [{user_id, name}]
            $table->boolean('mention_all')->default(false); // @everyone

            $table->foreignId('sticker_id')->nullable()->constrained('stickers')->nullOnDelete();

            $table->foreignId('reply_to_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->json('update_preview')->nullable();
            $table->boolean('is_deleted')->default(false);
            $table->json('deleted_for_user_ids')->nullable();

            $table->boolean('is_edited')->default(false);
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};