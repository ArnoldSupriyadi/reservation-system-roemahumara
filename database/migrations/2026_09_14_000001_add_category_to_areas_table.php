<?php

use App\Models\Area;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kategori area (Restaurant/Ballroom): kolom dan isinya dalam SATU berkas.
 *
 * Berkas BARU, bukan sunting 2026_08_10_000002_create_master_tables: migrasi yang
 * sudah tercatat tidak dijalankan ulang, jadi kolom yang ditambahkan di sana
 * tidak pernah sampai ke server — sementara test tetap hijau karena database
 * test dibangun dari nol.
 *
 * Urutannya: periksa nama → tambah kolom nullable → isi → kunci NOT NULL.
 * Nama diperiksa SEBELUM DDL apa pun: nama yang tidak dikenal menghentikan
 * migrasi tanpa meninggalkan kolom setengah jadi. Menganggapnya restoran
 * diam-diam adalah salah klasifikasi yang tidak pernah ketahuan.
 *
 * Tabel kosong (pemasangan baru, database test) melewati pemeriksaan dan
 * pengisian; MasterSeeder yang mengisi.
 *
 * Daftar KATEGORI harus sejalan dengan MasterSeeder::KATEGORI —
 * AreaCategoryTest::test_the_migration_and_the_seeder_agree menjaganya.
 */
return new class extends Migration
{
    public const KATEGORI = [
        'VIP 1' => 'restaurant',
        'VIP 2' => 'restaurant',
        'FOYE' => 'restaurant',
        'INDOOR' => 'restaurant',
        'SOFA' => 'restaurant',
        'KORIDOR' => 'restaurant',
        'OUTDOOR' => 'restaurant',
        'BALLROOM 1' => 'ballroom',
        'BALLROOM 2' => 'ballroom',
        'GRAND BALLROOM' => 'ballroom',
    ];

    public function up(): void
    {
        $adaIsi = DB::table('areas')->exists();

        if ($adaIsi) {
            $this->periksaNama();
        }

        Schema::table('areas', function (Blueprint $table) {
            $table->string('category', 20)->nullable()->after('name');
        });

        if ($adaIsi) {
            $this->isiKategori();
        }

        // DB::statement, bukan ->change(): tidak bergantung pada doctrine/dbal,
        // dan jelas apa yang dijalankan di MySQL 5.7.
        DB::statement('ALTER TABLE areas MODIFY category VARCHAR(20) NOT NULL');
    }

    public function down(): void
    {
        Schema::table('areas', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }

    public function periksaNama(): void
    {
        $tidakDikenal = DB::table('areas')
            ->whereNotIn('name', array_keys(self::KATEGORI))
            ->orderBy('id')
            ->pluck('name')
            ->all();

        if ($tidakDikenal !== []) {
            throw new \RuntimeException(
                'Migrasi kategori area berhenti tanpa mengubah apa pun. Area berikut tidak '
                .'dikenal: '.implode(', ', $tidakDikenal).'. Tambahkan namanya ke KATEGORI di '
                .'migrasi ini dan ke MasterSeeder::KATEGORI, lalu jalankan lagi.'
            );
        }
    }

    /** save() per baris, bukan update() massal (aturan #2). */
    public function isiKategori(): void
    {
        foreach (Area::query()->whereIn('name', array_keys(self::KATEGORI))->get() as $area) {
            $area->category = self::KATEGORI[$area->name];
            $area->save();
        }
    }
};
