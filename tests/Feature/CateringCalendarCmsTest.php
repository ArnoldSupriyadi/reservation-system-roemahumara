<?php

namespace Tests\Feature;

use App\Enums\Ability;
use App\Enums\ReservationStatus;
use App\Filament\Resources\Caterings\CateringResource;
use App\Models\Catering;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CateringCalendarCmsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel('cms');

        $this->admin = User::factory()->create(['name' => 'Ratna PIC']);
        $this->admin->assignRole('admin');
    }

    private function catering(array $lain = []): Catering
    {
        return Catering::factory()->create(array_merge([
            'catering_number' => 'UCR-1',
            'event_date' => '2026-12-24',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'client_name' => 'Pertamina',
            'location' => 'Gedung Pertamina Pusat',
            'pic_id' => $this->admin->id,
        ], $lain));
    }

    public function test_requires_view_catering(): void
    {
        $staf = User::factory()->create();
        $staf->assignRole('staff');

        $this->actingAs($staf)->get('/cms/catering-calendar')->assertForbidden();
        $this->actingAs($this->admin)->get('/cms/catering-calendar')->assertOk();
    }

    public function test_shows_catering_on_its_date(): void
    {
        $catering = $this->catering(['remark' => 'DP lunas, antar sebelum 09:30']);

        $this->actingAs($this->admin)
            ->get('/cms/catering-calendar?tanggal=2026-12-24')
            ->assertOk()
            ->assertSee('Kalender Catering')
            ->assertSee('UCR-1')
            ->assertSee('Pertamina')
            ->assertSee('10:00–12:00')
            ->assertSee('Gedung Pertamina Pusat')
            ->assertSee('DP lunas, antar sebelum 09:30')
            ->assertSee(CateringResource::getUrl('edit', ['record' => $catering]), false);
    }

    public function test_cancelled_is_shown_struck_through(): void
    {
        $this->catering(['status' => ReservationStatus::Cancelled->value]);

        $this->actingAs($this->admin)
            ->get('/cms/catering-calendar?tanggal=2026-12-24')
            ->assertSee('ru-ct-acara--cancelled', false);
    }

    public function test_the_now_line_only_appears_today(): void
    {
        Carbon::setTestNow('2026-12-24 10:30:00');

        $this->actingAs($this->admin)
            ->get('/cms/catering-calendar?tanggal=2026-12-24')
            ->assertSee('data-ru-ct-sekarang', false);

        $this->actingAs($this->admin)
            ->get('/cms/catering-calendar?tanggal=2026-12-25')
            ->assertDontSee('data-ru-ct-sekarang', false);

        Carbon::setTestNow();
    }

    public function test_bad_date_falls_back_to_today(): void
    {
        $this->actingAs($this->admin)->get('/cms/catering-calendar?tanggal[]=x')->assertOk();
        $this->actingAs($this->admin)->get('/cms/catering-calendar?tanggal=2026-02-30')->assertOk();
    }

    public function test_the_edit_link_needs_the_update_ability(): void
    {
        $catering = $this->catering();

        Role::findOrCreate('pembaca', 'web')->syncPermissions([Ability::ViewCatering->value]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $pembaca = User::factory()->create();
        $pembaca->assignRole('pembaca');

        $this->actingAs($pembaca)
            ->get('/cms/catering-calendar?tanggal=2026-12-24')
            ->assertOk()
            ->assertSee('UCR-1')
            ->assertDontSee(CateringResource::getUrl('edit', ['record' => $catering]), false);
    }

    public function test_monthly_view_in_cms(): void
    {
        $catering = $this->catering();

        $this->actingAs($this->admin)
            ->get('/cms/catering-calendar?bulan=2026-12')
            ->assertOk()
            ->assertSee('Desember 2026')
            ->assertSee('UCR-1')
            ->assertSee('10:00–12:00')
            ->assertSee(CateringResource::getUrl('edit', ['record' => $catering]), false)
            ->assertSee('/cms/catering-calendar?tanggal=2026-12-24', false);
    }

    public function test_cms_monthly_view_keeps_cancelled_struck_through(): void
    {
        $this->catering(['status' => ReservationStatus::Cancelled->value]);

        $this->actingAs($this->admin)
            ->get('/cms/catering-calendar?bulan=2026-12')
            ->assertSee('ru-cm-chip--cancelled', false);
    }

    public function test_daily_cms_view_links_to_its_month(): void
    {
        $this->actingAs($this->admin)
            ->get('/cms/catering-calendar?tanggal=2026-12-24')
            ->assertSee('/cms/catering-calendar?bulan=2026-12', false);
    }

    /**
     * Diperiksa lewat atribut class di elemen akar, BUKAN teks `ru-ct--publik`:
     * nama kelas itu selalu tertulis di <style> bersama, jadi ketiadaan teksnya
     * tidak bisa diuji (jebakan yang sama dengan data-ru-bt-sekarang).
     */
    public function test_cms_calendar_keeps_the_filament_look(): void
    {
        $this->actingAs($this->admin)->get('/cms/catering-calendar')->assertOk()
            ->assertSee('<div class="ru-ct">', false)
            ->assertDontSee('<div class="ru-ct ru-ct--publik">', false);
        $this->actingAs($this->admin)->get('/cms/catering-calendar?bulan=2026-12')->assertOk()
            ->assertSee('<div class="ru-ct ru-cm">', false)
            ->assertDontSee('<div class="ru-ct ru-cm ru-ct--publik">', false);
    }
}
