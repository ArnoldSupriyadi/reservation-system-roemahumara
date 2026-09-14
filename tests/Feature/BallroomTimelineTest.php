<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Area;
use App\Models\Reservation;
use App\Services\BallroomTimeline;
use Carbon\Carbon;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BallroomTimelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
    }

    private function booking(string $area, string $mulai, ?string $selesai, array $lain = []): Reservation
    {
        return Reservation::factory()->create(array_merge([
            'area_id' => Area::where('name', $area)->sole()->id,
            'reservation_date' => '2026-09-11',
            'start_time' => $mulai,
            'end_time' => $selesai,
        ], $lain));
    }

    private function blok(array $hasil, string $jenis = 'acara'): array
    {
        return array_values(array_filter($hasil['blok'], fn ($b) => $b['jenis'] === $jenis));
    }

    private function hari(bool $publik = false): array
    {
        return app(BallroomTimeline::class)->forDate('2026-09-11', $publik);
    }

    public function test_the_three_ballrooms_are_the_columns(): void
    {
        $this->assertSame(
            ['BALLROOM 1', 'BALLROOM 2', 'GRAND BALLROOM'],
            array_column($this->hari()['kolom'], 'nama'),
        );
    }

    /**
     * Kolomnya dari data, bukan daftar nama: area tanpa jeda bukan kolom, dan
     * reservasinya tidak ikut termuat.
     */
    public function test_an_area_without_a_buffer_is_not_a_column(): void
    {
        $this->booking('VIP 1', '10:00', '13:00');

        $hasil = $this->hari();

        $this->assertNotContains('VIP 1', array_column($hasil['kolom'], 'nama'));
        $this->assertSame([], $this->blok($hasil));
    }

    /**
     * 10:00 adalah menit ke-600 dari 1440, jadi 41,666…% dari atas.
     * Durasi tiga jam adalah 180 dari 1440, jadi 12,5% tinggi.
     */
    public function test_a_block_is_placed_by_its_minutes(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $blok = $this->blok($this->hari())[0];

        $this->assertEqualsWithDelta(41.666, $blok['atas'], 0.01);
        $this->assertEqualsWithDelta(12.5, $blok['tinggi'], 0.01);
    }

    /** Tanpa jam selesai: durasi bawaan, sama seperti kedua pemeriksa. */
    public function test_a_block_without_an_end_time_uses_the_default_duration(): void
    {
        config(['reservation.default_duration_minutes' => 120]);
        $this->booking('BALLROOM 1', '10:00', null);

        $blok = $this->blok($this->hari())[0];

        $this->assertEqualsWithDelta(120 / 1440 * 100, $blok['tinggi'], 0.01);
    }

    public function test_cleaning_bands_appear_on_both_sides(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $bersih = $this->blok($this->hari(), 'bersih');

        $this->assertCount(2, $bersih, 'Pita bersih-bersih harus ada sebelum dan sesudah acara.');
        $this->assertEqualsWithDelta(37.5, $bersih[0]['atas'], 0.01);  // 09:00
        $this->assertEqualsWithDelta(54.166, $bersih[1]['atas'], 0.01); // 13:00
        $this->assertEqualsWithDelta(62.5 / 15, $bersih[0]['tinggi'], 0.01); // 60 menit
    }

    /**
     * GRAND BALLROOM membentang ketiga kolom, mulai dari kolom PALING KIRI —
     * bukan dari kolomnya sendiri, yang ada di ujung kanan dan akan membuat
     * bloknya keluar dari layar.
     */
    public function test_grand_ballroom_spans_all_three_columns_from_the_left(): void
    {
        $this->booking('GRAND BALLROOM', '15:00', '17:00');

        $blok = $this->blok($this->hari())[0];

        $this->assertSame(0, $blok['kolom']);
        $this->assertSame(3, $blok['rentang_kolom']);
    }

    /**
     * area_overlaps disimpan dua arah, jadi BALLROOM 1 juga "beririsan" dengan
     * GRAND. Bagian tidak boleh membentang ke keseluruhannya — diuji kedua
     * bagian, terpisah.
     */
    public function test_ballroom_one_does_not_span(): void
    {
        $this->booking('BALLROOM 1', '15:00', '17:00');

        $blok = $this->blok($this->hari())[0];

        $this->assertSame(0, $blok['kolom']);
        $this->assertSame(1, $blok['rentang_kolom']);
    }

    public function test_ballroom_two_does_not_span(): void
    {
        $this->booking('BALLROOM 2', '15:00', '17:00');

        $blok = $this->blok($this->hari())[0];

        $this->assertSame(1, $blok['kolom']);
        $this->assertSame(1, $blok['rentang_kolom']);
    }

    /**
     * Data lama bisa sudah tumpang tindih — aturan jeda berlaku saat menyimpan,
     * bukan saat membaca. Keduanya harus tetap tergambar; blok yang menutupi
     * blok lain membuat acara yang ada terlihat hilang.
     */
    public function test_two_overlapping_blocks_share_the_width(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');
        $this->booking('BALLROOM 1', '11:00', '12:00');

        $blok = $this->blok($this->hari());

        $this->assertCount(2, $blok);
        $this->assertEqualsWithDelta(50.0, $blok[0]['lebar'], 0.01);
        $this->assertEqualsWithDelta(50.0, $blok[1]['lebar'], 0.01);
        $this->assertEqualsWithDelta(0.0, $blok[0]['geser'], 0.01);
        $this->assertEqualsWithDelta(50.0, $blok[1]['geser'], 0.01);
    }

    public function test_blocks_in_different_columns_keep_full_width(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');
        $this->booking('BALLROOM 2', '10:00', '13:00');

        foreach ($this->blok($this->hari()) as $blok) {
            $this->assertEqualsWithDelta(100.0, $blok['lebar'], 0.01);
            $this->assertEqualsWithDelta(0.0, $blok['geser'], 0.01);
        }
    }

    public function test_a_cancelled_booking_is_absent_from_the_public_surface(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00', [
            'status' => ReservationStatus::Cancelled->value,
        ]);

        $this->assertSame([], $this->hari(publik: true)['blok']);
    }

    /**
     * Staf tetap melihatnya (dicoret di Blade), tapi tanpa pita bersih-bersih:
     * reservasi batal tidak memakai tempat, jadi tidak ada yang perlu
     * dibersihkan — sejalan dengan CleaningBufferChecker.
     */
    public function test_a_cancelled_booking_is_shown_to_staff_without_cleaning_bands(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00', [
            'status' => ReservationStatus::Cancelled->value,
        ]);

        $hasil = $this->hari();

        $this->assertCount(1, $this->blok($hasil));
        $this->assertSame([], $this->blok($hasil, 'bersih'));
    }

    /**
     * Aturan #10: phone dan email tidak pernah DIMUAT untuk permukaan publik —
     * diperiksa di atribut model, bukan menunggu bocor di Blade.
     */
    public function test_the_public_surface_never_loads_private_columns(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00', [
            'phone' => '08123456789',
            'email' => 'tamu@contoh.test',
        ]);

        $reservasi = $this->blok($this->hari(publik: true))[0]['reservasi'];

        $this->assertArrayNotHasKey('phone', $reservasi->getAttributes());
        $this->assertArrayNotHasKey('email', $reservasi->getAttributes());
        $this->assertArrayHasKey('guest_name', $reservasi->getAttributes());
    }

    public function test_a_readable_date_is_kept(): void
    {
        $this->assertSame('2026-09-11', BallroomTimeline::tanggal('2026-09-11'));
    }

    /**
     * Parameter tanggal datang dari URL, yang bisa diketik sembarangan. Yang
     * tidak terbaca jatuh ke hari ini, tidak melempar — halaman publik tidak
     * boleh tumbang gara-gara URL. Tanggal yang "melimpah" (bulan 13) juga
     * ditolak, bukan digeser diam-diam ke tahun berikutnya.
     */
    public function test_an_unreadable_date_falls_back_to_today(): void
    {
        $this->travelTo(Carbon::parse('2026-09-11 10:30:00'));

        foreach (['', 'abc', '2026-13-45', '2026-02-30', '11-09-2026', null, ['2026-09-12'], 20260912] as $masukan) {
            $this->assertSame('2026-09-11', BallroomTimeline::tanggal($masukan), var_export($masukan, true));
        }
    }

    public function test_shifting_a_date_crosses_months(): void
    {
        $this->assertSame('2026-09-10', BallroomTimeline::geser('2026-09-11', -1));
        $this->assertSame('2026-10-01', BallroomTimeline::geser('2026-09-30', 1));
    }

    /**
     * Posisi garis "sekarang" hanya ada pada hari ini, dan dihitung dari jam
     * venue (APP_TIMEZONE), sama seperti blok-bloknya.
     */
    public function test_the_now_position_exists_only_on_today(): void
    {
        $this->travelTo(Carbon::parse('2026-09-11 10:30:00'));

        $hariIni = $this->hari();
        $this->assertTrue($hariIni['hari_ini']);
        $this->assertEqualsWithDelta(630 / 1440 * 100, $hariIni['sekarang'], 0.01);

        $besok = app(BallroomTimeline::class)->forDate('2026-09-12');
        $this->assertFalse($besok['hari_ini']);
        $this->assertNull($besok['sekarang']);
    }

    public function test_another_date_is_empty(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $this->assertSame([], app(BallroomTimeline::class)->forDate('2026-09-12')['blok']);
    }
}
