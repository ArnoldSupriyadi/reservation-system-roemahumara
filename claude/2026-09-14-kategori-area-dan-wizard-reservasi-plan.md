# Kategori Area dan Wizard Form Reservasi — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Mengelompokkan area jadi Restaurant dan Ballroom — dipakai menyaring area di form, daftar reservasi, dashboard, dan kalender publik — serta menjadikan form Create reservasi wizard tiga langkah.

**Architecture:** Kategori adalah kolom wajib `areas.category` (VARCHAR, dijaga enum `AreaCategory`) yang ditambahkan lewat satu migrasi baru; reservasi tidak menyimpan kategori dan selalu membacanya dari area. `ReservationForm` dipecah jadi tiga kelompok komponen yang dibungkus wizard di Create dan tiga bagian di Edit, dengan pemeriksaan per langkah yang memanggil trait aturan yang sudah ada.

**Tech Stack:** PHP 8.3, Laravel 12, Filament v5.7, Livewire v4.3, MySQL 5.7.24, Tailwind CSS (halaman publik), PHPUnit 11.

**Spec:** `claude/2026-09-14-kategori-area-dan-wizard-reservasi-design.md`

**Prasyarat:** Task 0–31 selesai, commit `bec3d2c`. Suite hijau di angka **541**.

## Global Constraints

Seluruh aturan `CLAUDE.md` tetap berlaku penuh. Yang paling sering tersenggol rencana ini:

