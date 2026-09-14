<?php

use App\Models\Area;
use Illuminate\Database\Migrations\Migration;

/**
 * Mengisi jeda 60 menit untuk ketiga ballroom.
 *
 * Dibawa migrasi, BUKAN hanya MasterSeeder: deploy menjalankan `migrate` dan
 * tidak pernah `db:seed`, jadi perubahan master yang hanya ada di seeder tidak
 * akan pernah sampai ke server yang sudah berjalan. Pelajaran yang sama sudah
 * dibayar pada 2026_09_08_000002_samakan_nama_area_dengan_master.
 *
 * Nama yang tidak ketemu MELEMPAR, tidak dilewati. Migrasi yang diam saat tidak
 * menemukan apa-apa akan dilaporkan sukses sementara aturan jedanya tidak
 * pernah hidup — persis kegagalan senyap yang pernah mematikan pengecekan
 * bentrok ballroom (MasterSeeder::MELIPUTI, catatan 2026-08-28).
 *
 * KECUALI tabelnya kosong sama sekali. Itu pemasangan baru: `migrate` selalu
 * berjalan sebelum `db:seed` (begitu juga RefreshDatabase di test), dan
 * MasterSeeder yang mengisi jedanya sesudah ini. Melempar di sana akan
 * menggagalkan setiap pemasangan baru dan membuat seluruh suite merah.
 */
return new class extends Migration
{
    private const JEDA = [
        'BALLROOM 1' => 60,
        'BALLROOM 2' => 60,
        'GRAND BALLROOM' => 60,
    ];

    public function up(): void
    {
        if (! Area::query()->exists()) {
            return;
        }

        $hilang = [];
        $siap = [];

        foreach (self::JEDA as $nama => $menit) {
            $area = Area::where('name', $nama)->first();

            if ($area === null) {
                $hilang[] = $nama;

                continue;
            }

            $siap[] = [$area, $menit];
        }

        if ($hilang !== []) {
            throw new \RuntimeException(
                'Migrasi jeda bersih-bersih berhenti tanpa menulis apa pun. '.
                'Area berikut tidak ada di database: '.implode(', ', $hilang).'. '.
                'Samakan dulu nama areanya, baru jalankan lagi.'
            );
        }

        // save() per baris, bukan update() massal: update massal tidak memicu
        // event Eloquent, sehingga activity_log bolong tanpa error (aturan #2).
        foreach ($siap as [$area, $menit]) {
            $area->cleaning_buffer_minutes = $menit;
            $area->save();
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::JEDA) as $nama) {
            $area = Area::where('name', $nama)->first();

            if ($area === null) {
                continue;
            }

            $area->cleaning_buffer_minutes = null;
            $area->save();
        }
    }
};
