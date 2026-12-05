<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Telegram support bot suhbatlari.
 *
 * support_chats       — bot bilan yozishgan har bir Telegram foydalanuvchi (bitta qator = bitta suhbat)
 * support_messages    — suhbatdagi barcha xabarlar (kiruvchi va chiquvchi)
 * support_reply_links — admin Telegram chatidagi xabar -> qaysi suhbatga tegishli (reply orqali javob berish uchun)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_chats', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('telegram_chat_id')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('username')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('language_code', 10)->nullable();
            $table->string('status', 20)->default('open');
            $table->boolean('is_blocked')->default(false);
            $table->unsignedInteger('unread_count')->default(0);
            $table->string('last_message_preview')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'last_message_at']);
            $table->index('last_message_at');
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_chat_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 3); // in | out
            $table->string('type', 20)->default('text');
            $table->text('text')->nullable();
            $table->string('file_id')->nullable();
            $table->string('file_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->bigInteger('telegram_message_id')->nullable();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 20)->default('telegram'); // telegram | panel
            $table->timestamps();

            $table->index(['support_chat_id', 'id']);
        });

        Schema::create('support_reply_links', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('admin_chat_id');
            $table->bigInteger('admin_message_id');
            $table->string('target_type', 20); // support_chat | conversation
            $table->unsignedBigInteger('target_id');
            $table->timestamp('created_at')->nullable();

            $table->unique(['admin_chat_id', 'admin_message_id']);
            $table->index(['target_type', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_reply_links');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_chats');
    }
};
