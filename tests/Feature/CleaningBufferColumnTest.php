<?php

namespace Tests\Feature;

use App\Filament\Resources\Areas\Pages\ManageAreas;
use App\Models\Area;
use App\Models\User;
use Database\Seeders\MasterSeeder;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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

    /**
     * Menjalankan ulang seeder tidak boleh mengembalikan jeda yang sudah
     * diubah lewat /cms/areas ke nilai bawaan — diam-diam, tanpa tanda.
     * Sikap yang sama dengan AreaPhotoSeeder terhadap foto unggahan staf.
     */
    public function test_running_the_seeder_again_keeps_a_buffer_changed_in_the_panel(): void
    {
        $this->seed(MasterSeeder::class);

        $ballroom = Area::where('name', 'BALLROOM 1')->sole();
        $ballroom->cleaning_buffer_minutes = 90;
        $ballroom->save();

        $this->seed(MasterSeeder::class);

        $this->assertSame(90, $ballroom->fresh()->cleaning_buffer_minutes);
    }

    /**
     * Nol adalah keputusan yang tercatat ("jedanya memang tidak ada"), bukan
     * kekosongan — jadi seeder juga tidak menyentuhnya. Itu sebabnya kolom
     * ini membedakan 0 dari NULL sejak awal.
     */
    public function test_running_the_seeder_again_keeps_a_deliberate_zero(): void
    {
        $this->seed(MasterSeeder::class);

        $ballroom = Area::where('name', 'GRAND BALLROOM')->sole();
        $ballroom->cleaning_buffer_minutes = 0;
        $ballroom->save();

        $this->seed(MasterSeeder::class);

        $this->assertSame(0, $ballroom->fresh()->cleaning_buffer_minutes);
    }

    public function test_the_value_is_an_integer_not_a_string(): void
    {
        $area = Area::create(['name' => 'UJI', 'category' => 'restaurant', 'cleaning_buffer_minutes' => 90]);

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
        Area::create(['name' => 'VIP 1', 'category' => 'restaurant']);
        Area::create(['name' => 'BALLROOM 1', 'category' => 'ballroom']);

        try {
            $this->migrasiJeda()->up();
            $this->fail('Migrasi seharusnya melempar karena BALLROOM 2 dan GRAND BALLROOM tidak ada.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('GRAND BALLROOM', $e->getMessage());
        }

        // Tidak menulis setengah jalan.
        $this->assertNull(Area::where('name', 'BALLROOM 1')->sole()->cleaning_buffer_minutes);
    }

    public function test_the_buffer_can_be_changed_from_the_area_form(): void
    {
        $this->masukSebagaiAdmin();
        $area = Area::create(['name' => 'BALLROOM 1', 'category' => 'ballroom', 'cleaning_buffer_minutes' => 60]);

        Livewire::test(ManageAreas::class)
            ->callTableAction('edit', $area, [
                'name' => 'BALLROOM 1',
                'is_active' => true,
                'cleaning_buffer_minutes' => 90,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(90, $area->fresh()->cleaning_buffer_minutes);
    }

    /**
     * Mengosongkan kolomnya harus tersimpan sebagai NULL. String kosong ke
     * kolom SMALLINT ditolak MySQL strict mode, dan staf yang mencabut jeda
     * sebuah area akan mendapat error alih-alih perubahan.
     */
    public function test_clearing_the_buffer_in_the_form_stores_null(): void
    {
        $this->masukSebagaiAdmin();
        $area = Area::create(['name' => 'VIP 1', 'category' => 'restaurant', 'cleaning_buffer_minutes' => 30]);

        Livewire::test(ManageAreas::class)
            ->callTableAction('edit', $area, [
                'name' => 'VIP 1',
                'is_active' => true,
                'cleaning_buffer_minutes' => '',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertNull($area->fresh()->cleaning_buffer_minutes);
    }

    private function masukSebagaiAdmin(): void
    {
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel('cms');
        $this->actingAs(User::factory()->admin()->create());
    }

    private function migrasiJeda(): object
    {
        return require database_path('migrations/2026_09_11_000002_isi_jeda_bersih_bersih_ballroom.php');
    }
}
