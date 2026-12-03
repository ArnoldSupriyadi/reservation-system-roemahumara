<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Area;
use App\Models\Catering;
use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\MasterSeeder;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringCalendarPublicTest extends TestCase
{
    use RefreshDatabase;

    private User $pic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pic = User::factory()->create(['name' => 'Ratna PIC']);
    }

    private function catering(array $lain = []): Catering
    {
        return Catering::factory()->create(array_merge([
            'catering_number' => 'UCR-1',
            'event_date' => '2026-12-24',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'client_name' => 'Pertamina',
            'contact_person' => 'Bu Rina Kontak',
            'phone' => '081999888777',
            'email' => 'rahasia@pertamina.test',
            'location' => 'Gedung Pertamina Pusat',
            'pic_id' => $this->pic->id,
        ], $lain));
    }

    public function test_the_page_opens_without_logging_in(): void
    {
        $this->catering();

        $this->assertGuest();
        $this->get('/kalender-ucr?tanggal=2026-12-24')
            ->assertOk()
            ->assertSee('Kalender Umara Catering')
            ->assertSee('UCR-1')
            ->assertSee('Pertamina')
            ->assertSee('10:00–12:00')
            ->assertSee('Gedung Pertamina Pusat')
            ->assertSee('Ratna PIC');
    }

    public function test_private_columns_are_never_loaded(): void
    {
        $this->catering();

        $response = $this->get('/kalender-ucr?tanggal=2026-12-24')->assertOk();

        $blok = $response->viewData('timeline')['blok'];
        $this->assertCount(1, $blok, 'Test ini tidak memeriksa apa pun kalau bloknya tidak ada.');

        $dimuat = array_keys($blok[0]['catering']->getAttributes());

        foreach (['phone', 'email', 'contact_person'] as $kolom) {
            $this->assertNotContains($kolom, $dimuat, "{$kolom} ikut dimuat di halaman publik.");
        }

        $response
            ->assertDontSee('081999888777')
            ->assertDontSee('rahasia@pertamina.test')
            ->assertDontSee('Bu Rina Kontak');
    }

    public function test_cancelled_is_not_shown(): void
    {
        $this->catering(['client_name' => 'KLIEN YANG BATAL', 'status' => ReservationStatus::Cancelled->value]);

        $this->get('/kalender-ucr?tanggal=2026-12-24')
            ->assertOk()
            ->assertDontSee('KLIEN YANG BATAL');
    }

    public function test_html_in_remark_and_client_is_escaped(): void
    {
        $this->catering([
            'client_name' => '<b>Klien</b>',
            'remark' => '<script>alert(1)</script>',
        ]);

        $this->get('/kalender-ucr?tanggal=2026-12-24')
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<b>Klien</b>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_the_edit_link_never_appears_publicly(): void
    {
        $this->catering();

        $this->get('/kalender-ucr?tanggal=2026-12-24')
            ->assertOk()
            ->assertDontSee('/cms/caterings', false);
    }

    public function test_bad_date_falls_back_to_today(): void
    {
        $this->get('/kalender-ucr?tanggal[]=x')->assertOk();
        $this->get('/kalender-ucr?tanggal=2026-02-30')
            ->assertOk()
            ->assertViewHas('timeline', fn (array $t) => $t['tanggal'] === today()->toDateString());
    }

    public function test_reservations_and_caterings_stay_apart(): void
    {
        $this->seed(MasterSeeder::class);

        $this->catering(['client_name' => 'Klien Catering Unik']);
        Reservation::factory()->create([
            'reservation_date' => '2026-12-24',
            'guest_name' => 'Tamu Reservasi Unik',
            'area_id' => Area::where('name', 'BALLROOM 1')->sole()->id,
            'start_time' => '10:00',
            'end_time' => '12:00',
            'pic_id' => $this->pic->id,
        ]);

        $this->get('/kalender-ucr?tanggal=2026-12-24')->assertDontSee('Tamu Reservasi Unik');
        $this->get('/ballroom?tanggal=2026-12-24')->assertDontSee('Klien Catering Unik');
        $this->get('/?bulan=2026-12')->assertDontSee('Klien Catering Unik');
    }

    private function tautanSidebar(): NavigationItem
    {
        Filament::setCurrentPanel('cms');

        $items = collect(Filament::getPanel('cms')->getNavigationItems())
            ->filter(fn ($item) => $item->getLabel() === 'Kalender catering publik');

        $this->assertCount(1, $items);

        return $items->first();
    }

    public function test_sidebar_links_to_public_page_in_new_tab(): void
    {
        $tautan = $this->tautanSidebar();

        $this->assertSame(route('public.catering'), $tautan->getUrl());
        $this->assertTrue($tautan->shouldOpenUrlInNewTab());
        $this->assertSame('Catering', $tautan->getGroup());
    }

    public function test_the_sidebar_link_is_hidden_without_catering_rights(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $staf = User::factory()->create();
        $staf->assignRole('staff');
        $this->actingAs($staf);

        $this->assertFalse($this->tautanSidebar()->isVisible());

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        $this->assertTrue($this->tautanSidebar()->isVisible());
    }

    public function test_monthly_view_lists_caterings_of_the_month(): void
    {
        $this->catering();
        $this->catering(['catering_number' => 'UCR-2', 'event_date' => '2026-12-31', 'client_name' => 'BCA Akhir Tahun', 'start_time' => '19:00', 'end_time' => '21:30']);

        $this->get('/kalender-ucr?bulan=2026-12')
            ->assertOk()
            ->assertSee('Desember 2026')
            ->assertSee('UCR-1')
            ->assertSee('Pertamina')
            ->assertSee('10:00–12:00')
            ->assertSee('BCA Akhir Tahun')
            ->assertSee('19:00–21:30')
            ->assertSee('Gedung Pertamina Pusat')
            ->assertSee(route('public.catering', ['tanggal' => '2026-12-24']), false)
            ->assertSee(route('public.catering', ['bulan' => '2027-01']), false)
            ->assertDontSee('081999888777')
            ->assertDontSee('Bu Rina Kontak');
    }

    public function test_monthly_view_never_loads_private_columns(): void
    {
        $this->catering();

        $bulanan = $this->get('/kalender-ucr?bulan=2026-12')->assertOk()->viewData('bulanan');

        $this->assertCount(1, $bulanan['perTanggal']['2026-12-24']);

        foreach (['phone', 'email', 'contact_person'] as $kolom) {
            $this->assertArrayNotHasKey($kolom, $bulanan['perTanggal']['2026-12-24'][0]->getAttributes());
        }
    }

    public function test_monthly_view_hides_cancelled(): void
    {
        $this->catering(['client_name' => 'KLIEN YANG BATAL', 'status' => ReservationStatus::Cancelled->value]);

        $this->get('/kalender-ucr?bulan=2026-12')->assertOk()->assertDontSee('KLIEN YANG BATAL');
    }

    public function test_bad_month_falls_back_to_this_month(): void
    {
        $ini = now()->format('Y-m');

        $this->get('/kalender-ucr?bulan=2026-13')->assertOk()
            ->assertViewHas('bulanan', fn (array $b) => $b['bulan'] === $ini);
        $this->get('/kalender-ucr?bulan[]=x')->assertOk()
            ->assertViewHas('bulanan', fn (array $b) => $b['bulan'] === $ini);
    }

    /** Tombol bulanan dulu menuju kalender RESERVASI di `/` — salah tujuan. */
    public function test_view_switch_stays_on_catering(): void
    {
        $this->get('/kalender-ucr?tanggal=2026-12-24')
            ->assertOk()
            ->assertSee(route('public.catering', ['bulan' => '2026-12']), false)
            ->assertDontSee('Kalender bulanan');

        $this->get('/kalender-ucr?bulan=2026-12')
            ->assertOk()
            ->assertSee('Harian')
            ->assertSee(route('public.catering', ['tanggal' => '2026-12-01']), false);
    }

    public function test_the_header_is_umara_catering(): void
    {
        foreach (['/kalender-ucr', '/kalender-ucr?bulan=2026-12'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('Kalender Umara Catering')
                ->assertSee('img/ucr-logo.png', false)
                ->assertSee('alt="Umara Catering"', false)
                ->assertDontSee('logo-roemah-umara.png', false);
        }
    }

    public function test_other_public_pages_keep_the_roemah_umara_header(): void
    {
        foreach (['/', '/ballroom'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('Kalender Booking')
                ->assertSee('logo-roemah-umara.png', false)
                ->assertDontSee('ucr-logo.png', false);
        }
    }

    /** Gaya situs (neo-brutalism) hanya di halaman publik; CMS tetap gaya Filament. */
    public function test_public_calendar_uses_the_site_theme(): void
    {
        $this->get('/kalender-ucr')->assertOk()->assertSee('<div class="ru-ct ru-ct--publik">', false);
        $this->get('/kalender-ucr?bulan=2026-12')->assertOk()->assertSee('<div class="ru-ct ru-cm ru-ct--publik">', false);
    }
}
