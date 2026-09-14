<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Area;
use App\Models\Reservation;
use App\Services\CleaningBufferChecker;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CleaningBufferCheckerTest extends TestCase
{
    use RefreshDatabase;

    private function area(string $nama): Area
    {
        return Area::where('name', $nama)->sole();
    }

    private function booking(string $area, string $mulai, string $selesai, array $lain = []): Reservation
    {
        return Reservation::factory()->create(array_merge([
            'area_id' => $this->area($area)->id,
            'reservation_date' => '2026-09-11',
            'start_time' => $mulai,
            'end_time' => $selesai,
        ], $lain));
    }

    private function periksa(string $area, string $mulai, string $selesai)
    {
        return app(CleaningBufferChecker::class)->check(
            $this->area($area)->id,
            '2026-09-11',
            $mulai,
            $selesai,
        );
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
    }

    public function test_a_gap_of_exactly_the_buffer_is_allowed(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $this->assertTrue($this->periksa('BALLROOM 1', '14:00', '16:00')->isEmpty());
    }

    public function test_a_gap_shorter_than_the_buffer_is_refused(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $this->assertCount(1, $this->periksa('BALLROOM 1', '13:59', '16:00'));
    }

    public function test_touching_end_to_start_is_refused(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $this->assertCount(1, $this->periksa('BALLROOM 1', '13:00', '15:00'));
    }

    /**
     * Dari arah sebelum juga, bukan hanya sesudah.
     *
     * Ruangan yang harus dibereskan tidak peduli booking mana yang dicatat
     * lebih dulu; yang dijaga adalah jaraknya.
     */
    public function test_the_gap_is_required_from_the_earlier_side_too(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $this->assertCount(1, $this->periksa('BALLROOM 1', '08:00', '10:00'));
    }

    public function test_an_overlap_is_refused_as_well(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $this->assertCount(1, $this->periksa('BALLROOM 1', '11:00', '12:00'));
    }

    public function test_grand_ballroom_blocks_ballroom_one(): void
    {
        $this->booking('GRAND BALLROOM', '15:00', '17:00');

        $this->assertCount(1, $this->periksa('BALLROOM 1', '17:30', '19:00'));
    }

    /**
     * Diuji dua arah TERPISAH: relasi satu arah lolos kalau hanya diperiksa
     * dari sisi keseluruhan (pelajaran MasterSeederTest).
     */
    public function test_ballroom_two_blocks_grand_ballroom(): void
    {
        $this->booking('BALLROOM 2', '15:00', '17:00');

        $this->assertCount(1, $this->periksa('GRAND BALLROOM', '17:30', '19:00'));
    }

    public function test_an_area_without_a_buffer_is_untouched(): void
    {
        $this->booking('VIP 1', '10:00', '13:00');

        $this->assertTrue($this->periksa('VIP 1', '13:00', '15:00')->isEmpty());
    }

    public function test_a_cancelled_booking_does_not_need_cleaning(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00', [
            'status' => ReservationStatus::Cancelled->value,
        ]);

        $this->assertTrue($this->periksa('BALLROOM 1', '13:00', '15:00')->isEmpty());
    }

    public function test_a_different_date_is_untouched(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $hasil = app(CleaningBufferChecker::class)->check(
            $this->area('BALLROOM 1')->id,
            '2026-09-12',
            '13:00',
            '15:00',
        );

        $this->assertTrue($hasil->isEmpty());
    }

    public function test_the_violation_says_the_earliest_allowed_start(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $pelanggaran = $this->periksa('BALLROOM 1', '13:00', '15:00')->first();

        $this->assertSame('14:00', (string) $pelanggaran->earliestStart);
        $this->assertNull($pelanggaran->latestEnd);
    }

    public function test_a_blocker_that_comes_later_says_the_latest_allowed_end(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $pelanggaran = $this->periksa('BALLROOM 1', '08:00', '10:00')->first();

        $this->assertSame('09:00', (string) $pelanggaran->latestEnd);
        $this->assertNull($pelanggaran->earliestStart);
    }

    /**
     * Jam mulai yang tidak terbaca bukan urusan pemeriksa ini — itu tugas
     * validasi form. Yang dijaga: pemeriksa tidak tumbang dengan error PHP,
     * karena ia berjalan pada setiap penyimpanan lewat ReservationWriter.
     */
    public function test_an_unreadable_start_time_is_left_to_validation(): void
    {
        $this->booking('BALLROOM 1', '10:00', '13:00');

        $hasil = app(CleaningBufferChecker::class)->check(
            $this->area('BALLROOM 1')->id,
            '2026-09-11',
            '',
            null,
        );

        $this->assertTrue($hasil->isEmpty());
    }

    public function test_the_reservation_being_edited_is_ignored(): void
    {
        $booking = $this->booking('BALLROOM 1', '10:00', '13:00');

        $hasil = app(CleaningBufferChecker::class)->check(
            $booking->area_id,
            '2026-09-11',
            '10:00',
            '13:00',
            $booking->getKey(),
        );

        $this->assertTrue($hasil->isEmpty());
    }
}
