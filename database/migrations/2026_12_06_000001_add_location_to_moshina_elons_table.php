<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('moshina_elons', function (Blueprint $table) {
            // Mashinani ko'rish mumkin bo'lgan joy (xarita uchun)
            $table->decimal('latitude', 10, 7)->nullable()->after('shahar');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->string('location_address')->nullable()->after('longitude');
            // true — joy shahar nomidan taxminan aniqlangan (eski e'lonlar)
            $table->boolean('location_approx')->default(false)->after('location_address');

            $table->index(['latitude', 'longitude']);
        });
    }

    public function down(): void
    {
        Schema::table('moshina_elons', function (Blueprint $table) {
            $table->dropIndex(['latitude', 'longitude']);
            $table->dropColumn(['latitude', 'longitude', 'location_address', 'location_approx']);
        });
    }
};
