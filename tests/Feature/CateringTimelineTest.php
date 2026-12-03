<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Catering;
use App\Models\Reservation;
use App\Models\User;
use App\Services\CateringTimeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringTimelineTest extends TestCase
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
            'event_date' => '2026-12-24',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'client_name' => 'Pertamina',
            'phone' => '08123456789',
            'email' => 'rina@pertamina.test',
            'contact_person' => 'Bu Rina',
            'pic_id' => $this->pic->id,
            'created_by' => $this->pic->id,
        ], $lain));
    }

    private function hasil(bool $publik = false): array
    {
        return app(CateringTimeline::class)->forDate('2026-12-24', $publik);
    }

    public function test_a_block_is_placed_by_its_minutes(): void
    {
        $this->catering();

        $blok = $this->hasil()['blok'][0];

        $this->assertEqualsWithDelta(600 / 1440 * 100, $blok['atas'], 0.01);
        $this->assertEqualsWithDelta(120 / 1440 * 100, $blok['tinggi'], 0.01);
        $this->assertEqualsWithDelta(100.0, $blok['lebar'], 0.01);
        $this->assertFalse($blok['tanpa_jam_selesai']);
    }

    public function test_overlapping_caterings_share_width(): void
    {
        $this->catering();
        $this->catering(['start_time' => '10:30', 'end_time' => '13:00', 'client_name' => 'BCA']);

        $blok = $this->hasil()['blok'];

        $this->assertCount(2, $blok);
        $this->assertEqualsWithDelta(50.0, $blok[0]['lebar'], 0.01);
        $this->assertEqualsWithDelta(50.0, $blok[1]['lebar'], 0.01);
        $this->assertEqualsWithDelta(0.0, $blok[0]['geser'], 0.01);
        $this->assertEqualsWithDelta(50.0, $blok[1]['geser'], 0.01);
    }

    public function test_back_to_back_caterings_keep_full_width(): void
    {
        $this->catering();
        $this->catering(['start_time' => '12:00', 'end_time' => '14:00', 'client_name' => 'BCA']);

        foreach ($this->hasil()['blok'] as $blok) {
            $this->assertEqualsWithDelta(100.0, $blok['lebar'], 0.01);
        }
    }

    public function test_missing_end_time_uses_default_duration(): void
    {
        $this->catering(['end_time' => null]);

        $blok = $this->hasil()['blok'][0];

        $this->assertEqualsWithDelta(120 / 1440 * 100, $blok['tinggi'], 0.01);
        $this->assertTrue($blok['tanpa_jam_selesai']);
    }

    public function test_late_start_without_end_is_clipped_at_midnight(): void
    {
        $this->catering(['start_time' => '23:30', 'end_time' => null]);

        $blok = $this->hasil()['blok'][0];

        $this->assertEqualsWithDelta(100.0, $blok['atas'] + $blok['tinggi'], 0.01);
    }

    public function test_public_mode_never_loads_private_columns(): void
    {
        $this->catering();

        $catering = $this->hasil(publik: true)['blok'][0]['catering'];

        foreach (['phone', 'email', 'contact_person'] as $kolom) {
            $this->assertArrayNotHasKey($kolom, $catering->getAttributes());
        }

        $this->assertSame('Pertamina', $catering->client_name);
    }

    public function test_public_mode_drops_cancelled_but_cms_keeps_it(): void
    {
        $this->catering(['status' => ReservationStatus::Cancelled->value]);

        $this->assertCount(0, $this->hasil(publik: true)['blok']);
        $this->assertCount(1, $this->hasil()['blok']);
    }

    public function test_other_dates_and_deleted_caterings_are_left_out(): void
    {
        $this->catering(['event_date' => '2026-12-25']);
        $this->catering()->delete();

        $this->assertCount(0, $this->hasil()['blok']);
    }

    public function test_reservations_never_appear(): void
    {
        Reservation::factory()->create([
            'reservation_date' => '2026-12-24',
            'guest_name' => 'Tamu Reservasi',
        ]);

        $this->assertCount(0, $this->hasil()['blok']);
    }

    public function test_menus_and_pic_are_loaded(): void
    {
        $this->catering();

        $catering = $this->hasil(publik: true)['blok'][0]['catering'];

        $this->assertTrue($catering->relationLoaded('menus'));
        $this->assertSame('Ratna PIC', $catering->pic->name);
    }
}
