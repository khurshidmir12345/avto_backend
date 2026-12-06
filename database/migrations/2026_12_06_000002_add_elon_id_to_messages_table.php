<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            // Xabar qaysi e'lon haqida yozilgani (e'londan chatga o'tilganda)
            $table->foreignId('elon_id')->nullable()->after('sender_id')
                ->constrained('moshina_elons')->nullOnDelete();
        });

        Schema::table('messages', function (Blueprint $table) {
            // O'qilmaganlar sonini tez hisoblash uchun
            $table->index(['conversation_id', 'sender_id', 'read_at'], 'messages_conv_sender_read_idx');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('messages_conv_sender_read_idx');
            $table->dropConstrainedForeignId('elon_id');
        });
    }
};
