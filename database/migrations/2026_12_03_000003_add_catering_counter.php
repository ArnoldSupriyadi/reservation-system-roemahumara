<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Penghitung nomor UCR, terpisah dari penghitung reservasi.
 *
 * Disisipkan di migrasi, bukan seeder: deploy hanya menjalankan migrate, dan
 * NumberSequence melempar kalau barisnya tidak ada. Alasan barisnya dibuat
 * lebih dulu, bukan saat dibutuhkan, ada di migrasi pembuat tabel counters.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('counters')->insertOrIgnore([
            'name' => 'catering',
            'value' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('counters')->where('name', 'catering')->delete();
    }
};
