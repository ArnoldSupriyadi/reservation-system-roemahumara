<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Langkah kedua: klien wajib, nama teks dibuang. Nama klien kini satu sumber —
 * tabel clients — sehingga mengganti ejaan nama klien berlaku di semua pesanannya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('caterings', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable(false)->change();
            $table->dropColumn('client_name');
        });
    }

    public function down(): void
    {
        Schema::table('caterings', function (Blueprint $table) {
            $table->string('client_name', 150)->default('')->after('end_time');
            $table->foreignId('client_id')->nullable()->change();
        });

        DB::statement('UPDATE caterings c JOIN clients k ON k.id = c.client_id SET c.client_name = k.name');
    }
};
