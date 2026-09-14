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

        $dariSeeder = Area::query()->get()
            ->mapWithKeys(fn (Area $area) => [$area->name => $area->category->value])
            ->all();
        ksort($dariSeeder);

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
