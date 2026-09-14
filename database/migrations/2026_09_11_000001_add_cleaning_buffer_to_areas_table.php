<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lama jeda bersih-bersih yang wajib dihormati sebuah area, dalam menit.
 *
 * NULL berarti area itu tidak tunduk aturan jeda sama sekali — berbeda dari 0,
 * yang berarti "sudah dipikirkan, jedanya memang tidak ada". Keduanya
 * berperilaku sama di pengecek; bedanya ada saat orang membaca datanya.
 *
 * Sengaja TIDAK ada CHECK constraint. Ini aturan bisnis, dan lama jeda venue
 * lebih mungkin berubah daripada struktur tabelnya — bandingkan `area_id` yang
 * NOT NULL di aturan #12, yang memang bentuk data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('areas', function (Blueprint $table) {
            $table->unsignedSmallInteger('cleaning_buffer_minutes')
                ->nullable()
                ->after('photo_path');
        });
    }

    public function down(): void
    {
        Schema::table('areas', function (Blueprint $table) {
            $table->dropColumn('cleaning_buffer_minutes');
        });
    }
};