- **MySQL 5.7.24.** Dilarang CTE, window function, functional index, `CHECK` constraint.
- **Test memakai MySQL** `ru_reservation_test`, bukan SQLite.
- **Jangan menyunting migrasi yang sudah jalan.** Perubahan bentuk data wajib lewat migrasi baru — deploy hanya menjalankan `migrate`, tidak pernah `db:seed`.
- **`ALTER TABLE` di dalam test merusak `RefreshDatabase`.** DDL MySQL meng-commit transaksi test secara implisit; data test bocor ke test berikutnya. Uji logika migrasi lewat method-nya, jangan memanggil `up()`/`down()` yang berisi DDL dari test.
- **Update model lewat `$model->save()`**, bukan `Model::where()->update()` (aturan #2).
- **Penyimpanan reservasi wajib lewat `ReservationWriter`** (aturan #5). Tidak ada perubahan pada writer, `ConflictChecker`, `CleaningBufferChecker` di rencana ini.
- **Cek `Ability`, bukan nama role** (aturan #3).
- **Remark tampil penuh** (aturan #4). Kolom tabel baru adalah kolom biasa, **bukan komponen layout**.
- **Kolom publik lewat `PublicCalendarController::KOLOM_PUBLIK`** — tidak diubah (aturan #10). Reservasi `cancelled` tidak tampil di publik (aturan #9).
- **Jam selalu 24 jam** lewat `App\Support\Jam` (aturan #17, #18). Rentang jam di Blade Livewire dirakit **satu ekspresi** (aturan #18).
- **API Filament v5**: `Filament\Schemas\Schema`, `Filament\Schemas\Components\{Section, Wizard\Step}`, `Filament\Actions\*`.
- **Kategori**: `restaurant` = VIP 1, VIP 2, FOYE, INDOOR, SOFA, KORIDOR, OUTDOOR; `ballroom` = BALLROOM 1, BALLROOM 2, GRAND BALLROOM.
- **Kategori tidak menggantikan jeda.** Jangan menurunkan jeda atau kolom kalender ballroom dari kategori (aturan #20).

Jalankan `php artisan test` sampai hijau sebelum tiap commit. MySQL (MAMP) harus hidup. Jangan menjalankan dua suite bersamaan — keduanya berebut database test.

---

## Task 32: Kategori pada area

**Files:**
- Create: `app/Enums/AreaCategory.php`
- Create: `database/migrations/2026_09_14_000001_add_category_to_areas_table.php`
- Modify: `app/Models/Area.php`
- Modify: `database/seeders/MasterSeeder.php`
- Modify: `app/Filament/Resources/Areas/AreaResource.php`
- Modify: `database/factories/ReservationFactory.php:37-38`
- Modify: 18 berkas test (daftar di Step 7)
- Modify: `CLAUDE.md` (aturan #21)
- Test: `tests/Feature/AreaCategoryTest.php`

**Interfaces:**
- Consumes: tidak ada
- Produces:
  - `enum App\Enums\AreaCategory: string implements HasLabel, HasColor` dengan case `Restaurant = 'restaurant'`, `Ballroom = 'ballroom'`; `getLabel(): string` (`'Restaurant'`/`'Ballroom'`), `getColor(): string` (`'info'`/`'primary'`).
  - `Area::$category` bertipe `AreaCategory` (cast), wajib.
  - `Area::scopeInCategory(Builder $query, AreaCategory|string $category): void`.
  - Migrasi dengan konstanta publik `KATEGORI` (nama → nilai) dan method publik `periksaNama(): void`, `isiKategori(): void`.

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/AreaCategoryTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Enums\AreaCategory;
use App\Filament\Resources\Areas\Pages\ManageAreas;
use App\Models\Area;
use App\Models\User;
use Database\Seeders\MasterSeeder;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AreaCategoryTest extends TestCase
{
    use RefreshDatabase;

    private const RESTAURANT = ['VIP 1', 'VIP 2', 'FOYE', 'INDOOR', 'SOFA', 'KORIDOR', 'OUTDOOR'];

    private const BALLROOM = ['BALLROOM 1', 'BALLROOM 2', 'GRAND BALLROOM'];

    /**
     * Migrasinya di-require, bukan dijalankan: up() dan down() berisi ALTER
     * TABLE, dan DDL MySQL meng-commit transaksi RefreshDatabase — data test ini
     * akan bocor ke test lain. Yang diuji method logikanya.
     */
    private function migrasi(): object
    {
        return require database_path('migrations/2026_09_14_000001_add_category_to_areas_table.php');
    }

    public function test_the_enum_speaks_the_labels_staff_read(): void
    {
        $this->assertSame('Restaurant', AreaCategory::Restaurant->getLabel());
        $this->assertSame('Ballroom', AreaCategory::Ballroom->getLabel());
    }

    public function test_the_master_seeder_gives_every_area_its_category(): void
    {
        $this->seed(MasterSeeder::class);

        foreach (self::RESTAURANT as $nama) {
            $this->assertSame(AreaCategory::Restaurant, Area::where('name', $nama)->sole()->category, $nama);
        }

        foreach (self::BALLROOM as $nama) {
            $this->assertSame(AreaCategory::Ballroom, Area::where('name', $nama)->sole()->category, $nama);
        }
    }

    /**
     * Seeder dan migrasi punya daftar sendiri-sendiri (yang satu untuk
     * pemasangan baru, yang lain untuk server hidup). Test ini menjaga keduanya
     * tidak berangsur berbeda.
     */
    public function test_the_migration_and_the_seeder_agree(): void
    {
        $this->seed(MasterSeeder::class);

        $dariSeeder = Area::query()->orderBy('name')->get()
            ->mapWithKeys(fn (Area $area) => [$area->name => $area->category->value])
            ->all();

        $dariMigrasi = $this->migrasi()::KATEGORI;
        ksort($dariMigrasi);

        $this->assertSame($dariMigrasi, $dariSeeder);
    }

    /** Langkah data migrasi: server yang sudah hidup mendapat kategori yang benar. */
    public function test_the_data_step_fills_every_known_area(): void
    {
        foreach ([...self::RESTAURANT, ...self::BALLROOM] as $nama) {
            // Sengaja semuanya diawali Restaurant, supaya yang ballroom
            // benar-benar harus diubah oleh migrasinya.
            Area::create(['name' => $nama, 'category' => AreaCategory::Restaurant]);
        }

        $this->migrasi()->isiKategori();

        foreach (self::BALLROOM as $nama) {
            $this->assertSame(AreaCategory::Ballroom, Area::where('name', $nama)->sole()->category, $nama);
        }

        $this->assertSame(AreaCategory::Restaurant, Area::where('name', 'VIP 1')->sole()->category);
    }

    /**
     * Nama yang tidak dikenal menghentikan migrasi SEBELUM apa pun ditulis —
     * menganggapnya restoran diam-diam adalah salah klasifikasi yang tidak
     * pernah ketahuan.
     */
    public function test_an_unknown_area_name_stops_the_migration(): void
    {
        Area::create(['name' => 'VIP 1', 'category' => AreaCategory::Restaurant]);
        Area::create(['name' => 'GUDANG BELAKANG', 'category' => AreaCategory::Restaurant]);

        try {
            $this->migrasi()->periksaNama();
            $this->fail('Migrasi seharusnya berhenti karena GUDANG BELAKANG tidak dikenal.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('GUDANG BELAKANG', $e->getMessage());
        }
    }

    public function test_the_database_refuses_an_area_without_a_category(): void
    {
        $this->expectException(QueryException::class);

        DB::table('areas')->insert([
            'name' => 'TANPA KATEGORI',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_the_in_category_scope_filters_areas(): void
    {
        $this->seed(MasterSeeder::class);

        $this->assertSame(
            self::BALLROOM,
            Area::query()->inCategory(AreaCategory::Ballroom)->orderBy('id')->pluck('name')->all(),
        );
        $this->assertSame(
            self::RESTAURANT,
            Area::query()->inCategory('restaurant')->orderBy('id')->pluck('name')->all(),
        );
    }

    public function test_the_area_form_requires_a_category(): void
    {
        $this->masukSebagaiAdmin();

        Livewire::test(ManageAreas::class)
            ->callAction('create', ['name' => 'TERAS', 'is_active' => true, 'category' => null])
            ->assertHasActionErrors(['category' => 'required']);

        Livewire::test(ManageAreas::class)
            ->callAction('create', ['name' => 'TERAS', 'is_active' => true, 'category' => 'restaurant'])
            ->assertHasNoActionErrors();

        $this->assertSame(AreaCategory::Restaurant, Area::where('name', 'TERAS')->sole()->category);
    }

    public function test_the_area_table_shows_the_category(): void
    {
        $this->masukSebagaiAdmin();
        $this->seed(MasterSeeder::class);

        Livewire::test(ManageAreas::class)
            ->assertTableColumnExists('category')
            ->assertSee('Ballroom')
            ->assertSee('Restaurant');
    }

    private function masukSebagaiAdmin(): void
    {
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel('cms');
        $this->actingAs(User::factory()->admin()->create());
    }
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=AreaCategoryTest`
Expected: FAIL — `Class "App\Enums\AreaCategory" not found`.

- [ ] **Step 3: Enum**

`app/Enums/AreaCategory.php`:

```php
<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Pengelompokan area untuk staf: restoran atau ballroom.
 *
 * Disimpan sebagai VARCHAR di areas.category, BUKAN ENUM MySQL — ENUM menuntut
 * ALTER TABLE setiap kali nilai bertambah dan diam-diam jadi VARCHAR kalau
 * diubah lewat ->change() (aturan #19).
 *
 * TIDAK menentukan jeda bersih-bersih. Jeda tetap dari
 * areas.cleaning_buffer_minutes (aturan #20); jangan menurunkannya dari sini.
 */
enum AreaCategory: string implements HasColor, HasLabel
{
    case Restaurant = 'restaurant';
    case Ballroom = 'ballroom';

    public function getLabel(): string
    {
        return match ($this) {
            self::Restaurant => 'Restaurant',
            self::Ballroom => 'Ballroom',
        };
    }

    /**
     * Bukan success/warning/danger: warna itu sudah dipakai status reservasi,
     * dan kategori yang berwarna sama dengan status akan terbaca sebagai status.
     */
    public function getColor(): string
    {
        return match ($this) {
            self::Restaurant => 'info',
            self::Ballroom => 'primary',
        };
    }
}
```

- [ ] **Step 4: Migrasi**

`database/migrations/2026_09_14_000001_add_category_to_areas_table.php`:

```php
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
```

- [ ] **Step 5: Model `Area`**

Di `app/Models/Area.php`, tambahkan import `use App\Enums\AreaCategory;`, lalu:

```php
    protected $fillable = ['name', 'category', 'photo_path', 'is_active', 'cleaning_buffer_minutes'];

    protected function casts(): array
    {
        return [
            'category' => AreaCategory::class,
            'is_active' => 'boolean',
            'cleaning_buffer_minutes' => 'integer',
        ];
    }

    /**
     * Area dalam satu kategori. Satu tempat untuk form, tabel, widget, dan
     * kalender publik — bukan empat where() yang berangsur berbeda.
     */
    public function scopeInCategory(Builder $query, AreaCategory|string $category): void
    {
        $nilai = $category instanceof AreaCategory ? $category->value : $category;

        $query->where($query->qualifyColumn('category'), $nilai);
    }
```

- [ ] **Step 6: `MasterSeeder`**

Di `database/seeders/MasterSeeder.php`, tambahkan konstanta di sebelah `JEDA`:

```php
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
```

Ganti perulangan pembuat area di `run()`:

```php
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
```

- [ ] **Step 7: Factory dan test yang membuat area**

Kolomnya wajib, jadi setiap pembuatan area harus membawa kategori. Tambahkan `'category' => 'restaurant'` atau `'category' => 'ballroom'` ke array pertama `Area::create([...])` pada baris berikut. Aturannya: nama `BALLROOM 1`, `BALLROOM 2`, `GRAND BALLROOM`, `ALL BALLROOM`, `BALLROOM 3`, `BALLROOM 4` → `ballroom`; semua nama lain → `restaurant`.

| Berkas | Baris |
|---|---|
| `database/factories/ReservationFactory.php` | 38 (`AREA UJI`) |
| `tests/Feature/CleaningBufferColumnTest.php` | 89, 136, 137 (ballroom), 153 (ballroom), 174 |
| `tests/Feature/AreaPhotoTest.php` | 151, 160, 176, 192, 218, 240, 281, 302, 324, 351, 382, 403, 425, 457 |
| `tests/Feature/ConflictCheckerTest.php` | 24, 90, 131 (ballroom), 132 (ballroom), 133 (ballroom) |
| `tests/Feature/AreaNameMigrationTest.php` | 39, 131 — nama di dalam perulangan: pakai `'category' => str_contains($nama, 'BALLROOM') ? 'ballroom' : 'restaurant'` |
| `tests/Feature/ReservationNumberTest.php` | 33 |
| `tests/Feature/ReservationModelTest.php` | 44 |
| `tests/Feature/ReservationMenuTest.php` | 34 |
| `tests/Feature/ReservationFilamentTest.php` | 43, 178, 299 |
| `tests/Feature/MasterSeederTest.php` | 85, 86 |
| `tests/Feature/ReservationWriterTest.php` | 35 |
| `tests/Feature/MasterCrudTest.php` | 53, 68, 84, 94, 95 |
| `tests/Feature/ReservationValidationTest.php` | 41 |
| `tests/Feature/MasterResourceTest.php` | 73 |
| `tests/Feature/PublicCalendarTest.php` | 35 |
| `tests/Feature/ReservationDetailTest.php` | 40 |
| `tests/Feature/ReservationPdfTest.php` | 39 |
| `tests/Feature/ReservationsTableTest.php` | 44, 45 |

Contoh: `Area::create(['name' => 'VIP 1'])` → `Area::create(['name' => 'VIP 1', 'category' => 'restaurant'])`.

Test yang memanggil aksi `create` di `ManageAreas` tanpa `category` (`MasterCrudTest::test_a_master_name_is_stored_in_upper_case` baris 44–46 dan `test_a_duplicate_master_name_is_refused` baris 55–57) ditambah `'category' => 'restaurant'` di data aksinya.

Setelah itu, cari yang tertinggal:

Run: `grep -rn "Area::create(" tests database | grep -v "category"`
Expected: tidak ada keluaran. (Mencari semua `Area::create(` yang tidak menyebut `category`, termasuk yang berkunci lebih dari satu seperti `['name' => 'VIP 3', 'is_active' => true]`.)

- [ ] **Step 8: `/cms/areas`**

Di `app/Filament/Resources/Areas/AreaResource.php`, tambahkan import `use App\Enums\AreaCategory;` dan `use Filament\Forms\Components\Select;`.

Di `form()`, sesudah `TextInput::make('name')`:

```php
            // Wajib: area tanpa kategori tidak muncul di saringan form reservasi
            // mana pun, jadi hilang dari form tanpa tanda (aturan #21).
            Select::make('category')
                ->label('Kategori')
                ->options(AreaCategory::class)
                ->required()
                ->native(false),
```

Di `table()`, sesudah `TextColumn::make('name')`:

```php
                TextColumn::make('category')
                    ->label('Kategori')
                    ->badge()
                    ->extraHeaderAttributes(['style' => 'width:1%; white-space:nowrap'])
                    ->extraCellAttributes(['style' => 'width:1%; white-space:nowrap']),
```

- [ ] **Step 9: Aturan #21 di `CLAUDE.md`**

Tambahkan sesudah aturan #20:

```markdown
21. **Kategori menempel di area, bukan di reservasi.** `areas.category` wajib
    (`NOT NULL`, tanpa default), `VARCHAR(20)` yang dijaga enum
    `App\Enums\AreaCategory` — `restaurant` atau `ballroom`. Reservasi TIDAK
    menyimpan kategori; ia selalu dibaca dari areanya, sehingga reservasi
    "Ballroom" di FOYE mustahil terbentuk. Area wajib (aturan #12), jadi tidak
    ada keadaan yang butuh kategori tanpa area.

    **Tidak ada nilai bawaan**, dan itu disengaja: ballroom baru yang lupa diisi
    akan tercatat restoran tanpa ada yang tahu. **Bukan ENUM MySQL** (aturan #19).
    **Kategori tidak menentukan jeda** — jeda tetap dari `cleaning_buffer_minutes`
    (aturan #20); ballroom baru tidak otomatis berjeda, VIP yang butuh jeda tidak
    perlu jadi Ballroom.

    Daftar nama → kategori ada di **dua** tempat yang sengaja dijaga sejalan:
    `MasterSeeder::KATEGORI` (pemasangan baru) dan konstanta `KATEGORI` di migrasi
    `2026_09_14_000001` (server hidup). `AreaCategoryTest` menjaganya. Nama yang
    tidak dikenal **melempar** di keduanya.

    **Perubahan bentuk data master selalu lewat migrasi BARU.** Jangan menyunting
    migrasi yang sudah jalan: ia tidak dijalankan ulang di server, kolomnya tidak
    pernah muncul, dan test tetap hijau karena database test dibangun dari nol.
    Dan **jangan memanggil `up()`/`down()` migrasi berisi DDL dari test** — DDL
    MySQL meng-commit transaksi `RefreshDatabase`; uji method logikanya.
```

- [ ] **Step 10: Jalankan test, pastikan hijau**

Run: `php artisan test --filter=AreaCategoryTest`
Expected: PASS (9 test)

Lalu seluruh suite: `php artisan test` — Expected: PASS, 550.

- [ ] **Step 11: Commit**

```bash
git add app/Enums/AreaCategory.php database/migrations/2026_09_14_000001_add_category_to_areas_table.php \
        app/Models/Area.php database/seeders/MasterSeeder.php app/Filament/Resources/Areas/AreaResource.php \
        database/factories/ReservationFactory.php tests/ CLAUDE.md
git commit -m "area: kategori Restaurant/Ballroom, wajib, lewat satu migrasi baru"
```

Periksa `git diff --cached --stat` sebelum commit: yang masuk hanya berkas di atas.

---

## Task 33: Pilihan Kategori di form reservasi

**Files:**
- Modify: `app/Filament/Resources/Reservations/Schemas/ReservationForm.php`
- Test: `tests/Feature/ReservationCategoryFieldTest.php`

**Interfaces:**
- Consumes: `AreaCategory`, `Area::scopeInCategory()` (Task 32)
- Produces: field form `kategori` (`ToggleButtons`, `dehydrated(false)`); `area_id` bergantung padanya. Tidak ada kolom baru di `reservations`.

**Jebakan yang harus diketahui.** Field yang `disabled()` **tidak ikut disimpan** Filament, dan `Select` menolak nilai di luar opsinya. Test lama (79 pemanggilan Create/Edit di 14 berkas) mengisi `area_id` tanpa `kategori`. Karena itu `area_id` punya `afterStateUpdated` yang **mengisi kategori dari area** — bagi staf tidak terasa (Area terkunci sampai kategori dipilih), tapi isian lewat kode tetap konsisten. Step 4 memverifikasinya.

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/ReservationCategoryFieldTest.php`:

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
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ReservationCategoryFieldTest extends TestCase
{
    use RefreshDatabase;

    private User $staf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(MasterSeeder::class);
        Filament::setCurrentPanel('cms');

        $this->staf = User::factory()->create();
        $this->staf->assignRole('staff');
        $this->actingAs($this->staf);
    }

    private function area(string $nama): Area
    {
        return Area::where('name', $nama)->sole();
    }

    /** @return list<string> */
    private function namaOpsiArea($halaman): array
    {
        $nama = [];

        $halaman->assertFormFieldExists('area_id', function (Select $field) use (&$nama): bool {
            $nama = array_values($field->getOptions());

            return true;
        });

        return $nama;
    }

    public function test_the_area_is_locked_until_a_category_is_chosen(): void
    {
        Livewire::test(CreateReservation::class)
            ->assertFormFieldDisabled('area_id');
    }

    public function test_ballroom_lists_only_the_ballrooms(): void
    {
        $halaman = Livewire::test(CreateReservation::class)->fillForm(['kategori' => 'ballroom']);

        $this->assertSame(['BALLROOM 1', 'BALLROOM 2', 'GRAND BALLROOM'], $this->namaOpsiArea($halaman));
    }

    public function test_restaurant_lists_the_restaurant_areas_including_vip(): void
    {
        $halaman = Livewire::test(CreateReservation::class)->fillForm(['kategori' => 'restaurant']);

        $this->assertSame(
            ['VIP 1', 'VIP 2', 'FOYE', 'INDOOR', 'SOFA', 'KORIDOR', 'OUTDOOR'],
            $this->namaOpsiArea($halaman),
        );
    }

    /**
     * Mengganti kategori mengosongkan area yang tidak cocok — tanpa itu
     * BALLROOM 1 tetap terpilih di bawah kategori Restaurant.
     */
    public function test_switching_category_clears_an_area_that_no_longer_fits(): void
    {
        Livewire::test(CreateReservation::class)
            ->fillForm(['kategori' => 'ballroom', 'area_id' => $this->area('BALLROOM 1')->id])
            ->fillForm(['kategori' => 'restaurant'])
            ->assertFormSet(['area_id' => null]);
    }

    /** Isian area lewat kode ikut mengisi kategorinya, sehingga Area tidak terkunci. */
    public function test_choosing_an_area_fills_its_category(): void
    {
        Livewire::test(CreateReservation::class)
            ->fillForm(['area_id' => $this->area('GRAND BALLROOM')->id])
            ->assertFormSet(['kategori' => 'ballroom']);
    }

    public function test_the_edit_page_derives_the_category_from_the_area(): void
    {
        $reservasi = Reservation::factory()->create([
            'area_id' => $this->area('BALLROOM 2')->id,
            'pic_id' => $this->staf->id,
        ]);

        Livewire::test(EditReservation::class, ['record' => $reservasi->getKey()])
            ->assertFormSet(['kategori' => 'ballroom']);
    }

    /** Kategori tidak disimpan: reservasi tidak punya kolomnya, dan tetap tersimpan. */
    public function test_the_category_is_not_stored_on_the_reservation(): void
    {
        $this->assertFalse(Schema::hasColumn('reservations', 'category'));

        Livewire::test(CreateReservation::class)
            ->fillForm([
                'reservation_date' => '2026-10-05',
                'guest_name' => 'Bapak Kategori',
                'phone' => '08123456789',
                'pic_id' => $this->staf->id,
                'kategori' => 'restaurant',
                'area_id' => $this->area('FOYE')->id,
                'start_time' => '12.00',
                'pax' => 10,
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('FOYE', Reservation::where('guest_name', 'Bapak Kategori')->sole()->area->name);
    }
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=ReservationCategoryFieldTest`
Expected: FAIL — field `kategori` belum ada, `area_id` tidak terkunci.

- [ ] **Step 3: Field Kategori dan Area yang tersaring**

Di `ReservationForm.php`, tambahkan import:

```php
use App\Enums\AreaCategory;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Set;
```

Ganti blok `Select::make('area_id')` (baris 107–118) dengan:

```php
                    /*
                     * Penyaring, bukan isian. Kategori reservasi TIDAK disimpan —
                     * ia selalu dibaca dari areanya (aturan #21) — jadi field ini
                     * dehydrated(false). Awalnya kosong, bukan Restaurant: bawaan
                     * Restaurant membuat reservasi ballroom yang tergesa-gesa lebih
                     * mudah salah area.
                     */
                    ToggleButtons::make('kategori')
                        ->label('Kategori')
                        ->options(AreaCategory::class)
                        ->inline()
                        ->live()
                        ->dehydrated(false)
                        ->afterStateHydrated(function (ToggleButtons $component, ?Reservation $record): void {
                            $component->state($record?->area?->category?->value);
                        })
                        // Area yang sudah dipilih tapi bukan kategori baru dikosongkan;
                        // tanpa itu BALLROOM 1 tetap terpilih di bawah Restaurant.
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                            $area = self::cariArea($get('area_id'));

                            if ($area !== null && $area->category?->value !== $state) {
                                $set('area_id', null);
                            }
                        }),

                    // Wajib. Area yang kosong membuat ConflictChecker melewati
                    // baris ini sepenuhnya, sehingga kewajiban menjelaskan bentrok
                    // di Remark bisa dihindari hanya dengan tidak mengisi area.
                    //
                    // ->live() ada demi pratinjau foto di bawahnya.
                    //
                    // Terkunci sampai kategori dipilih. PERHATIKAN: field disabled
                    // tidak ikut disimpan Filament. afterStateUpdated di bawah mengisi
                    // kategori dari area, sehingga isian lewat kode (test, dan apa pun
                    // yang mengisi area_id langsung) tidak kehilangan areanya.
                    Select::make('area_id')
                        ->label('Area')
                        ->required()
                        ->live()
                        ->disabled(fn (Get $get): bool => blank($get('kategori')))
                        ->hint(fn (Get $get): ?string => blank($get('kategori')) ? 'Pilih kategori dulu' : null)
                        ->options(fn (Get $get): array => blank($get('kategori'))
                            ? []
                            : Area::query()->active()->inCategory($get('kategori'))->orderBy('id')->pluck('name', 'id')->all())
                        ->afterStateUpdated(function (mixed $state, Get $get, Set $set): void {
                            $kategori = self::cariArea($state)?->category?->value;

                            if ($kategori !== null && $get('kategori') !== $kategori) {
                                $set('kategori', $kategori);
                            }
                        }),
```

Di bawah method `fotoArea()`, tambahkan:

```php
    /**
     * Area dari id state form. Livewire mengirim id sebagai string, dan
     * kosongnya bisa null maupun ''.
     */
    private static function cariArea(mixed $areaId): ?Area
    {
        return blank($areaId) ? null : Area::find($areaId);
    }
```

- [ ] **Step 4: Jalankan test baru, lalu seluruh test form yang lama**

Run: `php artisan test --filter=ReservationCategoryFieldTest`
Expected: PASS (7 test)

Run: `php artisan test --filter="ReservationFilamentTest|ReservationValidationTest|CleaningBufferFormTest|AreaPhotoTest|TimeFieldHelpersTest|OperatingHoursTest|PaxRangeTest|ReservationResourceTest|ReservationDetailTest|ReservationNumberUiTest|NewRoleEndToEndTest|JamCastTest|MenuQueryTest|MasterCrudTest"`
Expected: PASS.

**Kalau test lama merah karena `area_id` hilang atau "The selected area is invalid"**, berarti `fillForm` tidak memicu `afterStateUpdated` pada `area_id`. Jangan melonggarkan penguncian. Tambahkan `'kategori' => 'restaurant'` (atau `'ballroom'` untuk area ballroom) ke data form di test yang merah, **sebelum** `area_id` dalam array, lalu jalankan ulang. Catat di bagian "Catatan untuk yang mengerjakan" di bawah bahwa jalan cadangan ini dipakai.

- [ ] **Step 5: Suite penuh**

Run: `php artisan test` — Expected: PASS, 557.

- [ ] **Step 6: Commit**

```bash
git add app/Filament/Resources/Reservations/Schemas/ReservationForm.php tests/Feature/ReservationCategoryFieldTest.php
git commit -m "form reservasi: pilihan Kategori menyaring daftar Area"
```

Kalau Step 4 memakai jalan cadangan, sertakan berkas test yang diubah.

---

## Task 34: Wizard di Create, tiga bagian di Edit

**Files:**
- Modify: `app/Filament/Resources/Reservations/Schemas/ReservationForm.php`
- Modify: `app/Filament/Resources/Reservations/Pages/CreateReservation.php`
- Modify: `app/Filament/Resources/Reservations/Concerns/ChecksAreaConflicts.php`
- Modify: `CLAUDE.md`
- Test: `tests/Feature/ReservationWizardTest.php`

**Interfaces:**
- Consumes: field `kategori` (Task 33); `ChecksCleaningBuffer::requireCleaningBuffer(array $data, ?int $ignoreId = null): void`; `ReservationWriter::findDuplicate(array $data, ?int $ignoreId = null): ?Reservation`; `ReservationInput::normalize(array $data): array`
- Produces:
  - `ReservationForm::jadwalDanTempat(): array`, `ReservationForm::tamu(): array`, `ReservationForm::menuDanCatatan(): array`, `ReservationForm::ringkasan(): array`, `ReservationForm::tersembunyi(): array` — masing-masing daftar komponen.
  - `ChecksAreaConflicts::warnAboutConflictsBeforeRemark(array $data, ?int $ignoreId = null): void`.
  - `CreateReservation` memakai `HasWizard`, langkah berlabel `Jadwal & tempat`, `Tamu`, `Menu & catatan`.

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/ReservationWizardTest.php`:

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
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ReservationWizardTest extends TestCase
{
    use RefreshDatabase;

    private User $staf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(MasterSeeder::class);
        Filament::setCurrentPanel('cms');

        $this->staf = User::factory()->create(['name' => 'Ratna PIC']);
        $this->staf->assignRole('staff');
        $this->actingAs($this->staf);
    }

    private function area(string $nama): Area
    {
        return Area::where('name', $nama)->sole();
    }

    private function acara(string $area, string $mulai, ?string $selesai, string $tamu = 'Ibu Sari'): Reservation
    {
        return Reservation::factory()->create([
            'area_id' => $this->area($area)->id,
            'reservation_date' => '2026-10-05',
            'start_time' => $mulai,
            'end_time' => $selesai,
            'guest_name' => $tamu,
            'pic_id' => $this->staf->id,
        ]);
    }

    private function jadwal(string $kategori, string $area, string $mulai, ?string $selesai = null): array
    {
        return [
            'reservation_date' => '2026-10-05',
            'kategori' => $kategori,
            'area_id' => $this->area($area)->id,
            'start_time' => $mulai,
            'has_end_time' => $selesai !== null,
            'end_time' => $selesai,
            'pax' => 40,
        ];
    }

    private function tamu(string $nama = 'Bapak Budi'): array
    {
        return [
            'guest_name' => $nama,
            'phone' => '08123456789',
            'pic_id' => $this->staf->id,
            'idempotency_key' => (string) Str::uuid(),
        ];
    }

    public function test_create_is_a_three_step_wizard(): void
    {
        Livewire::test(CreateReservation::class)
            ->assertWizardStepExists(3)
            ->assertSee('Jadwal & tempat')
            ->assertSee('Tamu')
            ->assertSee('Menu & catatan');
    }

    /**
     * Jeda ballroom ditolak saat "Berikutnya" di langkah 1, errornya di Jam mulai
     * DI LANGKAH ITU — bukan baru saat Simpan di langkah 3, tempat errornya tidak
     * terlihat.
     */
    public function test_step_one_holds_on_a_cleaning_buffer_violation(): void
    {
        $this->acara('BALLROOM 1', '10:00', '13:00');

        Livewire::test(CreateReservation::class)
            ->fillForm($this->jadwal('ballroom', 'BALLROOM 1', '13.00', '15.00'))
            ->goToNextWizardStep()
            ->assertHasFormErrors(['start_time'])
            ->assertWizardCurrentStep(1);
    }

    /** Rentang yang diketik di satu kolom dinormalkan dulu, baru diperiksa. */
    public function test_a_typed_range_is_normalised_before_the_step_check(): void
    {
        $this->acara('BALLROOM 1', '10:00', '13:00');

        Livewire::test(CreateReservation::class)
            ->fillForm($this->jadwal('ballroom', 'BALLROOM 1', '13.00-15.00'))
            ->goToNextWizardStep()
            ->assertHasFormErrors(['start_time'])
            ->assertWizardCurrentStep(1);

        Livewire::test(CreateReservation::class)
            ->fillForm($this->jadwal('ballroom', 'BALLROOM 1', '14.00-16.00'))
            ->goToNextWizardStep()
            ->assertHasNoFormErrors()
            ->assertWizardCurrentStep(2);
    }

    /**
     * Bentrok area biasa hanya peringatan di langkah 1 — Remark baru ada di
     * langkah 3, jadi menolaknya di sini menyuruh staf mengisi kolom yang belum
     * terlihat.
     */
    public function test_an_ordinary_area_conflict_only_warns_on_step_one(): void
    {
        $this->acara('VIP 1', '12:00', '14:00');

        Livewire::test(CreateReservation::class)
            ->fillForm($this->jadwal('restaurant', 'VIP 1', '12.00', '14.00'))
            ->goToNextWizardStep()
            ->assertHasNoFormErrors()
            ->assertWizardCurrentStep(2)
            ->assertNotified();
    }

    public function test_step_two_holds_on_an_exact_duplicate(): void
    {
        $this->acara('VIP 1', '12:00', null, 'Ibu Sari');

        Livewire::test(CreateReservation::class)
            ->fillForm($this->jadwal('restaurant', 'VIP 1', '12.00'))
            ->goToNextWizardStep()
            ->fillForm($this->tamu('Ibu Sari'))
            ->goToNextWizardStep()
            ->assertHasFormErrors(['guest_name'])
            ->assertWizardCurrentStep(2);
    }

    public function test_the_whole_wizard_saves_through_the_writer(): void
    {
        Livewire::test(CreateReservation::class)
            ->fillForm($this->jadwal('ballroom', 'GRAND BALLROOM', '18.00', '21.00'))
            ->goToNextWizardStep()
            ->fillForm($this->tamu('Keluarga Wijaya'))
            ->goToNextWizardStep()
            ->fillForm(['remark' => 'Dekor putih.'])
            ->call('create')
            ->assertHasNoFormErrors();

        $tersimpan = Reservation::where('guest_name', 'Keluarga Wijaya')->sole();
        $this->assertSame('GRAND BALLROOM', $tersimpan->area->name);
        $this->assertSame('18:00', (string) $tersimpan->start_time);
        $this->assertNotNull($tersimpan->reservation_number);
    }

    /** Ringkasan di langkah 3: satu teks utuh, termasuk rentang jam (aturan #18). */
    public function test_step_three_summarises_the_booking(): void
    {
        Livewire::test(CreateReservation::class)
            ->fillForm($this->jadwal('ballroom', 'BALLROOM 2', '19.00', '21.30'))
            ->goToNextWizardStep()
            ->fillForm($this->tamu('Keluarga Wijaya'))
            ->goToNextWizardStep()
            ->assertWizardCurrentStep(3)
            ->assertSee('19:00–21:30')
            ->assertSee('BALLROOM 2 · Ballroom')
            ->assertSee('Keluarga Wijaya');
    }

    public function test_edit_shows_the_three_sections_without_a_wizard(): void
    {
        $reservasi = $this->acara('FOYE', '12:00', null);

        Livewire::test(EditReservation::class, ['record' => $reservasi->getKey()])
            ->assertSee('Jadwal & tempat')
            ->assertSee('Tamu')
            ->assertSee('Menu & catatan')
            ->fillForm(['pax' => 55])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(55, $reservasi->fresh()->pax);
    }
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=ReservationWizardTest`
Expected: FAIL — halaman Create belum punya wizard.

- [ ] **Step 3: Pecah `ReservationForm` jadi kelompok**

Di `ReservationForm.php`:

1. Pindahkan komponen dari `configure()` ke lima method statis publik, **tanpa mengubah isi komponennya**:
   - `jadwalDanTempat(): array` — `reservation_date`, `kategori`, `area_id`, `View::make('filament.area-photo')`, `start_time`, `has_end_time`, `end_time`, `event_type_id`, `pax`, `pax_max` (urutan ini).
   - `tamu(): array` — `reservation_number_display`, `guest_name`, `company`, `phone`, `email`, `pic_id`, `status`. Keterangan `reservation_number_display` **tetap ada** seperti sekarang (di Create berbunyi "Dibuat otomatis setelah disimpan"); spec 4.2 menyebut nomor "hanya di judul halaman Edit", tapi keterangan ini sudah ada sebelum v4 dan tidak diubah.
   - `menuDanCatatan(): array` — `Repeater::make('menu_items')` dan `Textarea::make('remark')`.
   - `tersembunyi(): array` — `Hidden::make('idempotency_key')`.
   - `ringkasan(): array` — lihat di bawah.
2. Ganti `configure()` dengan:

```php
    /**
     * Dipakai halaman Edit (dan sebagai form resource). Tiga bagian berurutan
     * dengan isi yang SAMA dengan langkah wizard di CreateReservation — yang
     * berbeda hanya wadahnya, bukan isi atau aturannya.
     */
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Jadwal & tempat')->columns(2)->schema(self::jadwalDanTempat()),
            Section::make('Tamu')->columns(2)->schema(self::tamu()),
            Section::make('Menu & catatan')->schema(self::menuDanCatatan()),
            ...self::tersembunyi(),
        ]);
    }
```

3. Tambahkan:

```php
    /**
     * Ringkasan sebelum Simpan, hanya di wizard.
     *
     * Satu teks utuh per baris, dirakit di PHP — rentang jam yang dipecah @if di
     * Blade Livewire terbelah penanda morph (aturan #18).
     */
    public static function ringkasan(): array
    {
        return [
            Placeholder::make('ringkasan')
                ->label('Ringkasan')
                ->columnSpanFull()
                ->content(function (Get $get): HtmlString {
                    $jam = TimeInput::split($get('start_time'));
                    $selesai = TimeInput::normalize($get('end_time')) ?? $jam['end'];
                    $area = self::cariArea($get('area_id'));
                    $pax = (int) $get('pax_max') > 0 ? $get('pax').'–'.$get('pax_max') : $get('pax');

                    $baris = [
                        'Tanggal: '.(filled($get('reservation_date'))
                            ? \Carbon\CarbonImmutable::parse($get('reservation_date'))->translatedFormat('l, j F Y')
                            : '—'),
                        'Jam: '.($jam['start'] ?? '—').($selesai !== null ? '–'.$selesai : ''),
                        'Area: '.($area !== null ? $area->name.' · '.$area->category->getLabel() : '—'),
                        'Tamu: '.($get('guest_name') ?: '—'),
                        'Pax: '.($pax ?: '—'),
                    ];

                    return new HtmlString(implode('<br>', array_map('e', $baris)));
                }),
        ];
    }
```

Tambahkan import `use Illuminate\Support\HtmlString;`.

- [ ] **Step 4: Peringatan bentrok sebelum Remark**

Di `ChecksAreaConflicts.php`, tambahkan sesudah `warnAboutConflicts()`:

```php
    /**
     * Peringatan bentrok DI LANGKAH 1 wizard, sebelum Remark bisa diisi.
     *
     * Bukan penolakan: Remark baru ada di langkah 3, dan menolak di sini
     * menyuruh staf mengisi kolom yang belum terlihat. Penolakan sebenarnya tetap
     * requireRemarkWhenAreaConflicts() saat Simpan. Duplikat persis menyingkir,
     * sama seperti di sana.
     */
    protected function warnAboutConflictsBeforeRemark(array $data, ?int $ignoreId = null): void
    {
        if (app(ReservationWriter::class)->findDuplicate($data, $ignoreId) !== null) {
            return;
        }

        $conflicts = $this->areaConflicts($data, $ignoreId);

        if ($conflicts->isEmpty()) {
            return;
        }

        Notification::make()
            ->warning()
            ->title('Area bentrok')
            ->body($this->describe($conflicts).'. Kalau memang disengaja, jelaskan alasannya di Remark pada langkah 3.')
            ->persistent()
            ->send();
    }
```

- [ ] **Step 5: Wizard di `CreateReservation`**

Di `CreateReservation.php`, tambahkan import:

```php
use App\Filament\Resources\Reservations\Schemas\ReservationForm;
use Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Wizard\Step;
```

Tambahkan `use HasWizard;` di sebelah trait lain, lalu:

```php
    /**
     * Tiga langkah berurutan (tidak skippable): melompat ke langkah 3 lalu Simpan
     * membawa kembali error yang tersembunyi di langkah lain.
     *
     * Tiap aturan diperiksa saat "Berikutnya" DI LANGKAH TEMPAT KOLOMNYA — Filament
     * tidak kembali sendiri ke langkah yang error. Pemeriksaan saat Simpan
     * (handleRecordCreation) dan ReservationWriter tetap berjalan.
     */
    // public: HasWizard mendeklarasikan getSteps() public.
    public function getSteps(): array
    {
        return [
            Step::make('Jadwal & tempat')
                ->columns(2)
                ->schema([...ReservationForm::jadwalDanTempat(), ...ReservationForm::tersembunyi()])
                ->afterValidation(fn () => $this->periksaLangkahJadwal()),

            Step::make('Tamu')
                ->columns(2)
                ->schema(ReservationForm::tamu())
                ->afterValidation(fn () => $this->periksaLangkahTamu()),

            Step::make('Menu & catatan')
                ->schema([...ReservationForm::menuDanCatatan(), ...ReservationForm::ringkasan()]),
        ];
    }

    /**
     * Aturan keras dulu (#20), baru peringatan lunak (#12) — urutan yang sama
     * dengan handleRecordCreation(). Jam operasional sudah ditangani aturan field
     * start_time/end_time lewat validasi langkah.
     *
     * Nama tamu belum diisi di sini, jadi pengecualian duplikat belum bekerja:
     * kembaran persis di ballroom tertahan dengan pesan JEDA (yang menyebut tamu
     * penghalangnya). Disadari dan diterima — spec v4 bagian 4.3.
     */
    private function periksaLangkahJadwal(): void
    {
        $data = $this->dataTernormalkan();

        $this->requireCleaningBuffer($data);
        $this->warnAboutConflictsBeforeRemark($data);
    }

    private function periksaLangkahTamu(): void
    {
        $existing = app(ReservationWriter::class)->findDuplicate($this->dataTernormalkan());

        if ($existing !== null) {
            throw ValidationException::withMessages(['data.guest_name' => $this->pesanDuplikat($existing)]);
        }
    }

    /**
     * Data form yang sudah dinormalkan SEPERTI saat disimpan — "12.00-15.00" baru
     * terpecah jadi dua jam di sini. Memeriksa state mentah membaca jam yang salah.
     */
    private function dataTernormalkan(): array
    {
        return ReservationInput::normalize($this->data ?? []);
    }
```

Lalu ubah `throwDuplicateError()` supaya pesannya dirakit satu tempat:

```php
    private function throwDuplicateError(DuplicateReservationException $e): never
    {
        throw ValidationException::withMessages(['data.guest_name' => $this->pesanDuplikat($e->existing())]);
    }

    private function pesanDuplikat(?Reservation $existing): string
    {
        return $existing
            ? sprintf(
                'Sudah ada reservasi atas nama %s pada %s jam %s.',
                $existing->guest_name,
                $existing->reservation_date->format('d/m/Y'),
                (string) $existing->start_time
            )
            : 'Reservasi dengan tanggal, nama, dan jam mulai yang sama sudah ada.';
    }
```

`EditReservation` **tidak diubah** — ia memakai `ReservationForm::configure()`, yang kini tiga bagian.

- [ ] **Step 6: Jalankan test, pastikan hijau**

Run: `php artisan test --filter="ReservationWizardTest|ReservationCategoryFieldTest|ReservationFilamentTest|CleaningBufferFormTest|AreaPhotoTest"`
Expected: PASS.

`AreaPhotoTest::test_the_close_button_never_nests_a_form` harus tetap hijau — wizard Filament tetap dirender di dalam `<form>`, dan aturan tombol tutup foto tidak berubah.

- [ ] **Step 7: Catatan di `CLAUDE.md`**

Di aturan #12, sesudah paragraf "Aturannya ada di trait `Concerns\ChecksAreaConflicts`…", tambahkan:

```markdown
    **Form Create adalah wizard tiga langkah (2026-09-14); Edit tiga bagian di
    satu halaman.** Isinya satu sumber — `ReservationForm::jadwalDanTempat()`,
    `tamu()`, `menuDanCatatan()` — yang berbeda hanya wadahnya. Di wizard, tiap
    aturan diperiksa **saat "Berikutnya" di langkah tempat kolomnya berada**,
    karena Filament tidak kembali sendiri ke langkah yang error: jeda ballroom
    menolak di langkah 1, bentrok area biasa hanya **peringatan** di langkah 1
    (Remark baru ada di langkah 3), duplikat menolak di langkah 2. Data diperiksa
    **sesudah** `ReservationInput::normalize()`. Pemeriksaan saat Simpan dan lapis
    writer tetap berjalan. Jangan membuat wizard di Edit, dan jangan membuat
    langkahnya `skippable` — keduanya membawa kembali error yang tersembunyi.
```

- [ ] **Step 8: Suite penuh dan commit**

Run: `php artisan test` — Expected: PASS, 565.

```bash
git add app/Filament/Resources/Reservations/Schemas/ReservationForm.php \
        app/Filament/Resources/Reservations/Pages/CreateReservation.php \
        app/Filament/Resources/Reservations/Concerns/ChecksAreaConflicts.php \
        tests/Feature/ReservationWizardTest.php CLAUDE.md
git commit -m "form reservasi: wizard tiga langkah di Create, tiga bagian di Edit"
```

- [ ] **Step 9: Periksa dengan mata di peramban**

Buka `/cms/reservations/create`. Pastikan: tiga langkah berlabel benar; Area terkunci sampai kategori dipilih; pesan jeda muncul di Jam mulai langkah 1; peringatan bentrok muncul sebagai notifikasi dan langkah 2 terbuka; duplikat tertahan di langkah 2; ringkasan langkah 3 benar; tombol Simpan hanya di langkah 3. Buka halaman Edit sebuah reservasi: tiga bagian, tanpa wizard, kategori terisi.

---

## Task 35: Kategori di daftar reservasi

**Files:**
- Modify: `app/Filament/Resources/Reservations/Tables/ReservationsTable.php`
- Test: `tests/Feature/ReservationsCategoryTableTest.php`

**Interfaces:**
- Consumes: `AreaCategory` dengan `HasLabel`/`HasColor`; `Area::$category` (Task 32)
- Produces: saringan tabel bernama `kategori`; kolom `area.category`.

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/ReservationsCategoryTableTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Filament\Resources\Reservations\Pages\ListReservations;
use App\Models\Area;
use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\MasterSeeder;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReservationsCategoryTableTest extends TestCase
{
    use RefreshDatabase;

    private User $staf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(MasterSeeder::class);
        Filament::setCurrentPanel('cms');

        $this->staf = User::factory()->create();
        $this->staf->assignRole('staff');
        $this->actingAs($this->staf);
    }

    /** Tanggal di bulan berjalan, supaya tampil di tab bulan bawaan. */
    private function di(string $area, string $tamu): Reservation
    {
        return Reservation::factory()->create([
            'area_id' => Area::where('name', $area)->sole()->id,
            'reservation_date' => today(),
            'guest_name' => $tamu,
            'pic_id' => $this->staf->id,
        ]);
    }

    public function test_the_ballroom_filter_includes_the_grand_ballroom(): void
    {
        $grand = $this->di('GRAND BALLROOM', 'Tamu Grand');
        $satu = $this->di('BALLROOM 1', 'Tamu Satu');
        $vip = $this->di('VIP 1', 'Tamu VIP');

        Livewire::test(ListReservations::class)
            ->filterTable('kategori', 'ballroom')
            ->assertCanSeeTableRecords([$grand, $satu])
            ->assertCanNotSeeTableRecords([$vip]);
    }

    public function test_the_restaurant_filter_includes_vip(): void
    {
        $grand = $this->di('GRAND BALLROOM', 'Tamu Grand');
        $vip = $this->di('VIP 2', 'Tamu VIP');
        $foye = $this->di('FOYE', 'Tamu Foye');

        Livewire::test(ListReservations::class)
            ->filterTable('kategori', 'restaurant')
            ->assertCanSeeTableRecords([$vip, $foye])
            ->assertCanNotSeeTableRecords([$grand]);
    }

    public function test_the_category_column_is_shown(): void
    {
        $this->di('BALLROOM 2', 'Tamu Dua');

        Livewire::test(ListReservations::class)
            ->assertTableColumnExists('area.category')
            ->assertSee('Ballroom');
    }
}
```

`ReservationsTableTest::test_the_table_keeps_its_header_row` yang sudah ada menjaga `<thead>`; jalankan bersama di Step 4.

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=ReservationsCategoryTableTest`
Expected: FAIL — saringan `kategori` belum ada.

- [ ] **Step 3: Kolom dan saringan**

Di `ReservationsTable.php`, tambahkan import `use App\Enums\AreaCategory;`.

Sesudah `TextColumn::make('area.name')` (baris 102–105):

```php
                // Kolom biasa, BUKAN komponen layout — satu komponen layout
                // mematikan <thead> seluruh tabel (aturan #4). Label dan warnanya
                // dari AreaCategory (HasLabel, HasColor).
                TextColumn::make('area.category')
                    ->label('Kategori')
                    ->badge()
                    ->placeholder('—')
                    ->toggleable(),
```

Di `->filters([`, sebagai saringan **pertama**:

```php
                // Lewat relasi area: reservasi tidak menyimpan kategori (aturan #21).
                // Saringan Area di bawah sengaja TIDAK ikut menyempit — gabungan
                // mustahil (Ballroom + FOYE) hanya menghasilkan daftar kosong yang
                // langsung terlihat.
                SelectFilter::make('kategori')
                    ->label('Kategori')
                    ->options(AreaCategory::class)
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null)
                        ? $query
                        : $query->whereHas('area', fn (Builder $area) => $area->inCategory($data['value']))),
```

- [ ] **Step 4: Jalankan test, pastikan hijau**

Run: `php artisan test --filter="ReservationsCategoryTableTest|ReservationsTableTest"`
Expected: PASS.

Export Excel mengikuti hasil saringan yang tampak (`getFilteredSortedTableQuery()`), jadi tidak ada kode export yang diubah. Test export yang sudah ada tercakup suite penuh di Step 5.

- [ ] **Step 5: Suite penuh dan commit**

Run: `php artisan test` — Expected: PASS, 568.

```bash
git add app/Filament/Resources/Reservations/Tables/ReservationsTable.php tests/Feature/ReservationsCategoryTableTest.php
git commit -m "daftar reservasi: saringan dan kolom Kategori"
```

---

## Task 36: Tombol kategori di dashboard

**Files:**
- Modify: `app/Filament/Widgets/UpcomingReservationsWidget.php`
- Modify: `CLAUDE.md` (bagian Dashboard)
- Test: `tests/Feature/DashboardCategoryTest.php`

**Interfaces:**
- Consumes: `AreaCategory`, `Area::scopeInCategory()` (Task 32)
- Produces: properti publik `UpcomingReservationsWidget::$kategori` (`'semua'|'restaurant'|'ballroom'`), method `pilihKategori(string $kategori): void`.

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/DashboardCategoryTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Filament\Widgets\UpcomingReservationsWidget;
use App\Models\Area;
use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\MasterSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardCategoryTest extends TestCase
{
    use RefreshDatabase;

    private User $staf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(MasterSeeder::class);

        $this->staf = User::factory()->create();
        $this->staf->assignRole('staff');
        $this->actingAs($this->staf);
    }

    private function di(string $area, $tanggal, string $tamu = 'Tamu Uji'): Reservation
    {
        return Reservation::factory()->create([
            'area_id' => Area::where('name', $area)->sole()->id,
            'reservation_date' => $tanggal,
            'start_time' => '11:00',
            'guest_name' => $tamu,
            'pic_id' => $this->staf->id,
        ]);
    }

    public function test_the_ballroom_button_filters_the_nearest_list(): void
    {
        $ballroom = $this->di('GRAND BALLROOM', today()->addDay());
        $vip = $this->di('VIP 1', today()->addDay());

        Livewire::test(UpcomingReservationsWidget::class)
            ->call('pilihKategori', 'ballroom')
            ->assertCanSeeTableRecords([$ballroom])
            ->assertCanNotSeeTableRecords([$vip]);
    }

    /** Minggu dan bulan tetap memuat periode penuh, disaring kategori. */
    public function test_the_category_combines_with_week_and_month(): void
    {
        $ballroomLampau = $this->di('BALLROOM 1', today()->startOfMonth());
        $vip = $this->di('FOYE', today()->startOfMonth());

        Livewire::test(UpcomingReservationsWidget::class)
            ->call('pilihRentang', 'bulan')
            ->call('pilihKategori', 'ballroom')
            ->assertCanSeeTableRecords([$ballroomLampau])
            ->assertCanNotSeeTableRecords([$vip]);

        Livewire::test(UpcomingReservationsWidget::class)
            ->call('pilihRentang', 'minggu')
            ->call('pilihKategori', 'restaurant')
            ->assertCanNotSeeTableRecords([$ballroomLampau]);
    }

    /**
     * Batas 10 Terdekat berlaku SESUDAH disaring: sebelas acara restoran yang
     * lebih dekat tidak boleh mendorong keluar satu-satunya acara ballroom.
     */
    public function test_the_ten_row_limit_applies_after_filtering(): void
    {
        foreach (range(1, 11) as $hari) {
            $this->di('VIP 1', today()->addDays($hari), "Restoran {$hari}");
        }

        $ballroom = $this->di('BALLROOM 2', today()->addDays(20));

        Livewire::test(UpcomingReservationsWidget::class)
            ->call('pilihKategori', 'ballroom')
            ->assertCanSeeTableRecords([$ballroom]);
    }

    /** Properti Livewire bisa diubah dari peramban; nilai asing jatuh ke Semua. */
    public function test_an_unknown_category_falls_back_to_all(): void
    {
        $ballroom = $this->di('BALLROOM 1', today()->addDay());
        $vip = $this->di('VIP 2', today()->addDay());

        Livewire::test(UpcomingReservationsWidget::class)
            ->call('pilihKategori', 'gudang')
            ->assertSet('kategori', 'semua')
            ->assertCanSeeTableRecords([$ballroom, $vip]);
    }

    public function test_the_area_column_carries_the_category_label(): void
    {
        $this->di('BALLROOM 1', today()->addDay());

        Livewire::test(UpcomingReservationsWidget::class)
            ->assertSee('Ballroom');
    }

    /** Pita tanggal lampau ditentukan rentang saja, bukan kategori. */
    public function test_the_past_date_warning_ignores_the_category(): void
    {
        $widget = Livewire::test(UpcomingReservationsWidget::class)->call('pilihKategori', 'ballroom');
        $this->assertFalse($widget->instance()->memuatTanggalLampau());

        $widget->call('pilihRentang', 'bulan');
        $this->assertTrue($widget->instance()->memuatTanggalLampau());
    }
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=DashboardCategoryTest`
Expected: FAIL — `pilihKategori` belum ada.

- [ ] **Step 3: Implementasi**

Di `UpcomingReservationsWidget.php`, tambahkan import `use App\Enums\AreaCategory;`.

Sesudah `pilihRentang()`:

```php
    /**
     * 'semua', 'restaurant', atau 'ballroom'. Properti Livewire bisa diubah dari
     * peramban, jadi nilai lain jatuh ke 'semua'.
     */
    public string $kategori = 'semua';

    public function pilihKategori(string $kategori): void
    {
        $this->kategori = AreaCategory::tryFrom($kategori)?->value ?? 'semua';

        $this->resetTable();
    }

    private function kategoriAktif(): ?AreaCategory
    {
        return AreaCategory::tryFrom($this->kategori);
    }
```

Di `table()`, ganti `->headerActions([...])` dengan:

```php
            ->headerActions([
                $this->tombolRentang('terdekat', 'Terdekat'),
                $this->tombolRentang('minggu', 'Minggu ini'),
                $this->tombolRentang('bulan', 'Bulan ini'),
                $this->tombolKategori('semua', 'Semua'),
                $this->tombolKategori(AreaCategory::Restaurant->value, AreaCategory::Restaurant->getLabel()),
                $this->tombolKategori(AreaCategory::Ballroom->value, AreaCategory::Ballroom->getLabel()),
            ])
```

Ganti kolom `area.name`:

```php
                TextColumn::make('area.name')
                    ->label('Area')
                    ->placeholder('—')
                    ->description(fn (Reservation $record) => $record->area?->category?->getLabel()),
```

Tambahkan sesudah `tombolRentang()`:

```php
    private function tombolKategori(string $nilai, string $label): Action
    {
        $aktif = $this->kategori === $nilai;

        return Action::make("kategori_{$nilai}")
            ->label($label)
            ->size('sm')
            ->color($aktif ? 'primary' : 'gray')
            ->button()
            ->outlined(! $aktif)
            ->action(fn () => $this->pilihKategori($nilai));
    }
```

Di `keterangan()`, ganti baris `return`:

```php
        $kategori = $this->kategoriAktif();

        return $rentang.($kategori !== null ? ' · '.$kategori->getLabel() : '').'. Yang batal tidak ditampilkan.';
```

Di `query()`, ganti `->with(['area:id,name'])` dengan `->with(['area:id,name,category'])`, dan sesudah `->where(...)` status batal tambahkan:

```php
            // Di query bersama, dipakai ketiga rentang. Aman di sini karena
            // kategori tidak memotong periode waktu — berbeda dari saringan
            // >= hari ini yang tetap HANYA di cabang terdekat di bawah.
            ->when($this->kategoriAktif(), fn (Builder $q, AreaCategory $kategori) => $q
                ->whereHas('area', fn (Builder $area) => $area->inCategory($kategori)))
```

- [ ] **Step 4: Jalankan test, pastikan hijau**

Run: `php artisan test --filter="DashboardCategoryTest|DashboardWidgetTest|TwentyFourHourClockTest"`
Expected: PASS.

- [ ] **Step 5: `CLAUDE.md` bagian Dashboard**

Di bagian Dashboard, sesudah tabel rentang, tambahkan:

```markdown
**Tombol kategori** (Semua / Restaurant / Ballroom, 2026-09-14) memakai mekanisme
yang sama dengan rentang (`$kategori`, `pilihKategori()`). Saringannya **di query
bersama** — aman, karena kategori tidak memotong periode; saringan `>= hari ini`
tetap hanya di cabang Terdekat. Batas 10 Terdekat berlaku **sesudah** disaring.
Pita tanggal lampau tetap ditentukan rentang saja.
```

- [ ] **Step 6: Suite penuh dan commit**

Run: `php artisan test` — Expected: PASS, 574.

```bash
git add app/Filament/Widgets/UpcomingReservationsWidget.php tests/Feature/DashboardCategoryTest.php CLAUDE.md
git commit -m "dashboard: tombol kategori Semua/Restaurant/Ballroom"
```

---

## Task 37: Saringan kategori di kalender publik

**Files:**
- Modify: `app/Http/Controllers/PublicCalendarController.php`
- Modify: `resources/views/public/calendar.blade.php`
- Modify: `CLAUDE.md` (aturan #10), `claude/PROGRESS.md`
- Test: `tests/Feature/PublicCalendarCategoryTest.php`

**Interfaces:**
- Consumes: `AreaCategory`, `Area::scopeInCategory()` (Task 32)
- Produces: query `?kategori=restaurant|ballroom`; view menerima `$kategori` (`?string`, nilai enum atau null).

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/PublicCalendarCategoryTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PublicCalendarCategoryTest extends TestCase
{
    use RefreshDatabase;

    private string $bulan;

    private Reservation $grand;

    private Reservation $vip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
        $this->bulan = Carbon::now()->format('Y-m');

        $pic = User::factory()->create();

        $this->grand = $this->di('GRAND BALLROOM', 'TAMU GRAND', $pic);
        $this->vip = $this->di('VIP 1', 'TAMU VIP', $pic);
    }

    private function di(string $area, string $tamu, User $pic): Reservation
    {
        return Reservation::factory()->create([
            'area_id' => Area::where('name', $area)->sole()->id,
            'reservation_date' => Carbon::now()->startOfMonth()->addDays(7),
            'start_time' => '12:00',
            'guest_name' => $tamu,
            'pic_id' => $pic->id,
            'created_by' => $pic->id,
        ]);
    }

    public function test_no_parameter_shows_everything(): void
    {
        $this->get('/')->assertOk()->assertSee('TAMU GRAND')->assertSee('TAMU VIP')->assertSee('2 Booking');
    }

    public function test_the_ballroom_filter_shows_only_ballrooms(): void
    {
        $this->get('/?kategori=ballroom')
            ->assertOk()
            ->assertSee('TAMU GRAND')
            ->assertDontSee('TAMU VIP')
            ->assertSee('1 Booking');
    }

    public function test_the_restaurant_filter_shows_vip(): void
    {
        $this->get('/?kategori=restaurant')
            ->assertOk()
            ->assertSee('TAMU VIP')
            ->assertDontSee('TAMU GRAND');
    }

    /** URL yang diketik sembarangan jatuh ke Semua, tidak menumbangkan halaman. */
    public function test_an_unreadable_category_falls_back_to_all(): void
    {
        foreach (['/?kategori=gudang', '/?kategori=BALLROOM', '/?kategori[]=ballroom'] as $url) {
            $this->get($url)->assertOk()->assertSee('TAMU GRAND')->assertSee('TAMU VIP');
        }
    }

    public function test_month_and_chip_links_carry_the_category(): void
    {
        $halaman = $this->get('/?kategori=ballroom')->assertOk();

        $sebelumnya = Carbon::now()->startOfMonth()->subMonth()->format('Y-m');

        $halaman->assertSee("bulan={$sebelumnya}&amp;kategori=ballroom", false);
        $halaman->assertSee("pilih={$this->grand->id}&amp;kategori=ballroom", false);
    }

    public function test_the_detail_panel_labels_the_category(): void
    {
        $this->get("/?bulan={$this->bulan}&pilih={$this->grand->id}")
            ->assertOk()
            ->assertSee('GRAND BALLROOM · Ballroom');
    }

    /** Detail dari kategori yang disaring keluar diabaikan, seperti dari bulan lain. */
    public function test_a_selection_outside_the_category_is_ignored(): void
    {
        $this->get("/?bulan={$this->bulan}&kategori=ballroom&pilih={$this->vip->id}")
            ->assertOk()
            ->assertDontSee('TAMU VIP');
    }

    public function test_the_filter_buttons_mark_the_active_one(): void
    {
        $this->get('/?kategori=ballroom')
            ->assertSee('aria-current="page"', false);
    }
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=PublicCalendarCategoryTest`
Expected: FAIL — saringan belum ada.

- [ ] **Step 3: Controller**

Di `PublicCalendarController.php`, tambahkan import `use App\Enums\AreaCategory;`.

Di `__invoke()`, sesudah `$month = …`:

```php
        // Seperti bulan: larik dan nilai asing (termasuk huruf besar) jatuh ke
        // "Semua", disaring di batas HTTP.
        $kategoriMentah = $request->query('kategori');
        $kategori = is_string($kategoriMentah) ? AreaCategory::tryFrom($kategoriMentah) : null;
```

Ganti `$reservations = $this->reservationsIn($month);` dengan `$reservations = $this->reservationsIn($month, $kategori);`, dan tambahkan `'kategori' => $kategori?->value,` ke array view.

Ubah tanda tangan dan query `reservationsIn()`:

```php
    private function reservationsIn(string $month, ?AreaCategory $kategori = null): Collection
```

Di dalamnya, ganti `'area:id,name'` di `->with([...])` dengan `'area:id,name,category'`, dan sesudah `->whereMonth(...)` tambahkan:

```php
            // Kategori milik AREA, bukan kolom reservasi — KOLOM_PUBLIK tidak
            // berubah (aturan #10, #21). Disaring di query, bukan di Blade.
            ->when($kategori, fn ($q) => $q->whereHas('area', fn ($area) => $area->inCategory($kategori)))
```

Parameter kedua berbawaan `null`, sehingga `PublicCalendarTest::test_the_remaining_private_columns_are_never_even_loaded` yang memanggil `reservationsIn($month)` lewat reflection tetap jalan.

- [ ] **Step 4: Blade**

Di `resources/views/public/calendar.blade.php`, di dalam `<section>` pertama, ganti kedua tautan bulan:

```blade
        <a href="{{ route('public.calendar', array_filter(['bulan' => $previousMonth, 'kategori' => $kategori])) }}" rel="nofollow" class="brut-btn">‹ Sebelumnya</a>
        <a href="{{ route('public.calendar', array_filter(['bulan' => $nextMonth, 'kategori' => $kategori])) }}" rel="nofollow" class="brut-btn">Berikutnya ›</a>
```

Sesudah tautan "Berikutnya", tambahkan:

```blade
        {{-- Saringan kategori. Tombol aktif ditandai aria-current, bukan hanya
             warna. "Semua" menghapus parameternya. --}}
        <nav class="flex flex-wrap gap-2" aria-label="Kategori">
            @foreach (['' => 'Semua', 'restaurant' => 'Restaurant', 'ballroom' => 'Ballroom'] as $nilai => $label)
                <a
                    href="{{ route('public.calendar', array_filter(['bulan' => $month, 'kategori' => $nilai])) }}"
                    rel="nofollow"
                    @class(['brut-btn', 'brut-chip-selected' => ($kategori ?? '') === $nilai])
                    @if (($kategori ?? '') === $nilai) aria-current="page" @endif
                >{{ $label }}</a>
            @endforeach
        </nav>
```

Ganti `href` chip:

```blade
                                            href="{{ route('public.calendar', array_filter(['bulan' => $month, 'pilih' => $r->id, 'kategori' => $kategori])) }}"
```

Ganti isi `<dd>` Area di panel detail:

```blade
                    <dd class="text-sm font-bold">{{ $selected->area ? $selected->area->name.' · '.$selected->area->category->getLabel() : 'Belum ditentukan' }}</dd>
```

- [ ] **Step 5: Jalankan test, pastikan hijau**

Run: `php artisan test --filter="PublicCalendarCategoryTest|PublicCalendarTest|SearchEngineIndexingTest|BallroomCalendarPublicTest|TwentyFourHourClockTest"`
Expected: PASS.

- [ ] **Step 6: `CLAUDE.md` dan `PROGRESS.md`**

Di aturan #10, sesudah paragraf `/ballroom`, tambahkan:

```markdown
   **Saringan kategori `?kategori=`** (2026-09-14) lewat relasi area —
   kategori milik area, bukan kolom reservasi, jadi `KOLOM_PUBLIK` tidak berubah.
   Nilai asing dan larik jatuh ke Semua; tautan bulan dan chip membawa parameternya.
```

Di `claude/PROGRESS.md`, perbarui baris Test di tabel "Keadaan sekarang" ke angka suite terbaru, lalu tambahkan bagian ini sesudah bagian v3:

```markdown
## v4: kategori area dan wizard form reservasi (Task 32–37)

- Spec: `claude/2026-09-14-kategori-area-dan-wizard-reservasi-design.md`
- Rencana: `claude/2026-09-14-kategori-area-dan-wizard-reservasi-plan.md`

| Task | Isi | Status |
|---|---|---|
| 32 | Kolom wajib `areas.category`, migrasi, seeder, `/cms/areas` | **selesai** |
| 33 | Pilihan Kategori menyaring Area di form | **selesai** |
| 34 | Wizard 3 langkah di Create, tiga bagian di Edit | **selesai** |
| 35 | Saringan dan kolom Kategori di daftar reservasi | **selesai** |
| 36 | Tombol kategori di dashboard | **selesai** |
| 37 | Saringan kategori di kalender publik | **selesai** |

**Menunggu review Arnold, dengan pemeriksaan mata di peramban:**

- `/cms/reservations/create`: tiga langkah; Area terkunci sampai kategori
  dipilih; jeda ballroom tertahan di langkah 1 dengan pesan di Jam mulai;
  bentrok area biasa hanya notifikasi; duplikat tertahan di langkah 2;
  ringkasan langkah 3 benar; Simpan hanya di langkah 3.
- Halaman Edit: tiga bagian tanpa wizard, kategori terisi dari area.
- `/cms/reservations`: saringan dan kolom Kategori.
- Dashboard: tombol Semua / Restaurant / Ballroom.
- `/`: tombol kategori, tautan bulan dan chip membawa `?kategori=`, label di
  panel detail.
- `/cms/areas`: kolom dan pilihan Kategori.

Sesudah deploy: migrasi `2026_09_14_000001` berhenti dengan pesan kalau ada area
yang namanya tidak dikenal di server.
```

- [ ] **Step 7: Suite penuh dan commit**

Run: `php artisan test` — Expected: PASS, 582.

```bash
git add app/Http/Controllers/PublicCalendarController.php resources/views/public/calendar.blade.php \
        tests/Feature/PublicCalendarCategoryTest.php CLAUDE.md claude/PROGRESS.md
git commit -m "kalender publik: saringan kategori dan label di panel detail"
```

---

## Catatan untuk yang mengerjakan

**Task 32 dulu, dan jangan dipecah.** Kolom `category` wajib; begitu migrasi masuk, setiap `Area::create` tanpa kategori gagal. Factory dan ke-18 berkas test harus diperbarui di commit yang sama, atau suite merah.

**Task 35–37 hanya bergantung pada Task 32**, bukan pada 33–34. Task 34 bergantung pada 33.

**Angka "Expected: PASS, N"** dihitung dari 541 ditambah test baru tiap task. Kalau berbeda, cari dulu sebabnya — jangan disesuaikan angkanya begitu saja.

**Jalan cadangan Task 33 Step 4 TIDAK dipakai (2026-09-14).** Filament v5 `HasState::isDehydrated()` tidak memeriksa `disabled`, sehingga `area_id` tetap tersimpan meski kolomnya terkunci, dan 148 test form lama tetap hijau tanpa diubah. Satu-satunya test lama yang disesuaikan: `MasterCrudTest::test_a_deactivated_master_disappears_from_the_reservation_form` — ia memeriksa opsi Area, yang kini kosong sampai kategori dipilih, jadi ia memilih `kategori` dulu.

**State field Kategori adalah ENUM, bukan string.** Filament meng-cast state field yang opsinya enum (`->options(AreaCategory::class)`): closure `afterStateUpdated` menerima `AreaCategory`, dan `assertFormSet()` membandingkan `getState()` yang juga enum. Karena itu closure-nya bertipe `mixed`, semua perbandingan lewat `ReservationForm::nilaiKategori()`, dan test menulis `assertFormSet(['kategori' => AreaCategory::Ballroom])`, bukan `'ballroom'`. Task 34 (ringkasan, pemeriksaan per langkah) membaca `kategori` dari state yang sama — jangan membandingkannya dengan string telanjang.

**Koreksi saat pengerjaan Task 34 (2026-09-14).**

1. **"Tertahan di langkah" dibuktikan lewat event, bukan `assertWizardCurrentStep()`.** `Wizard::nextStep()` menaikkan nomor langkah di server *sebelum* validasi, dan `currentStepIndex` hanya properti `protected` biasa yang tidak tersimpan antar-request. Langkah sebenarnya dipegang Alpine di peramban, yang hanya berpindah ketika server mengirim `next-wizard-step` — dan event itu tidak terkirim kalau validasi bawaan atau pemeriksaan di `afterValidation()` melempar. Test di rencana memakai `assertWizardCurrentStep(1)` dan selalu merah. Yang terpasang: `assertNotDispatched('next-wizard-step')` / `assertDispatched(...)`.
2. **Langkah 2 diperiksa lewat `goToWizardStep(3)`**, yang mengirim nomor langkah eksplisit. `goToNextWizardStep()` dua kali berturut memvalidasi langkah 1 lagi, sehingga test duplikat di rencana tidak pernah menjalankan pemeriksaan duplikat.
3. **`guest_name` dijamin string** di data per langkah: di langkah 1 kolomnya kosong, `normalize()` menjadikannya null, dan `findDuplicate()` menjalankan `trim()` atasnya.
4. **`AreaPhotoTest::test_the_close_button_never_nests_a_form` dipersempit**: memeriksa dari penanda dialog sampai `</form>` penutup form yang membungkusnya, bukan sampai akhir dokumen. Wizard membuat halaman merender form modal aksi Filament *sesudah* form utama ditutup — bersebelahan, bukan bersarang (diverifikasi dari posisi tag di HTML: form utama 15700–55820, form modal mulai 55874).
5. **Satu test tambahan**: tamu baru lolos dari langkah 2. `ReservationWizardTest` jadi 9 test; suite sesudah Task 34 = 566, dan angka "Expected" Task 35–37 masing-masing +1 (569, 575, 583).

**Koreksi untuk Task 35 (ditemukan sebelum dikerjakan, 2026-09-14).** `ReservationsTable::configure()` memuat relasi lewat `modifyQueryUsing(... 'area:id,name' ...)`. Kolom `area.category` yang ditambahkan tanpa mengubah itu terbaca **null di setiap baris, tanpa error** — dan `assertSee('Ballroom')` tetap hijau karena kata itu ada di pilihan saringan. Karena itu `'area:id,name'` diganti `'area:id,name,category'`, dan `ReservationsCategoryTableTest` mendapat test keempat (`test_each_row_carries_its_category_state`) yang memeriksa state kolom per baris. Suite sesudah Task 35 = 570; Task 36 = 576; Task 37 = 584.

**Koreksi untuk Task 36 (2026-09-14).** Helper `di()` di `DashboardCategoryTest` versi rencana memberi semua reservasi nama tamu `'Tamu Uji'` dan jam 11:00. Dua reservasi di tanggal yang sama dengan nama dan jam mulai itu adalah `dedupe_key`, dan database menolak baris keduanya (`UniqueConstraintViolationException`) — test gagal karena datanya, bukan karena kodenya belum ada. Nama bawaannya jadi `"Tamu {$area}"`. `PublicCalendarCategoryTest` tidak kena: kedua reservasinya bernama berbeda.

**Wizard tidak bisa dibuktikan test sepenuhnya.** Letak pesan error di layar dan perpindahan langkah di peramban wajib diperiksa dengan mata (Task 34 Step 9).

**Kalau seluruh suite tiba-tiba merah dengan `SQLSTATE[HY000] [2002]`,** MySQL (MAMP) mati. Kalau merah dengan data yang "bocor" antar test sesudah menambah test migrasi, ada test yang memanggil `up()`/`down()` berisi DDL — lihat Global Constraints.
