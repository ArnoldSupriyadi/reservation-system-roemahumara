<?php

namespace Tests\Feature;

use App\Enums\AreaCategory;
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

    /** Tanggal hari ini, supaya tampil di tab bulan bawaan (bulan berjalan). */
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

    /**
     * Label di BARIS, bukan hanya di pilihan saringan.
     *
     * Tabel memuat relasi area dengan kolom terbatas (modifyQueryUsing). Kalau
     * `category` tidak ikut dimuat, kolom Kategori kosong di setiap baris tanpa
     * error apa pun — dan "Ballroom" tetap terlihat di halaman karena ada di
     * pilihan saringan, sehingga assertSee() di test sebelah tidak menangkapnya.
     */
    public function test_each_row_carries_its_category_state(): void
    {
        $grand = $this->di('GRAND BALLROOM', 'Tamu Grand');
        $foye = $this->di('FOYE', 'Tamu Foye');

        Livewire::test(ListReservations::class)
            ->assertTableColumnStateSet('area.category', AreaCategory::Ballroom, $grand)
            ->assertTableColumnStateSet('area.category', AreaCategory::Restaurant, $foye);
    }
}
