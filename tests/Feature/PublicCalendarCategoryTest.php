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
        $this->get('/')
            ->assertOk()
            ->assertSee('TAMU GRAND')
            ->assertSee('TAMU VIP')
            ->assertSee('2 Booking');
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

    /**
     * URL yang diketik sembarangan jatuh ke Semua, tidak menumbangkan halaman —
     * termasuk huruf besar, yang sengaja tidak disamakan.
     */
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

        $this->get('/')
            ->assertSee('aria-current="page"', false);
    }
}
