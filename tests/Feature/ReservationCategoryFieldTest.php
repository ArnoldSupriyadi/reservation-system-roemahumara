<?php

namespace Tests\Feature;

use App\Enums\AreaCategory;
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

    /**
     * Isian area lewat kode ikut mengisi kategorinya, sehingga Area tidak terkunci.
     *
     * Yang dibandingkan enum, bukan string: assertFormSet membaca getState(), dan
     * Filament meng-cast state field yang opsinya enum.
     */
    public function test_choosing_an_area_fills_its_category(): void
    {
        Livewire::test(CreateReservation::class)
            ->fillForm(['area_id' => $this->area('GRAND BALLROOM')->id])
            ->assertFormSet(['kategori' => AreaCategory::Ballroom]);
    }

    public function test_the_edit_page_derives_the_category_from_the_area(): void
    {
        $reservasi = Reservation::factory()->create([
            'area_id' => $this->area('BALLROOM 2')->id,
            'pic_id' => $this->staf->id,
        ]);

        Livewire::test(EditReservation::class, ['record' => $reservasi->getKey()])
            ->assertFormSet(['kategori' => AreaCategory::Ballroom]);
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
