<?php

namespace Tests\Feature;

use App\Enums\Ability;
use App\Enums\ReservationStatus;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Area;
use App\Models\Reservation;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\MasterSeeder;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BallroomCalendarCmsTest extends TestCase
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
    }

    private function booking(array $lain = []): Reservation
    {
        return Reservation::factory()->create(array_merge([
            'area_id' => Area::where('name', 'BALLROOM 1')->sole()->id,
            'reservation_date' => '2026-09-11',
            'start_time' => '10:00',
            'end_time' => '13:00',
            'guest_name' => 'Ibu Sari',
            'company' => 'PT Sari Rasa',
            'pic_id' => $this->staf->id,
            'pax' => 50,
        ], $lain));
    }

    private function buka(string $query = '?tanggal=2026-09-11'): TestResponse
    {
        return $this->actingAs($this->staf)->get('/cms/ballroom-calendar'.$query);
    }

    public function test_staff_can_open_the_page(): void
    {
        $this->buka()
            ->assertOk()
            ->assertSee('Kalender Ballroom')
            ->assertSee('BALLROOM 1')
            ->assertSee('GRAND BALLROOM');
    }

    /**
     * Ditolak lewat Ability, bukan nama role (aturan #3). Role ini sengaja
     * boleh masuk panel dan mengurus master, tapi tidak boleh melihat
     * reservasi — tanpa canAccess(), ia membaca nama tamu dan remark begitu
     * membuka halaman ini.
     */
    public function test_a_role_without_the_view_ability_is_refused(): void
    {
        $role = Role::create(['name' => 'gudang', 'guard_name' => 'web']);
        $role->givePermissionTo(Ability::ManageMaster->value);

        $gudang = User::factory()->create();
        $gudang->assignRole($role);

        $this->actingAs($gudang)
            ->get('/cms/ballroom-calendar?tanggal=2026-09-11')
            ->assertForbidden();
    }

    public function test_a_block_shows_guest_company_pic_and_pax(): void
    {
        $this->booking();

        $this->buka()
            ->assertSee('Ibu Sari')
            ->assertSee('PT Sari Rasa')
            ->assertSee('Ratna PIC')
            ->assertSee('50 pax');
    }

    /** Aturan #4: remark tampil penuh, tidak dipotong. */
    public function test_the_remark_is_shown_in_full(): void
    {
        $remark = trim(str_repeat('Sekat dibuka, DP sudah masuk, dekor bunga putih. ', 12));
        $this->booking(['remark' => $remark]);

        $this->buka()->assertSee($remark);
    }

    public function test_hour_labels_are_twenty_four_hour(): void
    {
        $this->buka()
            ->assertSee('00:00')
            ->assertSee('23:00')
            ->assertSee('24:00')
            ->assertDontSee('11 PM');
    }

    public function test_a_block_links_to_its_reservation(): void
    {
        $reservasi = $this->booking();

        $this->buka()->assertSee(
            ReservationResource::getUrl('view', ['record' => $reservasi]),
            false
        );
    }

    /** Staf tetap melihat yang batal, ditandai — sejalan aturan #9 di kalender staf. */
    public function test_a_cancelled_booking_is_shown_and_marked(): void
    {
        $this->booking(['status' => ReservationStatus::Cancelled->value]);

        $this->buka()
            ->assertSee('Ibu Sari')
            ->assertSee('data-status="cancelled"', false);
    }

    /**
     * Penandanya atribut data, bukan nama kelas: nama kelas ikut tertulis di
     * <style> pada tanggal mana pun, sehingga ketiadaannya tidak bisa diuji.
     */
    public function test_the_now_line_appears_only_on_today(): void
    {
        $this->travelTo(Carbon::parse('2026-09-11 10:30:00'));

        $this->buka('?tanggal=2026-09-11')->assertSee('data-ru-bt-sekarang', false);
        $this->buka('?tanggal=2026-09-12')->assertDontSee('data-ru-bt-sekarang', false);
    }

    public function test_no_date_means_today(): void
    {
        $this->travelTo(Carbon::parse('2026-09-11 10:30:00'));
        $this->booking();

        $this->buka('')->assertOk()->assertSee('Ibu Sari');
    }

    /** URL yang diketik sembarangan jatuh ke hari ini, tidak menumbangkan halaman. */
    public function test_an_unreadable_date_falls_back_to_today(): void
    {
        $this->travelTo(Carbon::parse('2026-09-11 10:30:00'));
        $this->booking();

        $this->buka('?tanggal=kemarin-lusa')->assertOk()->assertSee('Ibu Sari');
        $this->buka('?tanggal=2026-13-45')->assertOk()->assertSee('Ibu Sari');
        $this->buka('?tanggal[]=2026-09-11')->assertOk()->assertSee('Ibu Sari');
    }

    public function test_the_day_navigation_carries_the_date_in_the_url(): void
    {
        $this->buka()
            ->assertSee('tanggal=2026-09-10', false)
            ->assertSee('tanggal=2026-09-12', false);
    }
}
