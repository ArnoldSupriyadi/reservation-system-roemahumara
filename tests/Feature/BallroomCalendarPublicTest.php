<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Area;
use App\Models\Reservation;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BallroomCalendarPublicTest extends TestCase
{
    use RefreshDatabase;

    private User $pic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);
        $this->pic = User::factory()->create(['name' => 'Ratna PIC']);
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
            'pic_id' => $this->pic->id,
            'created_by' => $this->pic->id,
            'pax' => 50,
        ], $lain));
    }

    public function test_the_page_opens_without_logging_in(): void
    {
        $this->booking();

        $this->assertGuest();
        $this->get('/ballroom?tanggal=2026-09-11')
            ->assertOk()
            ->assertSee('Kalender Ballroom')
            ->assertSee('GRAND BALLROOM');
    }

    /**
     * Aturan #10: phone dan email tidak boleh sekadar tidak ditulis di Blade —
     * tidak boleh DIMUAT sama sekali. Diperiksa pada model yang benar-benar
     * diserahkan ke view.
     */
    public function test_the_remaining_private_columns_are_never_even_loaded(): void
    {
        $this->booking(['phone' => '081999888777', 'email' => 'rahasia@contoh.test']);

        $response = $this->get('/ballroom?tanggal=2026-09-11')->assertOk();

        $diperiksa = 0;

        foreach ($response->viewData('timeline')['blok'] as $blok) {
            $reservasi = $blok['reservasi'] ?? null;

            if ($reservasi === null) {
                continue;
            }

            $dimuat = array_keys($reservasi->getAttributes());

            $this->assertNotContains('phone', $dimuat, 'Nomor HP tamu ikut dimuat di halaman publik.');
            $this->assertNotContains('email', $dimuat, 'Email tamu ikut dimuat di halaman publik.');
            $diperiksa++;
        }

        $this->assertSame(1, $diperiksa, 'Test ini tidak memeriksa apa pun kalau bloknya tidak ada.');
    }

    public function test_no_private_data_ever_reaches_the_page(): void
    {
        $this->booking(['phone' => '081999888777', 'email' => 'rahasia@contoh.test']);

        $this->get('/ballroom?tanggal=2026-09-11')
            ->assertOk()
            ->assertDontSee('081999888777')
            ->assertDontSee('rahasia@contoh.test');
    }

    /** Aturan #9: yang batal terbaca sebagai slot terpakai kalau ikut tampil. */
    public function test_a_cancelled_booking_is_hidden_from_the_public(): void
    {
        $this->booking([
            'guest_name' => 'TAMU YANG BATAL',
            'status' => ReservationStatus::Cancelled->value,
        ]);

        $this->get('/ballroom?tanggal=2026-09-11')
            ->assertOk()
            ->assertDontSee('TAMU YANG BATAL');
    }

    public function test_guest_company_pic_and_pax_are_shown(): void
    {
        $this->booking();

        $this->get('/ballroom?tanggal=2026-09-11')
            ->assertSee('Ibu Sari')
            ->assertSee('PT Sari Rasa')
            ->assertSee('Ratna PIC')
            ->assertSee('50 pax');
    }

    /** Aturan #4: remark penuh, tidak dipotong. */
    public function test_the_remark_is_shown_in_full(): void
    {
        $remark = trim(str_repeat('Sekat dibuka, dekor bunga putih, panggung di sisi timur. ', 12));
        $this->booking(['remark' => $remark]);

        $this->get('/ballroom?tanggal=2026-09-11')->assertSee($remark);
    }

    /**
     * Rentang jam utuh 24 jam. Halaman ini bukan Livewire, tapi penggambarnya
     * sama dengan CMS — test ini memastikan keduanya berbunyi sama.
     */
    public function test_times_are_twenty_four_hour(): void
    {
        $this->booking(['start_time' => '19:00', 'end_time' => '21:30']);

        $this->get('/ballroom?tanggal=2026-09-11')
            ->assertSee('19:00–21:30')
            ->assertDontSee('7:00 PM');
    }

    /** URL yang diketik sembarangan jatuh ke hari ini, tidak menumbangkan halaman. */
    public function test_an_unreadable_date_falls_back_to_today(): void
    {
        $this->travelTo(Carbon::parse('2026-09-11 10:30:00'));
        $this->booking();

        $this->get('/ballroom')->assertOk()->assertSee('Ibu Sari');
        $this->get('/ballroom?tanggal=besok-lusa')->assertOk()->assertSee('Ibu Sari');
        $this->get('/ballroom?tanggal=2026-02-30')->assertOk()->assertSee('Ibu Sari');
        $this->get('/ballroom?tanggal[]=2026-09-11')->assertOk()->assertSee('Ibu Sari');
    }

    public function test_the_day_navigation_carries_the_date_in_the_url(): void
    {
        $this->get('/ballroom?tanggal=2026-09-11')
            ->assertSee('tanggal=2026-09-10', false)
            ->assertSee('tanggal=2026-09-12', false);
    }

    /** Blok publik bukan tautan — tidak ada jalan dari halaman umum ke panel staf. */
    public function test_the_page_does_not_link_to_the_staff_panel(): void
    {
        $this->booking();

        $this->get('/ballroom?tanggal=2026-09-11')
            ->assertOk()
            ->assertDontSee('/cms');
    }

    /** Kedua kalender publik saling menaut, supaya /ballroom tidak yatim. */
    public function test_the_two_public_calendars_link_to_each_other(): void
    {
        $this->get('/')->assertSee(route('public.ballroom'), false);
        $this->get('/ballroom')->assertSee(route('public.calendar'), false);
    }
}
