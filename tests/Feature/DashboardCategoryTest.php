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

    /**
     * Nama tamu bawaan dibedakan per area: tanggal, nama tamu, dan jam mulai
     * yang sama persis adalah dedupe_key, dan database menolak baris keduanya.
     */
    private function di(string $area, $tanggal, ?string $tamu = null): Reservation
    {
        return Reservation::factory()->create([
            'area_id' => Area::where('name', $area)->sole()->id,
            'reservation_date' => $tanggal,
            'start_time' => '11:00',
            'guest_name' => $tamu ?? "Tamu {$area}",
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
        $ballroomAwalBulan = $this->di('BALLROOM 1', today()->startOfMonth());
        $foyeAwalBulan = $this->di('FOYE', today()->startOfMonth());

        Livewire::test(UpcomingReservationsWidget::class)
            ->call('pilihRentang', 'bulan')
            ->call('pilihKategori', 'ballroom')
            ->assertCanSeeTableRecords([$ballroomAwalBulan])
            ->assertCanNotSeeTableRecords([$foyeAwalBulan]);

        Livewire::test(UpcomingReservationsWidget::class)
            ->call('pilihRentang', 'minggu')
            ->call('pilihKategori', 'restaurant')
            ->assertCanNotSeeTableRecords([$ballroomAwalBulan]);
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

    /**
     * Label di bawah nama area. Diperiksa lewat nama tamu yang unik di baris
     * yang sama, bukan sekadar assertSee('Ballroom') — kata itu juga ada di
     * tombol kategori, sehingga selalu terlihat.
     */
    public function test_the_area_column_carries_the_category_label(): void
    {
        $this->di('BALLROOM 1', today()->addDay(), 'Tamu Berlabel');

        Livewire::test(UpcomingReservationsWidget::class)
            ->assertSeeInOrder(['Tamu Berlabel', 'BALLROOM 1', 'Ballroom']);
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
