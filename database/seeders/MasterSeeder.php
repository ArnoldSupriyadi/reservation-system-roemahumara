<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\EventType;
use Illuminate\Database\Seeder;
use RuntimeException;

class MasterSeeder extends Seeder
{
    /**
     * Area yang secara fisik memuat area lain — GRAND BALLROOM adalah BALLROOM 1
     * dan 2 dengan sekat dibuka.
     *
     * Ditulis sebagai data supaya namanya hanya ada di satu tempat. Sebelumnya
     * nama-nama ini diketik ulang di dalam method penghubungnya, dan ketika
     * daftar master diganti methodnya tidak ikut berubah: ia mencari baris yang
     * sudah tidak ada, keluar tanpa suara, dan seluruh pengecekan bentrok
     * ballroom mati sementara seeder tetap dilaporkan sukses.
     */
    private const MELIPUTI = [
        'GRAND BALLROOM' => ['BALLROOM 1', 'BALLROOM 2'],
    ];

    /**
     * Jeda bersih-bersih per area, dalam menit. Yang tidak disebut di sini
     * tidak tunduk aturan jeda sama sekali.
     *
     * Didaftarkan tegas seperti MELIPUTI, dan karena alasan yang sama: nama
     * yang diketik ulang di dua tempat berangsur berbeda tanpa bersuara.
     * Server yang sudah hidup mendapat nilainya dari migrasi
     * 2026_09_11_000002, bukan dari sini — deploy tidak menjalankan seeder.
     */
    private const JEDA = [
        'BALLROOM 1' => 60,
        'BALLROOM 2' => 60,
        'GRAND BALLROOM' => 60,
    ];

    /**
     * Kategori tiap area. Kolomnya wajib, jadi setiap nama di $areas harus ada
     * di sini — yang tidak ada MELEMPAR, sama seperti MELIPUTI dan JEDA.
     *
     * Server yang sudah hidup mendapat nilainya dari migrasi
     * 2026_09_14_000001, yang punya daftar yang sama;
     * AreaCategoryTest::test_the_migration_and_the_seeder_agree menjaga keduanya.
     */
    private const KATEGORI = [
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

    public function run(): void
    {
        // Ballroom ditaruh di belakang, bukan disisipkan di tengah. Urutan larik
        // ini menentukan id, dan id menentukan urutan tampil — menyisipkan di
        // tengah akan membuat urutan di mesin lama berbeda dari pemasangan baru.
        $areas = [
            'VIP 1', 'VIP 2', 'FOYE', 'INDOOR', 'SOFA', 'KORIDOR', 'OUTDOOR',
            'BALLROOM 1', 'BALLROOM 2', 'GRAND BALLROOM',
        ];
        $eventTypes = ['TEST FOOD', 'PRIVATE', 'MEETING', 'LUNCH', 'DINNER', 'GATHERING', 'BIRTHDAY', 'WEDDING', 'SEMINAR', 'WORKSHOP'];

        // Urutan tampilnya mengikuti id, dan id mengikuti urutan penyisipan di
        // sini — jadi urutan larik di atas tetap menentukan urutan di layar,
        // tanpa perlu kolom sort_order.
        $tanpaKategori = array_diff($areas, array_keys(self::KATEGORI));

        if ($tanpaKategori !== []) {
            throw new RuntimeException(sprintf(
                'MasterSeeder: area %s tidak punya kategori di KATEGORI. Kolom category wajib, '
                .'jadi keduanya harus sejalan.',
                implode(', ', $tanpaKategori)
            ));
        }

        foreach ($areas as $name) {
            // Kategori hanya dipakai saat baris DIBUAT; baris yang sudah ada
            // tidak diubah — sikap yang sama dengan JEDA dan AreaPhotoSeeder.
            Area::firstOrCreate(['name' => $name], ['category' => self::KATEGORI[$name]]);
        }

        foreach ($eventTypes as $name) {
            EventType::firstOrCreate(['name' => $name]);
        }

        // Daftar hidangan dipisahkan ke seedernya sendiri: isinya 137 item dari
        // berkas JSON, terlalu besar untuk disisipkan di antara master lain.
        $this->call(MenuSeeder::class);

        $this->linkOverlappingAreas();
        $this->fillCleaningBuffers();
    }

    /**
     * Mengisi jeda bersih-bersih dari JEDA — hanya yang masih kosong.
     *
     * Nilai yang sudah ada TIDAK ditimpa, sikap yang sama dengan AreaPhotoSeeder:
     * jeda yang diubah lewat /cms/areas (misalnya jadi 90) akan diam-diam kembali
     * ke bawaan setiap kali seeder dijalankan ulang. Nol juga tidak disentuh —
     * nol adalah keputusan tercatat "jedanya memang tidak ada", dan justru untuk
     * itulah kolom ini membedakan 0 dari NULL.
     *
     * Nama yang tidak ketemu MELEMPAR, sama seperti linkOverlappingAreas():
     * dilewati diam-diam berarti aturan jedanya tidak pernah hidup sementara
     * seeder dilaporkan sukses. Lewat save() per baris (aturan #2).
     */
    private function fillCleaningBuffers(): void
    {
        $terdaftar = Area::whereIn('name', array_keys(self::JEDA))->get()->keyBy('name');

        $hilang = array_diff(array_keys(self::JEDA), $terdaftar->keys()->all());

        if ($hilang !== []) {
            throw new RuntimeException(sprintf(
                'MasterSeeder: area %s tidak ada di daftar $areas, padahal disebut di JEDA. '
                .'Keduanya harus sejalan, kalau tidak aturan jeda bersih-bersih mati tanpa memberi tanda.',
                implode(', ', $hilang)
            ));
        }

        foreach (self::JEDA as $nama => $menit) {
            $area = $terdaftar[$nama];

            if ($area->cleaning_buffer_minutes !== null) {
                continue;
            }

            $area->cleaning_buffer_minutes = $menit;
            $area->save();
        }
    }

    /**
     * Menyimpan keterkaitan fisik dari MELIPUTI ke tabel area_overlaps.
     *
     * Tanpa hubungan ini ConflictChecker memperlakukan ketiga ballroom sebagai
     * ruangan yang tidak berkaitan, sehingga keseluruhannya bisa dipesan di atas
     * acara yang sudah ada di salah satu bagiannya tanpa peringatan apa pun.
     *
     * Nama yang tidak ketemu MELEMPAR, bukan dilewati. Satu-satunya cara itu
     * terjadi adalah MELIPUTI dan $areas sudah tidak sejalan — dan berhenti
     * dengan keras di sini jauh lebih murah daripada menemukannya berbulan-bulan
     * kemudian lewat bentrok yang tidak pernah muncul.
     */
    private function linkOverlappingAreas(): void
    {
        foreach (self::MELIPUTI as $namaInduk => $namaBagian) {
            $terdaftar = Area::whereIn('name', [$namaInduk, ...$namaBagian])
                ->get()
                ->keyBy('name');

            $hilang = array_diff([$namaInduk, ...$namaBagian], $terdaftar->keys()->all());

            if ($hilang !== []) {
                throw new RuntimeException(sprintf(
                    'MasterSeeder: area %s tidak ada di daftar $areas, padahal disebut '
                    .'di MELIPUTI. Keduanya harus sejalan, kalau tidak pengecekan bentrok '
                    .'untuk %s mati tanpa memberi tanda.',
                    implode(', ', $hilang),
                    $namaInduk
                ));
            }

            foreach ($namaBagian as $nama) {
                $terdaftar[$namaInduk]->overlapWith($terdaftar[$nama]);
            }
        }
    }
}
