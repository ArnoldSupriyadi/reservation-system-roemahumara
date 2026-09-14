<?php

namespace Tests\Feature;

use App\Exceptions\DuplicateReservationException;
use App\Exceptions\InvalidReservationException;
use App\Models\Area;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationWriter;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CleaningBufferWriterTest extends TestCase
{
    use RefreshDatabase;

    private User $aktor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
        $this->aktor = User::factory()->create();
    }

    private function data(string $area, string $mulai, string $selesai, array $lain = []): array
    {
        return array_merge([
            'reservation_date' => '2026-09-11',
            'guest_name' => 'Ibu Sari',
            'phone' => '08123456789',
            'pic_id' => $this->aktor->id,
            'area_id' => Area::where('name', $area)->sole()->id,
            'start_time' => $mulai,
            'end_time' => $selesai,
            'pax' => 50,
        ], $lain);
    }

    public function test_the_writer_refuses_a_booking_that_breaks_the_buffer(): void
    {
        Reservation::factory()->create($this->data('BALLROOM 1', '10:00', '13:00'));

        $this->expectException(InvalidReservationException::class);

        app(ReservationWriter::class)->create(
            $this->data('BALLROOM 1', '13:00', '15:00', ['guest_name' => 'Pak Budi']),
            'kunci-1',
            $this->aktor,
        );
    }

    /**
     * Remark TIDAK membukakan jalan.
     *
     * Bentrok area biasa bisa disimpan begitu alasannya ditulis (aturan #12).
     * Jeda ballroom tidak: pemilik sistem memilih penolakan keras, jadi
     * penjagaannya harus berjalan sebelum jalan pintas Remark itu.
     */
    public function test_filling_the_remark_does_not_open_a_way_through(): void
    {
        Reservation::factory()->create($this->data('BALLROOM 1', '10:00', '13:00'));

        $this->expectException(InvalidReservationException::class);

        app(ReservationWriter::class)->create(
            $this->data('BALLROOM 1', '13:00', '15:00', [
                'guest_name' => 'Pak Budi',
                'remark' => 'acara sama, tim sama',
            ]),
            'kunci-2',
            $this->aktor,
        );
    }

    public function test_the_message_names_the_earliest_allowed_start(): void
    {
        Reservation::factory()->create($this->data('BALLROOM 1', '10:00', '13:00'));

        try {
            app(ReservationWriter::class)->create(
                $this->data('BALLROOM 1', '13:00', '15:00', ['guest_name' => 'Pak Budi']),
                'kunci-3',
                $this->aktor,
            );
            $this->fail('Seharusnya ditolak.');
        } catch (InvalidReservationException $e) {
            $this->assertStringContainsString('14:00', $e->getMessage());
            $this->assertStringContainsString('BALLROOM 1', $e->getMessage());
            $this->assertStringContainsString('Ibu Sari', $e->getMessage());
        }
    }

    public function test_a_legal_gap_still_saves(): void
    {
        Reservation::factory()->create($this->data('BALLROOM 1', '10:00', '13:00'));

        $tersimpan = app(ReservationWriter::class)->create(
            $this->data('BALLROOM 1', '14:00', '16:00', ['guest_name' => 'Pak Budi']),
            'kunci-4',
            $this->aktor,
        );

        $this->assertNotNull($tersimpan->getKey());
    }

    /**
     * Mengubah pax pada reservasi ballroom yang sudah ada tidak boleh ditolak
     * oleh jedanya sendiri — pemeriksaan memakai keadaan HASIL perubahan, dan
     * reservasi yang sedang disunting dikecualikan.
     */
    public function test_editing_something_unrelated_still_saves(): void
    {
        $booking = Reservation::factory()->create($this->data('BALLROOM 1', '10:00', '13:00'));

        $hasil = app(ReservationWriter::class)->update(
            $booking,
            ['pax' => 80],
            $booking->version,
            $this->aktor,
        );

        $this->assertSame(80, $hasil->pax);
    }

    /**
     * Mengubah jam lewat update() juga tertangkap, bukan hanya create().
     */
    public function test_moving_a_booking_too_close_is_refused_on_update(): void
    {
        Reservation::factory()->create($this->data('BALLROOM 1', '10:00', '13:00'));
        $kedua = Reservation::factory()->create(
            $this->data('BALLROOM 1', '15:00', '17:00', ['guest_name' => 'Pak Budi'])
        );

        $this->expectException(InvalidReservationException::class);

        app(ReservationWriter::class)->update(
            $kedua,
            ['start_time' => '13:30'],
            $kedua->version,
            $this->aktor,
        );
    }

    /**
     * Duplikat persis di ballroom tetap berbunyi sebagai DUPLIKAT.
     *
     * Kembaran persis juga terbaca melanggar jeda, karena jamnya sama. Pesan
     * "sudah ada reservasi atas nama X" jauh lebih menolong daripada "jeda
     * bersih-bersih" — alasan yang sama dengan pengecualian duplikat di aturan
     * #12. Tanpa pengecualian ini, staf yang tanpa sengaja menyimpan dua kali
     * akan mencari-cari masalah jam yang tidak ada.
     */
    public function test_an_exact_duplicate_is_still_reported_as_a_duplicate(): void
    {
        Reservation::factory()->create($this->data('BALLROOM 1', '10:00', '13:00'));

        $this->expectException(DuplicateReservationException::class);

        app(ReservationWriter::class)->create(
            $this->data('BALLROOM 1', '10:00', '13:00'),
            'kunci-kembar',
            $this->aktor,
        );
    }
}
