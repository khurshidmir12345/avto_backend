<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Soddalashtirilgan e'lon formasi yoqilg'i va uzatish qutisini so'ramaydi
 * (foydalanuvchi xohlasa izohda yozadi) — ustunlar bo'sh bo'lishi mumkin.
 */
return new class extends Migration
{
    private const FUEL = ['benzin', 'benzin+metan', 'benzin+propan', 'dizel', 'salarka', 'eloktor', 'gibrid'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        $fuel = "'" . implode("','", self::FUEL) . "'";
        DB::statement("ALTER TABLE moshina_elons MODIFY COLUMN yoqilgi_turi ENUM({$fuel}) NULL");
        DB::statement("ALTER TABLE moshina_elons MODIFY COLUMN uzatish_qutisi ENUM('mexanika','avtomat') NULL DEFAULT NULL");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        DB::table('moshina_elons')->whereNull('yoqilgi_turi')->update(['yoqilgi_turi' => 'benzin']);
        DB::table('moshina_elons')->whereNull('uzatish_qutisi')->update(['uzatish_qutisi' => 'mexanika']);
        $fuel = "'" . implode("','", self::FUEL) . "'";
        DB::statement("ALTER TABLE moshina_elons MODIFY COLUMN yoqilgi_turi ENUM({$fuel}) NOT NULL");
        DB::statement("ALTER TABLE moshina_elons MODIFY COLUMN uzatish_qutisi ENUM('mexanika','avtomat') NOT NULL DEFAULT 'mexanika'");
    }
};
