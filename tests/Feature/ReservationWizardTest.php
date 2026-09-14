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

/**
 * Wizard tiga langkah di halaman Create.
 *
 * CARA MEMBUKTIKAN "TERTAHAN DI LANGKAH": lewat event next-wizard-step, BUKAN
 * assertWizardCurrentStep(). Wizard::nextStep() menaikkan nomor langkah di server
 * SEBELUM validasi, dan nomor itu tidak tersimpan antar-request — yang memegang
 * langkah sebenarnya adalah Alpine di peramban, yang hanya berpindah ketika server
 * mengirim next-wizard-step. Event itu tidak terkirim kalau validasi (bawaan
 * maupun pemeriksaan di afterValidation) melempar. assertWizardCurrentStep()
 * membaca nomor server yang sudah terlanjur naik, jadi tidak bisa membuktikannya.
 *
 * Karena alasan yang sama, langkah 2 diperiksa lewat goToWizardStep(3), yang
 * mengirim nomor langkah secara eksplisit. goToNextWizardStep() dua kali berturut
 * memvalidasi langkah 1 lagi.
 */
class ReservationWizardTest extends TestCase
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
        $this->actingAs($this->staf);
    }

    private function area(string $nama): Area
    {
        return Area::where('name', $nama)->sole();
    }

    private function acara(string $area, string $mulai, ?string $selesai, string $tamu = 'Ibu Sari'): Reservation
    {
        return Reservation::factory()->create([
            'area_id' => $this->area($area)->id,
            'reservation_date' => '2026-10-05',
            'start_time' => $mulai,
            'end_time' => $selesai,
            'guest_name' => $tamu,
            'pic_id' => $this->staf->id,
        ]);
    }

    private function jadwal(string $kategori, string $area, string $mulai, ?string $selesai = null): array
    {
        return [
            'reservation_date' => '2026-10-05',
            'kategori' => $kategori,
            'area_id' => $this->area($area)->id,
            'start_time' => $mulai,
            'has_end_time' => $selesai !== null,
            'end_time' => $selesai,
            'pax' => 40,
        ];
    }

    private function tamu(string $nama = 'Bapak Budi'): array
    {
        return [
            'guest_name' => $nama,
            'phone' => '08123456789',
            'pic_id' => $this->staf->id,
            'idempotency_key' => (string) Str::uuid(),
        ];
    }

    public function test_create_is_a_three_step_wizard(): void
    {
        Livewire::test(CreateReservation::class)
            ->assertWizardStepExists(3)
            ->assertSee('Jadwal & tempat')
            ->assertSee('Tamu')
            ->assertSee('Menu & catatan');
    }

    /**
     * Jeda ballroom ditolak saat "Berikutnya" di langkah 1, errornya di Jam mulai
     * DI LANGKAH ITU — bukan baru saat Simpan di langkah 3, tempat errornya tidak
     * terlihat.
     */
    public function test_step_one_holds_on_a_cleaning_buffer_violation(): void
    {
        $this->acara('BALLROOM 1', '10:00', '13:00');

        Livewire::test(CreateReservation::class)
            ->fillForm($this->jadwal('ballroom', 'BALLROOM 1', '13.00', '15.00'))
            ->goToNextWizardStep()
            ->assertHasFormErrors(['start_time'])
            ->assertNotDispatched('next-wizard-step');
    }

    /** Rentang yang diketik di satu kolom dinormalkan dulu, baru diperiksa. */
    public function test_a_typed_range_is_normalised_before_the_step_check(): void
    {
        $this->acara('BALLROOM 1', '10:00', '13:00');

        Livewire::test(CreateReservation::class)
            ->fillForm($this->jadwal('ballroom', 'BALLROOM 1', '13.00-15.00'))
            ->goToNextWizardStep()
            ->assertHasFormErrors(['start_time'])
            ->assertNotDispatched('next-wizard-step');

        Livewire::test(CreateReservation::class)
            ->fillForm($this->jadwal('ballroom', 'BALLROOM 1', '14.00-16.00'))
            ->goToNextWizardStep()
            ->assertHasNoFormErrors()
            ->assertDispatched('next-wizard-step');
    }

    /**
     * Bentrok area biasa hanya peringatan di langkah 1 — Remark baru ada di
     * langkah 3, jadi menolaknya di sini menyuruh staf mengisi kolom yang belum
     * terlihat.
     */
    public function test_an_ordinary_area_conflict_only_warns_on_step_one(): void
    {
        $this->acara('VIP 1', '12:00', '14:00');

        Livewire::test(CreateReservation::class)
            ->fillForm($this->jadwal('restaurant', 'VIP 1', '12.00', '14.00'))
            ->goToNextWizardStep()
            ->assertHasNoFormErrors()
            ->assertDispatched('next-wizard-step')
            ->assertNotified('Area bentrok');
    }

    /** goToWizardStep(3) memvalidasi langkah 2 — lihat docblock kelas. */
    public function test_step_two_holds_on_an_exact_duplicate(): void
    {
        $this->acara('VIP 1', '12:00', null, 'Ibu Sari');

        Livewire::test(CreateReservation::class)
            ->fillForm([...$this->jadwal('restaurant', 'VIP 1', '12.00'), ...$this->tamu('Ibu Sari')])
            ->goToWizardStep(3)
            ->assertHasFormErrors(['guest_name'])
            ->assertNotDispatched('next-wizard-step');
    }

    public function test_step_two_lets_a_new_guest_through(): void
    {
        Livewire::test(CreateReservation::class)
            ->fillForm([...$this->jadwal('restaurant', 'FOYE', '12.00'), ...$this->tamu('Bapak Baru')])
            ->goToWizardStep(3)
            ->assertHasNoFormErrors()
            ->assertDispatched('next-wizard-step');
    }

    public function test_the_whole_wizard_saves_through_the_writer(): void
    {
        Livewire::test(CreateReservation::class)
            ->fillForm([
                ...$this->jadwal('ballroom', 'GRAND BALLROOM', '18.00', '21.00'),
                ...$this->tamu('Keluarga Wijaya'),
                'remark' => 'Dekor putih.',
            ])
            ->goToWizardStep(2)
            ->assertDispatched('next-wizard-step')
            ->goToWizardStep(3)
            ->assertDispatched('next-wizard-step')
            ->call('create')
            ->assertHasNoFormErrors();

        $tersimpan = Reservation::where('guest_name', 'Keluarga Wijaya')->sole();
        $this->assertSame('GRAND BALLROOM', $tersimpan->area->name);
        $this->assertSame('18:00', (string) $tersimpan->start_time);
        $this->assertNotNull($tersimpan->reservation_number);
    }

    /**
     * Ringkasan di langkah 3: satu teks utuh, termasuk rentang jam (aturan #18).
     * Ketiga langkah dirender sekaligus (Alpine yang menampilkan salah satunya),
     * jadi isinya bisa diperiksa tanpa berpindah langkah.
     */
    public function test_step_three_summarises_the_booking(): void
    {
        Livewire::test(CreateReservation::class)
            ->fillForm([...$this->jadwal('ballroom', 'BALLROOM 2', '19.00', '21.30'), ...$this->tamu('Keluarga Wijaya')])
            ->assertSee('19:00–21:30')
            ->assertSee('BALLROOM 2 · Ballroom')
            ->assertSee('Keluarga Wijaya');
    }

    public function test_edit_shows_the_three_sections_without_a_wizard(): void
    {
        $reservasi = $this->acara('FOYE', '12:00', null);

        Livewire::test(EditReservation::class, ['record' => $reservasi->getKey()])
            ->assertSee('Jadwal & tempat')
            ->assertSee('Tamu')
            ->assertSee('Menu & catatan')
            ->fillForm(['pax' => 55])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(55, $reservasi->fresh()->pax);
    }
}
