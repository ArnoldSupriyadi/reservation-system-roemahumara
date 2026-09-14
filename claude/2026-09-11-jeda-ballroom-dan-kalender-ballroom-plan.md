# Jeda Bersih-bersih Ballroom dan Kalender Ballroom — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Mewajibkan jeda satu jam antar-booking di ketiga ballroom, dan menyediakan kalender satu hari 00:00–24:00 untuk ballroom di CMS maupun untuk umum.

**Architecture:** Jeda disimpan sebagai kolom pada `areas`, bukan daftar nama di kode, dan diperiksa oleh kelas terpisah dari `ConflictChecker` supaya aturan lunak #12 tidak ikut berubah. Kalendernya menghitung geometri sekali di satu service dan menggambarnya dengan satu Blade ber-CSS sendiri, sehingga berkas yang sama melayani CMS dan halaman publik.

**Tech Stack:** PHP 8.3, Laravel 12, Filament v5.7, Livewire v4.3, MySQL 5.7.24, Tailwind CSS (hanya halaman publik), PHPUnit 11.

**Spec:** `claude/2026-09-11-jeda-ballroom-dan-kalender-ballroom-design.md`

**Prasyarat:** Task 0–24 selesai, ditambah seluruh pekerjaan yang tercatat di `claude/PROGRESS.md`. Suite hijau di angka 461.

## Global Constraints

Seluruh aturan `CLAUDE.md` tetap berlaku penuh. Yang paling sering tersenggol oleh rencana ini:

