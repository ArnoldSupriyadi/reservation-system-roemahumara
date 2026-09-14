<?php

namespace Tests\Feature;

use App\Filament\Resources\Reservations\Pages\CreateReservation;
use App\Filament\Resources\Reservations\Pages\EditReservation;
use App\Models\Area;
use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\MasterSeeder;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CleaningBufferFormTest extends TestCase
{
    use RefreshDatabase;

    private User $staf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel('cms');

        $this->staf = User::factory()->create();
        $this->staf->assignRole('staff');
        $this->actingAs($this->staf);
    }

    private function ballroom(): Area
    {
        return Area::where('name', 'BALLROOM 1')->sole();
    }

    /** Acara yang sudah ada: BALLROOM 1, 2026-09-11, 10:00–13:00, atas nama Ibu Sari. */
    private function acaraPagi(array $lain = []): Reservation
    {
        return Reservation::factory()->create(array_merge([
            'area_id' => $this->ballroom()->id,
            'reservation_date' => '2026-09-11',
            'guest_name' => 'Ibu Sari',
            'start_time' => '10:00',
            'end_time' => '13:00',
        ], $lain));
    }

    private function isian(array $lain = []): array
    {
        return array_merge([
            'reservation_date' => '2026-09-11',
            'guest_name' => 'Bapak Budi',
            'phone' => '08123456789',
            'pic_id' => $this->staf->id,
            'area_id' => $this->ballroom()->id,
            'start_time' => '13:00',
            'end_time' => '15:00',
            'pax' => 30,
            'status' => null,
            'remark' => null,
            'idempotency_key' => (string) Str::uuid(),
        ], $lain);
    }

    public function test_the_create_form_refuses_a_booking_inside_the_buffer(): void
    {
        $this->acaraPagi();

        Livewire::test(CreateReservation::class)
            ->fillForm($this->isian())
            ->call('create')
            ->assertHasFormErrors(['start_time']);

        $this->assertSame(1, Reservation::count(), 'Tidak boleh ada baris kedua tersimpan.');
    }

    /**
     * Pesannya menempel di kolom Jam mulai dan menyebut jam yang boleh —
     * supaya staf tidak mencoba jam satu per satu sampai kebetulan diterima.
     */
    public function test_the_error_names_the_blocker_and_the_earliest_start(): void
    {
        $this->acaraPagi();

        $halaman = Livewire::test(CreateReservation::class)
            ->fillForm($this->isian())
            ->call('create');

        $pesan = implode(' ', $halaman->errors()->get('data.start_time'));

        $this->assertStringContainsString('Ibu Sari', $pesan);
        $this->assertStringContainsString('14:00', $pesan);
    }

    public function test_the_edit_form_refuses_it_too(): void
    {
        $this->acaraPagi();

        $kedua = Reservation::factory()->create([
            'area_id' => $this->ballroom()->id,
            'reservation_date' => '2026-09-12',
            'guest_name' => 'Bapak Budi',
            'start_time' => '10:00',
            'end_time' => '13:00',
        ]);

        Livewire::test(EditReservation::class, ['record' => $kedua->getKey()])
            ->fillForm([
                'reservation_date' => '2026-09-11',
                'start_time' => '13:30',
                'end_time' => '15:30',
            ])
            ->call('save')
            ->assertHasFormErrors(['start_time']);

        $this->assertSame('2026-09-12', $kedua->fresh()->reservation_date->toDateString());
    }

    public function test_a_legal_gap_saves_from_the_form(): void
    {
        $this->acaraPagi();

        Livewire::test(CreateReservation::class)
            ->fillForm($this->isian(['start_time' => '14:00', 'end_time' => '16:00']))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(2, Reservation::count());
    }

    /**
     * Aturan keras diperiksa lebih dulu daripada aturan lunak.
     *
     * Tumpang tindih di ballroom dengan Remark kosong melanggar keduanya. Kalau
     * pesan "tulis alasannya di Remark" yang muncul duluan, staf menulis
     * alasan, menyimpan lagi, lalu ditolak juga — dan pesan pertama itu
     * ternyata menyuruh hal yang tidak pernah bisa berhasil.
     */
    public function test_an_overlap_in_a_ballroom_asks_for_a_new_time_not_a_remark(): void
    {
        $this->acaraPagi();

        Livewire::test(CreateReservation::class)
            ->fillForm($this->isian(['start_time' => '11:00', 'end_time' => '12:00']))
            ->call('create')
            ->assertHasFormErrors(['start_time'])
            ->assertHasNoFormErrors(['remark']);
    }

    /**
     * Kembaran persis tetap berbunyi sebagai duplikat, di kolom Nama tamu —
     * sama seperti pengecualian duplikat di aturan #12.
     */
    public function test_an_exact_duplicate_is_still_reported_as_a_duplicate(): void
    {
        $this->acaraPagi();

        Livewire::test(CreateReservation::class)
            ->fillForm($this->isian([
                'guest_name' => 'Ibu Sari',
                'start_time' => '10:00',
                'end_time' => '13:00',
            ]))
            ->call('create')
            ->assertHasFormErrors(['guest_name'])
            ->assertHasNoFormErrors(['start_time']);
    }
}
