<?php

namespace Tests\Feature;

use App\Exceptions\InvalidReservationException;
use App\Filament\Resources\Reservations\Pages\CreateReservation;
use App\Models\Area;
use App\Models\Reservation;
use App\Models\User;
use App\Services\CleaningBufferChecker;
use App\Services\ReservationWriter;
use Database\Seeders\MasterSeeder;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pesan jeda bersih-bersih yang mudah dibaca.
 *
 * Di form: satu butir per acara penghalang, dengan area, jam terpakai, dan jam
 * yang boleh ditebalkan. Di ReservationWriter (seeder, tinker): tetap teks biasa.
 * Keduanya dirakit dari potongan data yang sama di CleaningBufferViolation.
 */
class CleaningBufferMessageTest extends TestCase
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

    private function acara(string $area, string $mulai, string $selesai, string $tamu): Reservation
    {
        return Reservation::factory()->create([
            'area_id' => Area::where('name', $area)->sole()->id,
            'reservation_date' => '2026-10-05',
            'start_time' => $mulai,
            'end_time' => $selesai,
            'guest_name' => $tamu,
            'pic_id' => $this->staf->id,
        ]);
    }

    private function pelanggaranUntukBallroomSatu(string $mulai, string $selesai)
    {
        return app(CleaningBufferChecker::class)->check(
            Area::where('name', 'BALLROOM 1')->sole()->id,
            '2026-10-05',
            $mulai,
            $selesai,
        );
    }

    public function test_the_html_form_bolds_area_used_time_and_allowed_time(): void
    {
        $acara = $this->acara('BALLROOM 1', '10:00', '13:00', 'Ratna Sarumpat');

        $html = $this->pelanggaranUntukBallroomSatu('13:00', '15:00')->first()->html()->toHtml();

        $this->assertStringContainsString('<strong>BALLROOM 1</strong>', $html);
        $this->assertStringContainsString('<strong>10:00–13:00</strong>', $html);
        $this->assertStringContainsString('mulai jam <strong>14:00</strong>', $html);
        $this->assertStringNotContainsString('paling awal', $html);
        $this->assertStringContainsString('Ratna Sarumpat', $html);

        // Nomor reservasi tidak ditampilkan di pesan form (permintaan Arnold,
        // 2026-09-14): nama tamu dan jamnya sudah cukup untuk menunjuk acaranya.
        $this->assertStringNotContainsString($acara->reservation_number, $html);
    }

    /**
     * Nama tamu adalah isian pengguna, dan pesan ini dirender sebagai HTML
     * (allowHtmlValidationMessages). Tanpa escape, nama tamu berisi tag bisa
     * menyisipkan markup ke halaman staf.
     */
    public function test_the_guest_name_is_escaped_in_the_html_form(): void
    {
        $this->acara('BALLROOM 1', '10:00', '13:00', '<b>Tamu Nakal</b>');

        $html = $this->pelanggaranUntukBallroomSatu('13:00', '15:00')->first()->html()->toHtml();

        $this->assertStringNotContainsString('<b>Tamu Nakal</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;Tamu Nakal&lt;/b&gt;', $html);
    }

    /** ReservationWriter (seeder, tinker) tetap mendapat teks biasa, tanpa tag. */
    public function test_the_writer_message_stays_plain_text(): void
    {
        $this->acara('BALLROOM 1', '10:00', '13:00', 'Ratna Sarumpat');

        try {
            app(ReservationWriter::class)->create([
                'reservation_date' => '2026-10-05',
                'guest_name' => 'Bapak Budi',
                'phone' => '08123456789',
                'pic_id' => $this->staf->id,
                'area_id' => Area::where('name', 'BALLROOM 1')->sole()->id,
                'start_time' => '13:00',
                'end_time' => '15:00',
                'pax' => 30,
            ], 'kunci-pesan', $this->staf);
            $this->fail('Seharusnya ditolak.');
        } catch (InvalidReservationException $e) {
            $this->assertStringNotContainsString('<strong>', $e->getMessage());
            $this->assertStringContainsString('BALLROOM 1 dipakai 10:00–13:00', $e->getMessage());
            $this->assertStringContainsString('paling awal mulai 14:00', $e->getMessage());
        }
    }

    /**
     * Dua penghalang = dua pesan terpisah di kolom Jam mulai, bukan satu
     * paragraf panjang — dan dirender sebagai HTML, sehingga tebalnya terlihat.
     */
    public function test_each_blocker_is_its_own_message_rendered_as_html(): void
    {
        $this->acara('BALLROOM 1', '11:00', '15:00', 'Ratna Sarumpat');
        $this->acara('BALLROOM 2', '11:00', '14:00', 'Image Dragons');

        $halaman = Livewire::test(CreateReservation::class)
            ->fillForm([
                'reservation_date' => '2026-10-05',
                'kategori' => 'ballroom',
                'area_id' => Area::where('name', 'GRAND BALLROOM')->sole()->id,
                'start_time' => '09.00',
                'has_end_time' => true,
                'end_time' => '10.30',
                'pax' => 40,
            ])
            ->goToNextWizardStep()
            ->assertHasFormErrors(['start_time']);

        $pesan = $halaman->errors()->get('data.start_time');

        $this->assertCount(2, $pesan);
        $this->assertStringContainsString('<strong>BALLROOM 1</strong>', $pesan[0]);
        $this->assertStringContainsString('<strong>BALLROOM 2</strong>', $pesan[1]);

        // "selesai jam", bukan "paling lambat selesai" (permintaan Arnold).
        $this->assertStringContainsString('selesai jam <strong>10:00</strong>', $pesan[0]);
        $this->assertStringNotContainsString('paling lambat', $pesan[0]);

        // Dirender tanpa di-escape: tebalnya benar-benar sampai ke halaman.
        $halaman->assertSeeHtml('<strong>BALLROOM 1</strong>');
    }
}