- **MySQL 5.7.24, bukan 8.0.** Dilarang CTE, window function, functional index, `CHECK` constraint.
- **Test memakai MySQL**, database `ru_reservation_test` (dari `phpunit.xml`), bukan SQLite.
- **Penyimpanan reservasi wajib lewat `ReservationWriter`** (aturan #5).
- **Update model lewat `$model->save()`**, bukan `Model::where()->update()` (aturan #2).
- **Policy dan halaman mengecek `Ability`, tidak pernah nama role** (aturan #3).
- **Remark selalu tampil penuh** — dilarang `->limit()`, `->words()`, `->toggleable()` (aturan #4).
- **Jam selalu 24 jam**, lewat `App\Support\Jam`; `Jam::format()` hanya menerima `H:i` dan `H:i:s` (aturan #17, #18).
- **Halaman publik membatasi kolom lewat `select()` eksplisit**, bukan dengan tidak menulisnya di Blade. `phone` dan `email` tidak pernah ikut (aturan #10).
- **Reservasi `cancelled` tidak pernah tampil di halaman publik** (aturan #9).
- **CSS untuk permukaan CMS lewat `<style>`, bukan kelas Tailwind** — Filament membangun CSS-nya sendiri.
- **API Filament v5**, bukan pola v3: `Filament\Actions\*`, `->recordActions()`, `form(Schema $schema): Schema`.
- Jeda bersih-bersih bawaan: **60 menit**, hanya BALLROOM 1, BALLROOM 2, GRAND BALLROOM.

Jalankan `php artisan test` sampai hijau sebelum tiap commit. MySQL (MAMP) harus hidup lebih dulu; kalau mati, seluruh suite gagal dengan `SQLSTATE[HY000] [2002]` dan menggantung lama sebelum gagal.

---

## Task 25: Kolom jeda pada area

**Files:**
- Create: `database/migrations/2026_09_11_000001_add_cleaning_buffer_to_areas_table.php`
- Create: `database/migrations/2026_09_11_000002_isi_jeda_bersih_bersih_ballroom.php`
- Modify: `app/Models/Area.php` (`$fillable`, `casts()`)
- Modify: `database/seeders/MasterSeeder.php`
- Modify: `app/Filament/Resources/Areas/AreaResource.php` (form)
- Test: `tests/Feature/CleaningBufferColumnTest.php`

**Interfaces:**
- Consumes: tidak ada
- Produces: kolom `areas.cleaning_buffer_minutes` (`unsignedSmallInteger`, nullable) dan atribut `Area::$cleaning_buffer_minutes` bertipe `?int`. Kosong berarti area itu tidak tunduk aturan jeda.

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/CleaningBufferColumnTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Models\Area;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CleaningBufferColumnTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_three_ballrooms_carry_a_sixty_minute_buffer(): void
    {
        $this->seed(MasterSeeder::class);

        foreach (['BALLROOM 1', 'BALLROOM 2', 'GRAND BALLROOM'] as $nama) {
            $this->assertSame(
                60,
                Area::where('name', $nama)->sole()->cleaning_buffer_minutes,
                "{$nama} seharusnya punya jeda bersih-bersih 60 menit."
            );
        }
    }

    /**
     * Area lain dibiarkan kosong — bukan nol.
     *
     * Kosong berarti "aturan ini tidak berlaku di sini"; nol berarti "sudah
     * dipikirkan, jedanya memang tidak ada". Keduanya berperilaku sama di
     * pengecek, tapi hanya yang kedua yang perlu dijelaskan kalau dipertanyakan.
     */
    public function test_other_areas_have_no_buffer_at_all(): void
    {
        $this->seed(MasterSeeder::class);

        foreach (['VIP 1', 'FOYE', 'INDOOR', 'OUTDOOR', 'KORIDOR', 'SOFA'] as $nama) {
            $this->assertNull(
                Area::where('name', $nama)->sole()->cleaning_buffer_minutes,
                "{$nama} seharusnya tanpa aturan jeda."
            );
        }
    }

    public function test_the_value_is_an_integer_not_a_string(): void
    {
        $area = Area::create(['name' => 'UJI', 'cleaning_buffer_minutes' => 90]);

        $this->assertSame(90, $area->fresh()->cleaning_buffer_minutes);
    }

    /**
     * Server yang sudah hidup: area ada, kolomnya baru lahir kosong.
     * Migrasi datanya yang harus mengisi — deploy tidak pernah menjalankan seeder.
     */
    public function test_the_data_migration_fills_the_ballrooms_on_a_running_server(): void
    {
        $this->seed(MasterSeeder::class);

        foreach (Area::all() as $area) {
            $area->cleaning_buffer_minutes = null;
            $area->save();
        }

        $this->migrasiJeda()->up();

        foreach (['BALLROOM 1', 'BALLROOM 2', 'GRAND BALLROOM'] as $nama) {
            $this->assertSame(60, Area::where('name', $nama)->sole()->cleaning_buffer_minutes);
        }
        $this->assertNull(Area::where('name', 'VIP 1')->sole()->cleaning_buffer_minutes);
    }

    /**
     * Tabel kosong berarti pemasangan baru — `migrate` selalu berjalan sebelum
     * `db:seed`, begitu juga RefreshDatabase di test. Melempar di sini akan
     * membuat seluruh suite merah dan pemasangan baru gagal di `migrate`.
     */
    public function test_the_data_migration_leaves_an_empty_install_alone(): void
    {
        $this->assertSame(0, Area::count());

        $this->migrasiJeda()->up();

        $this->assertSame(0, Area::count());
    }

    /**
     * Server yang sudah berisi tapi nama ballroomnya tidak cocok: melempar,
     * bukan dilewati. Diam di sini berarti aturan jeda tidak pernah hidup
     * sementara deploy dilaporkan sukses.
     */
    public function test_the_data_migration_refuses_when_a_ballroom_name_is_missing(): void
    {
        Area::create(['name' => 'VIP 1']);
        Area::create(['name' => 'BALLROOM 1']);

        try {
            $this->migrasiJeda()->up();
            $this->fail('Migrasi seharusnya melempar karena BALLROOM 2 dan GRAND BALLROOM tidak ada.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('GRAND BALLROOM', $e->getMessage());
        }

        // Tidak menulis setengah jalan.
        $this->assertNull(Area::where('name', 'BALLROOM 1')->sole()->cleaning_buffer_minutes);
    }

    private function migrasiJeda(): object
    {
        return require database_path('migrations/2026_09_11_000002_isi_jeda_bersih_bersih_ballroom.php');
    }
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=CleaningBufferColumnTest`
Expected: FAIL — `Unknown column 'cleaning_buffer_minutes'`.

- [ ] **Step 3: Migration kolom**

`database/migrations/2026_09_11_000001_add_cleaning_buffer_to_areas_table.php`:

```php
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
```

- [ ] **Step 4: Migration data untuk server yang sudah hidup**

`database/migrations/2026_09_11_000002_isi_jeda_bersih_bersih_ballroom.php`:

```php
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
```

- [ ] **Step 5: Model**

`app/Models/Area.php` — tambahkan kolomnya ke `$fillable` dan `casts()`:

```php
protected $fillable = ['name', 'photo_path', 'is_active', 'cleaning_buffer_minutes'];
```

Di dalam `casts()`, tambahkan:

```php
'cleaning_buffer_minutes' => 'integer',
```

- [ ] **Step 6: MasterSeeder ikut mengisi, untuk pemasangan baru**

Di `database/seeders/MasterSeeder.php`, tambahkan konstanta di sebelah `MELIPUTI`:

```php
    /**
     * Jeda bersih-bersih per area, dalam menit. Yang tidak disebut di sini
     * tidak tunduk aturan jeda sama sekali.
     *
     * Didaftarkan tegas seperti MELIPUTI, dan karena alasan yang sama: nama
     * yang diketik ulang di dua tempat berangsur berbeda tanpa bersuara.
     */
    private const JEDA = [
        'BALLROOM 1' => 60,
        'BALLROOM 2' => 60,
        'GRAND BALLROOM' => 60,
    ];
```

Lalu di `run()`, sesudah area dibuat, isi nilainya lewat `save()` per baris — nama yang tidak ketemu melempar, sejalan dengan perlakuan `MELIPUTI`.

- [ ] **Step 7: Kolomnya bisa disunting dari `/cms/areas`**

Di `app/Filament/Resources/Areas/AreaResource.php`, tambahkan sesudah `FileUpload::make('photo_path')`:

```php
            TextInput::make('cleaning_buffer_minutes')
                ->label('Jeda bersih-bersih (menit)')
                ->numeric()
                ->minValue(0)
                ->maxValue(600)
                ->placeholder('kosongkan kalau area ini tidak perlu jeda')
                ->helperText('Jarak wajib antara dua acara di area ini. Diisi 60 untuk ballroom.'),
```

- [ ] **Step 8: Jalankan test, pastikan hijau**

Run: `php artisan test --filter=CleaningBufferColumnTest`
Expected: PASS (8 test — enam di atas, ditambah dua test form `/cms/areas` yang ditulis saat pengerjaan: nilai bisa diubah, dan dikosongkan tersimpan NULL)

Lalu seluruh suite: `php artisan test` — Expected: PASS, 469.

- [ ] **Step 9: Commit**

```bash
git add database/migrations/2026_09_11_000001_add_cleaning_buffer_to_areas_table.php \
        database/migrations/2026_09_11_000002_isi_jeda_bersih_bersih_ballroom.php \
        app/Models/Area.php database/seeders/MasterSeeder.php \
        app/Filament/Resources/Areas/AreaResource.php \
        tests/Feature/CleaningBufferColumnTest.php
git commit -m "area: kolom jeda bersih-bersih, diisi 60 menit untuk ketiga ballroom"
```

---

## Task 26: Pemeriksa jeda

**Files:**
- Create: `app/Support/CleaningBufferViolation.php`
- Create: `app/Services/CleaningBufferChecker.php`
- Test: `tests/Feature/CleaningBufferCheckerTest.php`

**Interfaces:**
- Consumes: `areas.cleaning_buffer_minutes` (Task 25); `Area::occupiedAreaIds(): array`; `App\Support\Jam`.
- Produces:
  - `CleaningBufferChecker::check(?int $areaId, string $date, Jam|string $startTime, Jam|string|null $endTime, ?int $ignoreId = null): Collection<int, CleaningBufferViolation>` — kosong berarti tidak ada pelanggaran.
  - `CleaningBufferViolation` dengan properti publik `Reservation $blocker`, `int $bufferMinutes`, `?Jam $earliestStart`, `?Jam $latestEnd`.

`ConflictChecker` **tidak disentuh** oleh task ini.

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/CleaningBufferCheckerTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Area;
use App\Models\Reservation;
use App\Services\CleaningBufferChecker;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CleaningBufferCheckerTest extends TestCase
{
    use RefreshDatabase;

    private function area(string $nama): Area
    {
        return Area::where('name', $nama)->sole();
    }

    private function booking(string $area, string $mulai, string $selesai, array $lain = []): Reservation
    {
        return Reservation::factory()->create(array_merge([
            'area_id' => $this->area($area)->id,
            'reservation_date' => '2026-09-11',
            'start_time' => $mulai,
            'end_time' => $selesai,
        ], $lain));
    }

    private function periksa(string $area, string $mulai, string $selesai)
    {
        return app(CleaningBufferChecker::class)->check(
            $this->area($area)->id,
            '2026-09-11',
            $mulai,
            $selesai,
        );
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
    }

    public function test_a_gap_of_exactly_the_buffer_is_allowed(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $this->assertTrue($this->periksa('BALLROOM 1', '14:00', '16:00')->isEmpty());
    }

    public function test_a_gap_shorter_than_the_buffer_is_refused(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $this->assertCount(1, $this->periksa('BALLROOM 1', '13:59', '16:00'));
    }

    public function test_touching_end_to_start_is_refused(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $this->assertCount(1, $this->periksa('BALLROOM 1', '13:00', '15:00'));
    }

    /**
     * Dari arah sebelum juga, bukan hanya sesudah.
     *
     * Ruangan yang harus dibereskan tidak peduli booking mana yang dicatat
     * lebih dulu; yang dijaga adalah jaraknya.
     */
    public function test_the_gap_is_required_from_the_earlier_side_too(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $this->assertCount(1, $this->periksa('BALLROOM 1', '08:00', '10:00'));
    }

    public function test_an_overlap_is_refused_as_well(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $this->assertCount(1, $this->periksa('BALLROOM 1', '11:00', '12:00'));
    }

    public function test_grand_ballroom_blocks_ballroom_one(): void
    {
        $this->booking('GRAND BALLROOM', '15:00', '17:00');

        $this->assertCount(1, $this->periksa('BALLROOM 1', '17:30', '19:00'));
    }

    /**
     * Diuji dua arah TERPISAH: relasi satu arah lolos kalau hanya diperiksa
     * dari sisi keseluruhan (pelajaran MasterSeederTest).
     */
    public function test_ballroom_two_blocks_grand_ballroom(): void
    {
        $this->booking('BALLROOM 2', '15:00', '17:00');

        $this->assertCount(1, $this->periksa('GRAND BALLROOM', '17:30', '19:00'));
    }

    public function test_an_area_without_a_buffer_is_untouched(): void
    {
        $this->booking('VIP 1', '10:00', '13:00');

        $this->assertTrue($this->periksa('VIP 1', '13:00', '15:00')->isEmpty());
    }

    public function test_a_cancelled_booking_does_not_need_cleaning(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00', [
            'status' => ReservationStatus::Cancelled->value,
        ]);

        $this->assertTrue($this->periksa('BALLROOM 1', '13:00', '15:00')->isEmpty());
    }

    public function test_a_different_date_is_untouched(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $hasil = app(CleaningBufferChecker::class)->check(
            $this->area('BALLROOM 1')->id,
            '2026-09-12',
            '13:00',
            '15:00',
        );

        $this->assertTrue($hasil->isEmpty());
    }

    public function test_the_violation_says_the_earliest_allowed_start(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $pelanggaran = $this->periksa('BALLROOM 1', '13:00', '15:00')->first();

        $this->assertSame('14:00', (string) $pelanggaran->earliestStart);
        $this->assertNull($pelanggaran->latestEnd);
    }

    public function test_a_blocker_that_comes_later_says_the_latest_allowed_end(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $pelanggaran = $this->periksa('BALLROOM 1', '08:00', '10:00')->first();

        $this->assertSame('09:00', (string) $pelanggaran->latestEnd);
        $this->assertNull($pelanggaran->earliestStart);
    }

    public function test_the_reservation_being_edited_is_ignored(): void
    {
        $booking = $this->booking('BALLROOM 1', '10:00', '13:00');

        $hasil = app(CleaningBufferChecker::class)->check(
            $booking->area_id,
            '2026-09-11',
            '10:00',
            '13:00',
            $booking->getKey(),
        );

        $this->assertTrue($hasil->isEmpty());
    }
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=CleaningBufferCheckerTest`
Expected: FAIL — `Class "App\Services\CleaningBufferChecker" not found`.

- [ ] **Step 3: Value object pelanggaran**

`app/Support/CleaningBufferViolation.php`:

```php
<?php

namespace App\Support;

use App\Models\Reservation;

/**
 * Satu booking yang menghalangi karena jaraknya kurang dari jeda wajib.
 *
 * Membawa jam yang boleh dipakai, bukan hanya fakta bahwa ada penghalang:
 * pesan "ditolak" tanpa menyebut jam berapa yang boleh membuat staf mencoba
 * satu per satu sampai kebetulan diterima.
 *
 * Tepat satu dari earliestStart dan latestEnd terisi. Penghalang yang berakhir
 * SEBELUM booking baru menentukan jam mulai paling awal; penghalang yang mulai
 * SESUDAHNYA menentukan jam selesai paling lambat. Penghalang yang tumpang
 * tindih diperlakukan sebagai yang kedua (latestEnd), sesuai kode pemeriksanya.
 */
final readonly class CleaningBufferViolation
{
    public function __construct(
        public Reservation $blocker,
        public int $bufferMinutes,
        public ?Jam $earliestStart = null,
        public ?Jam $latestEnd = null,
    ) {}
}
```

- [ ] **Step 4: Pemeriksanya**

`app/Services/CleaningBufferChecker.php`:

```php
<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\Area;
use App\Models\Reservation;
use App\Support\CleaningBufferViolation;
use App\Support\Jam;
use Illuminate\Support\Collection;

/**
 * Jarak wajib antara dua acara di area yang menuntut waktu bersih-bersih.
 *
 * SENGAJA TERPISAH dari ConflictChecker, dan pemisahan itu bukan kerapian.
 * ConflictChecker menegakkan aturan #12: bentrok tidak dilarang, tapi menuntut
 * penjelasan di Remark. Aturan di sini menolak keras. Menggabungkan keduanya —
 * misalnya dengan melebarkan jendela di dalam ConflictChecker — akan membuat
 * aturan #12 ikut berubah untuk SEMUA area diam-diam, dan peringatan "Area
 * bentrok" mulai muncul untuk booking yang tidak tumpang tindih sama sekali.
 *
 * Area mana yang tunduk ditentukan DATA (areas.cleaning_buffer_minutes), bukan
 * daftar nama di dalam kode. Nama area di sistem ini sudah pernah berganti, dan
 * daftar nama yang diketik di tempat lain berhenti cocok tanpa bersuara.
 */
class CleaningBufferChecker
{
    /**
     * @return Collection<int, CleaningBufferViolation>
     */
    public function check(
        ?int $areaId,
        string $date,
        Jam|string $startTime,
        Jam|string|null $endTime,
        ?int $ignoreId = null
    ): Collection {
        if ($areaId === null) {
            return collect();
        }

        $area = Area::find($areaId);

        if ($area === null) {
            return collect();
        }

        [$start, $end] = $this->window($startTime, $endTime);

        // Area yang meliputinya ikut: GRAND BALLROOM memakai ruang BALLROOM 1
        // dan 2, jadi acara di salah satunya menuntut jeda di yang lain.
        $areaIds = $area->occupiedAreaIds();

        return Reservation::query()
            ->with(['area:id,name,cleaning_buffer_minutes'])
            ->whereIn('area_id', $areaIds)
            ->whereDate('reservation_date', $date)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            // Reservasi batal tidak memakai tempat, jadi tidak ada yang perlu
            // dibersihkan sesudahnya (sejalan aturan #9).
            ->where(fn ($q) => $q
                ->whereNull('status')
                ->orWhere('status', '!=', ReservationStatus::Cancelled->value))
            ->get()
            ->map(function (Reservation $other) use ($area, $start, $end) {
                $jeda = max(
                    $area->cleaning_buffer_minutes ?? 0,
                    $other->area?->cleaning_buffer_minutes ?? 0,
                );

                if ($jeda === 0) {
                    return null;
                }

                [$otherStart, $otherEnd] = $this->window($other->start_time, $other->end_time);

                // Jarak antar-jendela. Negatif berarti tumpang tindih, dan itu
                // ikut tertolak — tumpang tindih lebih buruk daripada terlalu
                // rapat.
                $jarak = $otherStart >= $end
                    ? $otherStart - $end
                    : ($start >= $otherEnd ? $start - $otherEnd : -1);

                if ($jarak >= $jeda) {
                    return null;
                }

                $sesudahnya = $otherEnd <= $start;

                return new CleaningBufferViolation(
                    blocker: $other,
                    bufferMinutes: $jeda,
                    earliestStart: $sesudahnya ? Jam::dariMenit($otherEnd + $jeda) : null,
                    latestEnd: $sesudahnya ? null : Jam::dariMenit($otherStart - $jeda),
                );
            })
            ->filter()
            ->values();
    }

    /**
     * Rentang efektif sebuah reservasi dalam menit sejak tengah malam.
     * Reservasi tanpa end_time diasumsikan berdurasi default — perlakuan yang
     * sama persis dengan ConflictChecker.
     *
     * @return array{0: int, 1: int}
     */
    private function window(Jam|string $startTime, Jam|string|null $endTime): array
    {
        $start = Jam::dari($startTime)->menitSejakTengahMalam();
        $selesai = Jam::dari($endTime);

        $end = $selesai !== null
            ? $selesai->menitSejakTengahMalam()
            : $start + config('reservation.default_duration_minutes');

        return [$start, $end];
    }
}
```

- [ ] **Step 5: `Jam::dariMenit()`**

Pemeriksa di atas memakai `Jam::dariMenit(int $menit): Jam`. Periksa dulu apakah sudah ada di `app/Support/Jam.php`; kalau belum, tambahkan di sebelah `menitSejakTengahMalam()`:

```php
    /**
     * Kebalikan menitSejakTengahMalam().
     *
     * Menit di luar 0–1439 dijepit ke ujungnya, bukan melimpah ke hari lain:
     * satu-satunya pemanggil adalah perhitungan jeda, dan jeda yang melewati
     * tengah malam harus terbaca sebagai "sudah mentok", bukan sebagai jam
     * esok hari yang kelihatan masuk akal.
     */
    public static function dariMenit(int $menit): self
    {
        $menit = max(0, min(1439, $menit));

        return new self(intdiv($menit, 60), $menit % 60);
    }
```

Sesuaikan pemanggilan konstruktornya dengan bentuk `Jam` yang sebenarnya ada di repo — baca `app/Support/Jam.php` lebih dulu, jangan menebak tanda tangannya.

- [ ] **Step 6: Jalankan test, pastikan hijau**

Run: `php artisan test --filter=CleaningBufferCheckerTest`
Expected: PASS (13 test; jadi 14 sesudah Task 27 menambah test jam mulai yang tidak terbaca)

- [ ] **Step 8: Commit**

```bash
git add app/Support/CleaningBufferViolation.php app/Services/CleaningBufferChecker.php \
        app/Support/Jam.php tests/Feature/CleaningBufferCheckerTest.php
git commit -m "aturan jeda bersih-bersih: pemeriksa terpisah dari ConflictChecker"
```

---

## Task 27: Penegakan di ReservationWriter

**Files:**
- Modify: `app/Exceptions/InvalidReservationException.php`
- Modify: `app/Services/ReservationWriter.php` (`guardRules()`)
- Test: `tests/Feature/CleaningBufferWriterTest.php`

**Interfaces:**
- Consumes: `CleaningBufferChecker::check()` (Task 26)
- Produces: `InvalidReservationException::cleaningBufferViolated(Collection $violations): self`

**Urutan pemanggilan itu penting.** Penjagaan ini harus berjalan **sebelum** baris `if (filled($state['remark'])) { return; }` di `guardRules()`. Di bawah baris itu, Remark yang terisi akan membuat seluruh sisa pemeriksaan dilewati — dan jeda ballroom justru tidak boleh bisa ditembus dengan mengisi Remark.

**Koreksi saat pengerjaan (2026-09-14): duplikat persis harus menyingkir.** Versi Step 4 di bawah menaruh pemeriksaan jeda di atas pengecualian duplikat, sehingga kembaran persis di ballroom (tamu, tanggal, jam mulai sama) dilaporkan sebagai pelanggaran jeda, bukan `DuplicateReservationException`. Itu membalik alasan pengecualian duplikat di aturan #12. Yang terpasang: method `guardCleaningBuffer()` yang memanggil `findDuplicate()` lebih dulu lalu menyingkir, ditambah test `test_an_exact_duplicate_is_still_reported_as_a_duplicate` dan `test_moving_a_booking_too_close_is_refused_on_update`. `CleaningBufferChecker` juga diberi penjagaan jam mulai yang tidak terbaca (mengembalikan kosong, bukan tumbang), karena ia kini berjalan pada setiap penyimpanan — tidak seperti `ConflictChecker` yang hanya saat Remark kosong.

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/CleaningBufferWriterTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Exceptions\InvalidReservationException;
use App\Models\Area;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationWriter;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CleaningBufferWriterTest extends TestCase
{
    use RefreshDatabase;

    private User $aktor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
        $this->aktor = User::factory()->create();
    }

    private function data(string $area, string $mulai, string $selesai, array $lain = []): array
    {
        return array_merge([
            'reservation_date' => '2026-09-11',
            'guest_name' => 'Ibu Sari',
            'phone' => '08123456789',
            'pic_id' => $this->aktor->id,
            'area_id' => Area::where('name', $area)->sole()->id,
            'start_time' => $mulai,
            'end_time' => $selesai,
            'pax' => 50,
        ], $lain);
    }

    public function test_the_writer_refuses_a_booking_that_breaks_the_buffer(): void
    {
        Reservation::factory()->create($this->data('BALLROOM 1', '10:00', '13:00'));

        $this->expectException(InvalidReservationException::class);

        app(ReservationWriter::class)->create(
            $this->data('BALLROOM 1', '13:00', '15:00'),
            'kunci-1',
            $this->aktor,
        );
    }

    /**
     * Remark TIDAK membukakan jalan.
     *
     * Bentrok area biasa bisa disimpan begitu alasannya ditulis (aturan #12).
     * Jeda ballroom tidak: pemilik sistem memilih penolakan keras, jadi
     * penjagaannya harus berjalan sebelum jalan pintas Remark itu.
     */
    public function test_filling_the_remark_does_not_open_a_way_through(): void
    {
        Reservation::factory()->create($this->data('BALLROOM 1', '10:00', '13:00'));

        $this->expectException(InvalidReservationException::class);

        app(ReservationWriter::class)->create(
            $this->data('BALLROOM 1', '13:00', '15:00', ['remark' => 'acara sama, tim sama']),
            'kunci-2',
            $this->aktor,
        );
    }

    public function test_the_message_names_the_earliest_allowed_start(): void
    {
        Reservation::factory()->create($this->data('BALLROOM 1', '10:00', '13:00'));

        try {
            app(ReservationWriter::class)->create(
                $this->data('BALLROOM 1', '13:00', '15:00'),
                'kunci-3',
                $this->aktor,
            );
            $this->fail('Seharusnya ditolak.');
        } catch (InvalidReservationException $e) {
            $this->assertStringContainsString('14:00', $e->getMessage());
            $this->assertStringContainsString('BALLROOM 1', $e->getMessage());
        }
    }

    public function test_a_legal_gap_still_saves(): void
    {
        Reservation::factory()->create($this->data('BALLROOM 1', '10:00', '13:00'));

        $tersimpan = app(ReservationWriter::class)->create(
            $this->data('BALLROOM 1', '14:00', '16:00'),
            'kunci-4',
            $this->aktor,
        );

        $this->assertNotNull($tersimpan->getKey());
    }

    /**
     * Mengubah pax pada reservasi ballroom yang sudah ada tidak boleh ditolak
     * oleh jedanya sendiri — pemeriksaan memakai keadaan HASIL perubahan, dan
     * reservasi yang sedang disunting dikecualikan.
     */
    public function test_editing_something_unrelated_still_saves(): void
    {
        $booking = Reservation::factory()->create($this->data('BALLROOM 1', '10:00', '13:00'));

        $hasil = app(ReservationWriter::class)->update(
            $booking,
            ['pax' => 80],
            $booking->version,
            $this->aktor,
        );

        $this->assertSame(80, $hasil->pax);
    }
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=CleaningBufferWriterTest`
Expected: FAIL — reservasi kedua tersimpan tanpa penolakan.

- [ ] **Step 3: Pesan pada exception**

Di `app/Exceptions/InvalidReservationException.php`, tambahkan di sebelah `unexplainedConflict()`:

```php
    /**
     * @param  Collection<int, CleaningBufferViolation>  $violations
     */
    public static function cleaningBufferViolated(Collection $violations): self
    {
        return new self(
            $violations
                ->map(function (CleaningBufferViolation $v): string {
                    $batas = $v->earliestStart !== null
                        ? sprintf('paling awal %s', $v->earliestStart)
                        : sprintf('paling lambat selesai %s', $v->latestEnd);

                    return sprintf(
                        '%s dipakai %s–%s (%s, %s). Jeda bersih-bersih %d menit — %s.',
                        $v->blocker->area?->name ?? 'Area',
                        $v->blocker->start_time,
                        $v->blocker->end_time ?? '(tanpa jam selesai)',
                        $v->blocker->reservation_number,
                        $v->blocker->guest_name,
                        $v->bufferMinutes,
                        $batas,
                    );
                })
                ->implode(' ')
        );
    }
```

Tambahkan `use App\Support\CleaningBufferViolation;` di bagian import.

- [ ] **Step 4: Panggil dari guardRules()**

Di `app/Services/ReservationWriter.php`, di dalam `guardRules()`, **sesudah** `guardPaxRange($state)` dan **sebelum** `if (filled($state['remark']))`:

```php
        // Jeda bersih-bersih ballroom: penolakan keras, jadi WAJIB berada di
        // atas jalan pintas Remark di bawah. Di bawahnya, Remark yang terisi
        // akan melewati pemeriksaan ini — dan jeda ballroom justru tidak boleh
        // bisa ditembus dengan menulis alasan.
        $pelanggaranJeda = app(CleaningBufferChecker::class)->check(
            $state['area_id'],
            $state['reservation_date'],
            $state['start_time'],
            $state['end_time'],
            $current?->getKey(),
        );

        if ($pelanggaranJeda->isNotEmpty()) {
            throw InvalidReservationException::cleaningBufferViolated($pelanggaranJeda);
        }
```

- [ ] **Step 5: Jalankan test, pastikan hijau**

Run: `php artisan test --filter=CleaningBufferWriterTest`
Expected: PASS (7 test — lima di atas, ditambah duplikat dan update; lihat koreksi di awal task)

Lalu seluruh suite: `php artisan test`. Bila `ReservationDemoSeederTest` ikut merah, berarti data contohnya melanggar jeda — betulkan jamnya di `ReservationDemoSeeder`, seperti yang sudah dilakukan 2026-08-25 untuk jam operasional.

- [ ] **Step 6: Commit**

```bash
git add app/Exceptions/InvalidReservationException.php app/Services/ReservationWriter.php \
        tests/Feature/CleaningBufferWriterTest.php
git commit -m "writer: tolak booking ballroom yang melanggar jeda bersih-bersih"
```

---

## Task 28: Penegakan di form, lewat trait bersama

**Files:**
- Create: `app/Filament/Resources/Reservations/Concerns/ChecksCleaningBuffer.php`
- Modify: `app/Filament/Resources/Reservations/Pages/CreateReservation.php`
- Modify: `app/Filament/Resources/Reservations/Pages/EditReservation.php`
- Modify: `CLAUDE.md`
- Test: `tests/Feature/CleaningBufferFormTest.php`

**Interfaces:**
- Consumes: `CleaningBufferChecker::check()` (Task 26)
- Produces: `ChecksCleaningBuffer::requireCleaningBuffer(array $data, ?int $ignoreId = null): void` — melempar `ValidationException` pada kunci `data.start_time`.

Trait, **bukan salinan di dua halaman**. `ChecksAreaConflicts` sudah ada persis karena salinan seperti itu berangsur berbeda dan menghasilkan larangan yang berlaku saat membuat tapi diam saat mengubah.

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/CleaningBufferFormTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Filament\Resources\Reservations\Pages\CreateReservation;
use App\Filament\Resources\Reservations\Pages\EditReservation;
use App\Models\Area;
use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\MasterSeeder;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CleaningBufferFormTest extends TestCase
{
    use RefreshDatabase;

    private User $staf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel('cms');

        $this->staf = User::factory()->create();
        $this->staf->assignRole('staff');
        $this->actingAs($this->staf);
    }

    private function ballroom(): Area
    {
        return Area::where('name', 'BALLROOM 1')->sole();
    }

    public function test_the_create_form_refuses_a_booking_inside_the_buffer(): void
    {
        Reservation::factory()->create([
            'area_id' => $this->ballroom()->id,
            'reservation_date' => '2026-09-11',
            'start_time' => '10:00',
            'end_time' => '13:00',
        ]);

        Livewire::test(CreateReservation::class)
            ->fillForm([
                'reservation_date' => '2026-09-11',
                'guest_name' => 'Bapak Budi',
                'phone' => '08123456789',
                'pic_id' => $this->staf->id,
                'area_id' => $this->ballroom()->id,
                'start_time' => '13:00',
                'end_time' => '15:00',
                'pax' => 30,
            ])
            ->call('create')
            ->assertHasFormErrors(['start_time']);

        $this->assertSame(1, Reservation::count(), 'Tidak boleh ada baris kedua tersimpan.');
    }

    public function test_the_edit_form_refuses_it_too(): void
    {
        Reservation::factory()->create([
            'area_id' => $this->ballroom()->id,
            'reservation_date' => '2026-09-11',
            'start_time' => '10:00',
            'end_time' => '13:00',
        ]);

        $kedua = Reservation::factory()->create([
            'area_id' => $this->ballroom()->id,
            'reservation_date' => '2026-09-12',
            'start_time' => '10:00',
            'end_time' => '13:00',
        ]);

        Livewire::test(EditReservation::class, ['record' => $kedua->getKey()])
            ->fillForm(['reservation_date' => '2026-09-11', 'start_time' => '13:30'])
            ->call('save')
            ->assertHasFormErrors(['start_time']);
    }

    public function test_a_legal_gap_saves_from_the_form(): void
    {
        Reservation::factory()->create([
            'area_id' => $this->ballroom()->id,
            'reservation_date' => '2026-09-11',
            'start_time' => '10:00',
            'end_time' => '13:00',
        ]);

        Livewire::test(CreateReservation::class)
            ->fillForm([
                'reservation_date' => '2026-09-11',
                'guest_name' => 'Bapak Budi',
                'phone' => '08123456789',
                'pic_id' => $this->staf->id,
                'area_id' => $this->ballroom()->id,
                'start_time' => '14:00',
                'end_time' => '16:00',
                'pax' => 30,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(2, Reservation::count());
    }
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=CleaningBufferFormTest`
Expected: FAIL — errornya datang dari writer (pesan mentah), bukan sebagai error pada kolom `start_time`.

- [ ] **Step 3: Trait**

`app/Filament/Resources/Reservations/Concerns/ChecksCleaningBuffer.php`:

```php
<?php

namespace App\Filament\Resources\Reservations\Concerns;

use App\Services\CleaningBufferChecker;
use App\Support\CleaningBufferViolation;
use Illuminate\Validation\ValidationException;

/**
 * Jeda bersih-bersih ballroom di lapisan form, dipakai bersama Create dan Edit.
 *
 * Disatukan di sini karena aturannya harus berperilaku sama persis di kedua
 * halaman — alasan yang sama dengan ChecksAreaConflicts. Salinan per halaman
 * berangsur berbeda, dan menghasilkan larangan yang berlaku saat membuat tapi
 * diam saat mengubah.
 *
 * Lapis ini untuk PESANNYA, bukan untuk keamanannya: penjagaan sebenarnya ada
 * di ReservationWriter, yang juga berlaku untuk seeder, tinker, dan impor. Yang
 * ditambahkan di sini adalah error yang menempel pada kolom Jam mulai, sehingga
 * staf melihat penyebabnya di tempat yang harus ia betulkan.
 */
trait ChecksCleaningBuffer
{
    protected function requireCleaningBuffer(array $data, ?int $ignoreId = null): void
    {
        $pelanggaran = app(CleaningBufferChecker::class)->check(
            $data['area_id'] ?? null,
            (string) ($data['reservation_date'] ?? ''),
            (string) ($data['start_time'] ?? ''),
            $data['end_time'] ?? null,
            $ignoreId,
        );

        if ($pelanggaran->isEmpty()) {
            return;
        }

        throw ValidationException::withMessages([
            'data.start_time' => $pelanggaran
                ->map(function (CleaningBufferViolation $v): string {
                    $batas = $v->earliestStart !== null
                        ? sprintf('paling awal %s', $v->earliestStart)
                        : sprintf('paling lambat selesai %s', $v->latestEnd);

                    return sprintf(
                        '%s dipakai %s–%s (%s). Jeda bersih-bersih %d menit — %s.',
                        $v->blocker->area?->name ?? 'Area',
                        $v->blocker->start_time,
                        $v->blocker->end_time ?? '(tanpa jam selesai)',
                        $v->blocker->guest_name,
                        $v->bufferMinutes,
                        $batas,
                    );
                })
                ->implode(' '),
        ]);
    }
}
```

- [ ] **Step 4: Pasang di kedua halaman**

Di `CreateReservation.php` dan `EditReservation.php`, tambahkan `use ChecksCleaningBuffer;` di sebelah `use ChecksAreaConflicts;`, lalu panggil `$this->requireCleaningBuffer(...)` **sebelum** penulisan, tepat di sebelah pemanggilan `requireRemarkWhenAreaConflicts()` yang sudah ada — di `handleRecordCreation()` tanpa `ignoreId`, dan di `handleRecordUpdate()` dengan `$record->getKey()`.

- [ ] **Step 5: Jalankan test, pastikan hijau**

Run: `php artisan test --filter=CleaningBufferFormTest`
Expected: PASS (6 test)

**Koreksi saat pengerjaan (2026-09-14).** Yang terpasang berbeda dari Step 3–4 di atas dalam empat hal:
1. Trait **menyingkir untuk duplikat persis** lewat `findDuplicate()`, sama seperti `ChecksAreaConflicts` — kalau tidak, kembaran di ballroom mendapat error Jam mulai alih-alih pesan duplikat di Nama tamu.
2. `requireCleaningBuffer()` dipanggil **sebelum** `requireRemarkWhenAreaConflicts()`, bukan sekadar "di sebelahnya". Tumpang tindih di ballroom melanggar keduanya; kalau pesan "tulis alasannya di Remark" muncul duluan, staf menulis alasan lalu tetap ditolak.
3. Kalimat pesannya diambil dari `InvalidReservationException::cleaningBufferViolated()`, bukan dirakit ulang di trait — dua salinan kalimat yang sama berangsur berbeda.
4. Test Edit mengubah `end_time` bersama `start_time` (13:30–15:30). Versi rencana menyisakan 13:30–13:00, yang bisa merah karena alasan lain.

Ditambah tiga test: pesan menyebut penghalang dan jam yang boleh, tumpang tindih ballroom meminta jam baru bukan Remark, dan duplikat tetap berbunyi duplikat.

- [ ] **Step 6: Aturan #20 di CLAUDE.md**

Tambahkan aturan baru sesudah #19, dan **sunting aturan #12** dengan satu paragraf yang menyebut bahwa ketiga ballroom kini di luar jangkauan aturan lunak itu, berikut jalan pintas "memendekkan jam selesai" yang tersisa. Isi aturan barunya: kolom `cleaning_buffer_minutes` sebagai sumber kebenaran, dua lapis penegakan, larangan menyatukannya dengan `ConflictChecker`, dan larangan menyalin trait ke masing-masing halaman.

- [ ] **Step 7: Suite penuh dan commit**

```bash
php artisan test
git add app/Filament/Resources/Reservations/Concerns/ChecksCleaningBuffer.php \
        app/Filament/Resources/Reservations/Pages/CreateReservation.php \
        app/Filament/Resources/Reservations/Pages/EditReservation.php \
        CLAUDE.md tests/Feature/CleaningBufferFormTest.php
git commit -m "form: jeda bersih-bersih ditolak di kolom Jam mulai, lewat trait bersama"
```

---

## Task 29: Mesin perhitungan kalender

**Files:**
- Create: `app/Services/BallroomTimeline.php`
- Test: `tests/Feature/BallroomTimelineTest.php`

**Interfaces:**
- Consumes: `areas.cleaning_buffer_minutes` (Task 25)
- Produces:
  - `BallroomTimeline::forDate(string $date, bool $publik = false): array` — mengembalikan `['tanggal' => string, 'kolom' => array, 'blok' => array]`.
  - Tiap blok: `['reservation_id' => int, 'kolom' => int, 'rentang_kolom' => int, 'atas' => float, 'tinggi' => float, 'lebar' => float, 'geser' => float, 'jenis' => 'acara'|'bersih', 'reservasi' => ?Reservation]`.
  - `atas`, `tinggi`, `lebar`, `geser` dalam **persen**, siap dipakai langsung sebagai `style`.

Tidak ada Blade di task ini. Perhitungannya diuji sendiri lebih dulu.

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/BallroomTimelineTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Area;
use App\Models\Reservation;
use App\Services\BallroomTimeline;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BallroomTimelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
    }

    private function booking(string $area, string $mulai, string $selesai, array $lain = []): Reservation
    {
        return Reservation::factory()->create(array_merge([
            'area_id' => Area::where('name', $area)->sole()->id,
            'reservation_date' => '2026-09-11',
            'start_time' => $mulai,
            'end_time' => $selesai,
        ], $lain));
    }

    private function blok(array $hasil, string $jenis = 'acara'): array
    {
        return array_values(array_filter($hasil['blok'], fn ($b) => $b['jenis'] === $jenis));
    }

    public function test_the_three_ballrooms_are_the_columns(): void
    {
        $hasil = app(BallroomTimeline::class)->forDate('2026-09-11');

        $this->assertSame(
            ['BALLROOM 1', 'BALLROOM 2', 'GRAND BALLROOM'],
            array_column($hasil['kolom'], 'nama'),
        );
    }

    /**
     * 10:00 adalah menit ke-600 dari 1440, jadi 41,666…% dari atas.
     * Durasi tiga jam adalah 180 dari 1440, jadi 12,5% tinggi.
     */
    public function test_a_block_is_placed_by_its_minutes(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $blok = $this->blok(app(BallroomTimeline::class)->forDate('2026-09-11'))[0];

        $this->assertEqualsWithDelta(41.666, $blok['atas'], 0.01);
        $this->assertEqualsWithDelta(12.5, $blok['tinggi'], 0.01);
    }

    public function test_cleaning_bands_appear_on_both_sides(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $bersih = $this->blok(app(BallroomTimeline::class)->forDate('2026-09-11'), 'bersih');

        $this->assertCount(2, $bersih, 'Pita bersih-bersih harus ada sebelum dan sesudah acara.');
        $this->assertEqualsWithDelta(37.5, $bersih[0]['atas'], 0.01);  // 09:00
        $this->assertEqualsWithDelta(54.166, $bersih[1]['atas'], 0.01); // 13:00
    }

    public function test_grand_ballroom_spans_all_three_columns(): void
    {
        $this->booking('GRAND BALLROOM', '15:00', '17:00');

        $blok = $this->blok(app(BallroomTimeline::class)->forDate('2026-09-11'))[0];

        $this->assertSame(3, $blok['rentang_kolom']);
    }

    public function test_a_single_ballroom_does_not_span(): void
    {
        $this->booking('BALLROOM 1', '15:00', '17:00');

        $blok = $this->blok(app(BallroomTimeline::class)->forDate('2026-09-11'))[0];

        $this->assertSame(1, $blok['rentang_kolom']);
    }

    /**
     * Data lama bisa sudah tumpang tindih — aturan jeda berlaku saat menyimpan,
     * bukan saat membaca. Keduanya harus tetap tergambar; blok yang menutupi
     * blok lain membuat acara yang ada terlihat hilang.
     */
    public function test_two_overlapping_blocks_share_the_width(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');
        $this->booking('BALLROOM 1', '11:00', '12:00');

        $blok = $this->blok(app(BallroomTimeline::class)->forDate('2026-09-11'));

        $this->assertCount(2, $blok);
        $this->assertEqualsWithDelta(50.0, $blok[0]['lebar'], 0.01);
        $this->assertEqualsWithDelta(50.0, $blok[1]['lebar'], 0.01);
        $this->assertEqualsWithDelta(0.0, $blok[0]['geser'], 0.01);
        $this->assertEqualsWithDelta(50.0, $blok[1]['geser'], 0.01);
    }

    public function test_a_cancelled_booking_is_absent_from_the_public_surface(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00', [
            'status' => ReservationStatus::Cancelled->value,
        ]);

        $hasil = app(BallroomTimeline::class)->forDate('2026-09-11', publik: true);

        $this->assertSame([], $this->blok($hasil));
    }

    public function test_a_cancelled_booking_is_still_shown_to_staff(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00', [
            'status' => ReservationStatus::Cancelled->value,
        ]);

        $hasil = app(BallroomTimeline::class)->forDate('2026-09-11');

        $this->assertCount(1, $this->blok($hasil));
    }

    public function test_another_date_is_empty(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $this->assertSame([], $this->blok(app(BallroomTimeline::class)->forDate('2026-09-12')));
    }
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=BallroomTimelineTest`
Expected: FAIL — `Class "App\Services\BallroomTimeline" not found`.

- [ ] **Step 3: Implementasi**

`app/Services/BallroomTimeline.php` — perhitungannya:

- Kolom diambil dari `Area::whereNotNull('cleaning_buffer_minutes')->orderBy('id')`, **bukan** dari daftar nama. Itu yang membuat kalender ini otomatis benar kalau kelak jeda dipasang di area lain.
- `atas = menitMulai / 1440 * 100`, `tinggi = (menitSelesai − menitMulai) / 1440 * 100`.
- Reservasi tanpa `end_time` memakai `config('reservation.default_duration_minutes')`, sama seperti kedua pemeriksa.
- Pita bersih-bersih: dua blok `jenis => 'bersih'` pada `[mulai − jeda, mulai]` dan `[selesai, selesai + jeda]`, dijepit ke 0 dan 1440.
- `rentang_kolom`: sebuah blok membentang ke seluruh kolom yang id areanya ada di `occupiedAreaIds()` area blok itu — GRAND BALLROOM menutupi ketiganya, BALLROOM 1 hanya satu.
- Lebar dan geser: kelompokkan blok `acara` per kolom yang jendelanya saling tumpang tindih; tiap kelompok berisi `n` blok menghasilkan `lebar = 100 / n` dan `geser = indeks * lebar`.
- `publik: true` membuang reservasi `cancelled` **di query**, bukan di hasil — sejalan aturan #9 dan #10.

- [ ] **Step 4: Jalankan test, pastikan hijau**

Run: `php artisan test --filter=BallroomTimelineTest`
Expected: PASS (14 test)

**Koreksi saat pengerjaan (2026-09-14).** Yang terpasang berbeda dari Step 3 di atas dalam tiga hal:
1. **`rentang_kolom` TIDAK dari `occupiedAreaIds()` apa adanya.** `area_overlaps` disimpan dua arah (aturan #12), jadi `occupiedAreaIds()` milik BALLROOM 1 berisi GRAND juga — mengikuti rencana akan membuat blok BALLROOM 1 membentang tiga kolom, dan `test_a_single_ballroom_does_not_span` merah. Aturan yang terpasang: X membentang ke kolom Y bila keduanya beririsan **dan X punya lebih banyak pasangan irisan daripada Y** (GRAND dua, tiap bagian satu).
2. **`kolom` adalah indeks kolom PALING KIRI yang ditutupi**, bukan kolom area itu sendiri. GRAND ada di kolom paling kanan; bentangan tiga yang dimulai dari sana keluar dari layar.
3. **Permukaan publik membatasi kolom di query**, bukan hanya menyaring `cancelled`. Query-nya ada di service ini, bukan di controller, jadi tanpa itu `phone` dan `email` ikut dimuat (aturan #10). Daftarnya dipindah jadi `PublicCalendarController::KOLOM_PUBLIK` dan dipakai kedua halaman publik — bukan disalin.

`lebar`/`geser` persen dari bentangan blok itu sendiri; blok yang tumpang tindih dikelompokkan bila jamnya berimpit **dan** bentangan kolomnya beririsan. Pita bersih-bersih tidak dibuat untuk reservasi `cancelled`. Test tambahan: area tanpa jeda bukan kolom, durasi bawaan tanpa jam selesai, BALLROOM 2 tidak membentang, blok beda kolom tetap lebar penuh, batal tanpa pita, dan kolom pribadi tak pernah dimuat.

- [ ] **Step 5: Commit**

```bash
git add app/Services/BallroomTimeline.php tests/Feature/BallroomTimelineTest.php
git commit -m "kalender ballroom: perhitungan posisi blok dan pita bersih-bersih"
```

---

## Task 30: Penggambar dan halaman CMS

**Files:**
- Create: `resources/views/ballroom/timeline.blade.php`
- Create: `app/Filament/Pages/BallroomCalendar.php`
- Create: `resources/views/filament/pages/ballroom-calendar.blade.php`
- Modify: `app/Providers/Filament/CmsPanelProvider.php` (navigasi, bila perlu)
- Test: `tests/Feature/BallroomCalendarCmsTest.php`

**Interfaces:**
- Consumes: `BallroomTimeline::forDate()` (Task 29)
- Produces: view `ballroom.timeline` yang menerima `$timeline` (hasil `forDate()`), `$publik` (bool), dan `$hariIni` (bool); halaman `/cms/ballroom-calendar`.

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/BallroomCalendarCmsTest.php` — memeriksa: halaman terbuka untuk staf berhak; ditolak untuk yang tidak punya `Ability::ViewReservation`; label jamnya 24 jam (`assertSee('19:00')` dan `assertDontSee('7 PM')`); nama tamu muncul; remark muncul **penuh**; garis "sekarang" hanya pada hari ini.

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=BallroomCalendarCmsTest`
Expected: FAIL — halamannya belum ada.

- [ ] **Step 3: Blade penggambar**

`resources/views/ballroom/timeline.blade.php`. Yang wajib dipatuhi:

- **CSS di dalam `<style>`, nama kelas biasa, BUKAN kelas Tailwind.** Berkas ini dipakai CMS juga, dan Filament hanya memuat kelas yang dipakai view bawaannya. View ber-Tailwind akan tampil benar di `/ballroom` dan berantakan di `/cms`.
- 24 baris jam berlabel `00:00`–`23:00` ditambah garis penutup `24:00`, ditulis 24 jam (aturan #18).
- Blok diposisikan `position: absolute` dengan `top`, `height`, `width`, `left` dari nilai persen yang sudah dihitung Task 29 — **jangan menghitung ulang di Blade**.
- Blok `jenis === 'bersih'` digambar sebagai pita bergaris miring (`repeating-linear-gradient`), tanpa teks, `pointer-events: none`.
- Remark tampil **penuh** (aturan #4); blok yang isinya panjang boleh `overflow-y: auto` di dalam dirinya sendiri, tidak boleh dipotong.
- Garis merah "sekarang" hanya dirender kalau `$hariIni`, dan posisinya digerakkan dengan teknik `TodayWidget`: titik awal dari server, selisih berjalan di peramban, `Intl` dengan `timeZone: 'Asia/Jakarta'`. **Jangan `Date.now()` telanjang.**
- Penggulung dibungkus elemen ber-`overflow-y: auto` yang digulir ke 07:00 saat muat.

- [ ] **Step 4: Halaman Filament**

`app/Filament/Pages/BallroomCalendar.php` — halaman Filament v5 dengan `$view` menunjuk `filament.pages.ballroom-calendar`, judul "Kalender Ballroom", grup navigasi `Reservasi`.

Hak aksesnya lewat `canAccess()` yang mengecek `Ability::ViewReservation`, **bukan nama role** (aturan #3):

```php
    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::ViewReservation->value) ?? false;
    }
```

Tanggalnya dari query string `?tanggal=`, jatuh ke hari ini bila kosong atau tidak terbaca.

- [ ] **Step 5: Jalankan test, pastikan hijau**

Run: `php artisan test --filter=BallroomCalendarCmsTest`

- [ ] **Step 6: Permukaan keenam untuk TwentyFourHourClockTest**

Tambahkan satu test di `tests/Feature/TwentyFourHourClockTest.php` yang membuka kalender ballroom dengan booking berjam 19:00 dan memastikan layarnya berbunyi `19:00`, bukan `7 PM`. Berkas itu sudah menjaga lima permukaan lain dengan jam yang sama, dipilih justru karena angkanya berubah di format 12 jam; kalender ini jadi yang keenam.

**Koreksi saat pengerjaan (2026-09-14).**
1. **Normalisasi tanggal, geser hari, dan posisi "sekarang" pindah ke `BallroomTimeline`** (`tanggal()`, `geser()`, keluaran `hari_ini` dan `sekarang`), bukan di halaman. CMS dan halaman publik (Task 31) membaca parameter yang sama; dua salinan penjagaan berangsur berbeda. Larik (`?tanggal[]=`) dan tanggal melimpah (`2026-13-45`, `2026-02-30`) jatuh ke hari ini.
2. **Penanda garis "sekarang" adalah atribut `data-ru-bt-sekarang`, dan skripnya mencari lewat KELAS.** Nama kelas ada di `<style>` pada tanggal mana pun; kalau skrip menyebut atribut penanda, teksnya juga selalu tertulis — keduanya membuat `assertDontSee` mustahil hijau.
3. **JavaScript biasa, bukan Alpine**, karena Blade yang sama dipakai halaman publik.
4. **Rentang jam blok dirakit dalam satu ekspresi.** `{{ $mulai }}@if (...)–{{ $selesai }}@endif` terbelah penanda morph Livewire `<!--[if BLOCK]>` di halaman CMS, dan permukaan keenam `TwentyFourHourClockTest` merah. Dicatat di aturan #18 `CLAUDE.md`.
5. Test penolakan memakai role yang **boleh masuk panel tapi tanpa `ViewReservation`** — `User::canAccessPanel()` hanya memeriksa `is_active`, jadi pengguna tanpa role pun lolos pintu panel dan yang menolak memang `canAccess()`.

`BallroomCalendarCmsTest`: 11 test. `BallroomTimelineTest` +4 (tanggal, geser, sekarang).

- [ ] **Step 7: Periksa dengan mata di peramban**

Test tidak bisa membuktikan tampilan. Buka `/cms/ballroom-calendar`, pastikan: blok berada di jam yang benar, pita bersih-bersih terlihat di kedua sisi, blok GRAND membentang tiga kolom, halaman terbuka tergulir di sekitar 07:00, dan garis merah berada di jam venue yang benar.

- [ ] **Step 7: Commit**

```bash
git add resources/views/ballroom/timeline.blade.php app/Filament/Pages/BallroomCalendar.php \
        resources/views/filament/pages/ballroom-calendar.blade.php \
        app/Providers/Filament/CmsPanelProvider.php tests/Feature/BallroomCalendarCmsTest.php
git commit -m "kalender ballroom: halaman CMS dengan blok, pita bersih-bersih, dan garis jam venue"
```

---

## Task 31: Halaman publik

**Files:**
- Create: `app/Http/Controllers/BallroomCalendarController.php`
- Create: `resources/views/public/ballroom.blade.php`
- Modify: `routes/web.php`
- Modify: `CLAUDE.md`
- Test: `tests/Feature/BallroomCalendarPublicTest.php`

**Interfaces:**
- Consumes: `BallroomTimeline::forDate($date, publik: true)` (Task 29); view `ballroom.timeline` (Task 30)
- Produces: rute bernama `public.ballroom` pada `/ballroom`

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/BallroomCalendarPublicTest.php`, meniru pola `PublicCalendarTest`:

```php
    public function test_the_remaining_private_columns_are_never_even_loaded(): void
    {
        // ... buat satu booking ballroom ...

        $response = $this->get('/ballroom?tanggal=2026-09-11');

        foreach ($response->viewData('timeline')['blok'] as $blok) {
            $reservasi = $blok['reservasi'] ?? null;

            if ($reservasi === null) {
                continue;
            }

            $dimuat = array_keys($reservasi->getAttributes());

            $this->assertNotContains('phone', $dimuat, 'Nomor HP tamu ikut dimuat di halaman publik.');
            $this->assertNotContains('email', $dimuat, 'Email tamu ikut dimuat di halaman publik.');
        }
    }
```

Ditambah: halaman terbuka tanpa login (200); reservasi `cancelled` tidak muncul; `?tanggal=` yang tidak terbaca jatuh ke hari ini tanpa tumbang; nama tamu, perusahaan, PIC, pax, dan remark tampil; remark tampil penuh.

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=BallroomCalendarPublicTest`
Expected: FAIL — rute `/ballroom` belum ada (404).

- [ ] **Step 3: Controller**

`app/Http/Controllers/BallroomCalendarController.php`. Batas kolomnya ditegakkan lewat `select()` eksplisit di lapisan query — **bukan** dengan tidak menulisnya di Blade (aturan #10). Kolom yang boleh: `id`, `reservation_number`, `reservation_date`, `start_time`, `end_time`, `area_id`, `guest_name`, `company`, `pic_id`, `pax`, `pax_max`, `remark`, `status`, `event_type_id`. **`phone` dan `email` dilarang ditambahkan.**

`select()` ini hidup di dalam `BallroomTimeline` bila `publik: true` — satu tempat, bukan dua.

- [ ] **Step 4: Rute**

Di `routes/web.php`:

```php
Route::get('/ballroom', BallroomCalendarController::class)->name('public.ballroom');
```

- [ ] **Step 5: Blade publik**

`resources/views/public/ballroom.blade.php` — kerangka halaman publik (Tailwind boleh **di luar** komponen timeline), lalu `@include('ballroom.timeline', [...])` dengan `publik: true`. Navigasi kemarin/besok dan pemilih tanggal menulis ulang `?tanggal=`.

- [ ] **Step 6: Jalankan test, pastikan hijau**

Run: `php artisan test --filter=BallroomCalendarPublicTest`

**Koreksi saat pengerjaan (2026-09-14).**
1. **Daftar kolom di Step 3 TIDAK dipakai.** Daftar itu memuat `reservation_number` dan `pax_max`, yang keduanya tertutup di halaman publik `/` — `pax_max` sengaja tidak dibuka dan membukanya keputusan pemilik sistem (aturan #10, #16). Yang terpasang: `PublicCalendarController::KOLOM_PUBLIK`, konstanta yang sama dengan `/` (dibuat di Task 29), sehingga kedua halaman publik tidak pernah berbeda batas.
2. **Kedua kalender publik saling menaut** (`/` ↔ `/ballroom`); tanpa itu `/ballroom` hanya bisa dicapai oleh yang tahu alamatnya.
3. **Tautan navigasi hari ber-`rel="nofollow"`**, sama seperti tombol bulan di `/`, supaya mesin pencari tidak menelusuri tanggal tanpa ujung.

`BallroomCalendarPublicTest`: 11 test, termasuk "blok memang ada" di test kolom pribadi — tanpa itu test tersebut lolos tanpa memeriksa apa pun kalau bloknya tidak termuat.

- [ ] **Step 7: Perbarui CLAUDE.md dan PROGRESS.md**

Di `CLAUDE.md` aturan #10: tambahkan `/ballroom` sebagai permukaan publik kedua, dengan catatan bahwa kolom terlarangnya sama dan ditegakkan di tempat yang sama. Di `claude/PROGRESS.md`: tandai pekerjaan ini selesai, perbarui angka test dan commit terakhir.

- [ ] **Step 8: Suite penuh dan commit**

```bash
php artisan test
git add app/Http/Controllers/BallroomCalendarController.php \
        resources/views/public/ballroom.blade.php routes/web.php \
        CLAUDE.md claude/PROGRESS.md tests/Feature/BallroomCalendarPublicTest.php
git commit -m "kalender ballroom: halaman publik /ballroom"
```

---

## Catatan untuk yang mengerjakan

**Task 25–28 berguna sendiri tanpa 29–31.** Aturannya sudah menjaga meski kalendernya belum ada. Kalau waktu habis di tengah, berhenti sesudah Task 28 — bukan di tengah Task 30.

**Sebelum Task 30, baca `resources/views/filament/widgets/today.blade.php`.** Teknik jam venue yang dipakai garis merah sudah ada di sana, lengkap dengan alasannya. Jangan menulis ulang dengan `Date.now()`.

**Kalau seluruh suite tiba-tiba merah dengan `SQLSTATE[HY000] [2002]`,** MySQL (MAMP) mati — bukan kodenya. Kalau merah dengan error 1412 atau 1213 (deadlock), ada dua proses test berebut database yang sama; periksa `tasklist | grep php`.
