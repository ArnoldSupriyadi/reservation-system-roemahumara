<?php

namespace Tests\Feature;

use App\Exceptions\InvalidCateringException;
use App\Exceptions\StaleCateringException;
use App\Models\Area;
use App\Models\Catering;
use App\Models\Client;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\User;
use App\Services\CateringWriter;
use App\Services\ReservationWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CateringWriterTest extends TestCase
{
    use RefreshDatabase;

    private CateringWriter $writer;

    private User $actor;

    private Client $klien;

    protected function setUp(): void
    {
        parent::setUp();

        $this->writer = app(CateringWriter::class);
        $this->actor = User::factory()->create();
        $this->actingAs($this->actor);
        $this->klien = Client::factory()->create(['name' => 'Pertamina']);
    }

    private function payload(array $lain = []): array
    {
        return array_merge([
            'event_date' => '2026-12-24',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'client_id' => $this->klien->id,
            'contact_person' => 'Bu Rina',
            'phone' => '08123456789',
            'email' => null,
            'location' => 'Gedung Pertamina, Jl. Medan Merdeka Timur 1A',
            'pax' => 100,
            'pax_max' => null,
            'pic_id' => $this->actor->id,
            'status' => null,
            'remark' => null,
        ], $lain);
    }

    private function buat(array $lain = []): Catering
    {
        return $this->writer->create($this->payload($lain), (string) Str::uuid(), $this->actor);
    }

    private function menu(string $nama): Menu
    {
        $kategori = MenuCategory::firstOrCreate(['name' => 'Utama']);

        return Menu::create(['name' => $nama, 'menu_category_id' => $kategori->id]);
    }

    private function counter(string $nama): int
    {
        return (int) DB::table('counters')->where('name', $nama)->value('value');
    }

    public function test_numbers_are_sequential_with_ucr_prefix(): void
    {
        $this->assertSame('UCR-1', $this->buat()->catering_number);
        $this->assertSame('UCR-2', $this->buat(['client_id' => Client::factory()->create(['name' => 'BCA'])->id])->catering_number);
    }

    public function test_catering_counter_is_separate_from_reservations(): void
    {
        $area = Area::create(['name' => 'VIP 1', 'category' => 'restaurant']);
        app(ReservationWriter::class)->create([
            'reservation_date' => '2026-12-24',
            'guest_name' => 'Bapak Wanda',
            'phone' => '0811',
            'pic_id' => $this->actor->id,
            'area_id' => $area->id,
            'start_time' => '12:00',
            'pax' => 4,
        ], (string) Str::uuid(), $this->actor);

        $this->assertSame('UCR-1', $this->buat()->catering_number);
        $this->assertSame(1, $this->counter('reservation'));
        $this->assertSame(1, $this->counter('catering'));
    }

    public function test_same_idempotency_key_returns_same_row(): void
    {
        $kunci = (string) Str::uuid();

        $pertama = $this->writer->create($this->payload(), $kunci, $this->actor);
        $kedua = $this->writer->create($this->payload(), $kunci, $this->actor);

        $this->assertSame($pertama->id, $kedua->id);
        $this->assertSame('UCR-1', $kedua->catering_number);
        $this->assertSame(1, Catering::count());
        $this->assertSame(1, $this->counter('catering'));
    }

    public function test_number_never_changes_on_update(): void
    {
        $catering = $this->buat();

        $diubah = $this->writer->update($catering, ['remark' => 'DP sudah masuk'], 1, $this->actor);

        $this->assertSame('UCR-1', $diubah->catering_number);
        $this->assertSame(2, $diubah->version);
        $this->assertSame($this->actor->id, $diubah->updated_by);
    }

    public function test_stale_version_is_rejected(): void
    {
        $catering = $this->buat();

        $this->expectException(StaleCateringException::class);

        $this->writer->update($catering, ['remark' => 'x'], 0, $this->actor);
    }

    public function test_end_equal_to_start_is_rejected(): void
    {
        $this->expectException(InvalidCateringException::class);

        $this->buat(['start_time' => '10:00', 'end_time' => '10:00']);
    }

    public function test_end_before_start_is_rejected(): void
    {
        try {
            $this->buat(['start_time' => '12:00', 'end_time' => '10:00']);
            $this->fail('Jam selesai sebelum jam mulai seharusnya ditolak.');
        } catch (InvalidCateringException $e) {
            $this->assertSame('end_time', $e->kolom);
        }

        $this->assertSame(0, Catering::count());
        $this->assertSame(0, $this->counter('catering'), 'Penolakan tidak boleh memakan nomor.');
    }

    public function test_early_and_late_hours_are_accepted(): void
    {
        $pagi = $this->buat(['start_time' => '06:00', 'end_time' => '07:00']);
        $malam = $this->buat(['start_time' => '22:30', 'end_time' => '23:30', 'client_id' => Client::factory()->create(['name' => 'BCA'])->id]);

        $this->assertSame('06:00', (string) $pagi->fresh()->start_time);
        $this->assertSame('23:30', (string) $malam->fresh()->end_time);
    }

    public function test_overlapping_caterings_are_both_saved(): void
    {
        $this->buat();
        $this->buat();

        $this->assertSame(2, Catering::whereDate('event_date', '2026-12-24')->count());
    }

    public function test_pax_max_must_exceed_pax(): void
    {
        $this->expectException(InvalidCateringException::class);

        $this->buat(['pax' => 10, 'pax_max' => 10]);
    }

    public function test_pax_max_must_exceed_pax_even_on_partial_update(): void
    {
        $catering = $this->buat(['pax' => 10, 'pax_max' => 14]);

        $this->expectException(InvalidCateringException::class);

        $this->writer->update($catering, ['pax' => 20], 1, $this->actor);
    }

    public function test_missing_client_is_rejected(): void
    {
        try {
            $this->buat(['client_id' => null]);
            $this->fail('Klien kosong seharusnya ditolak.');
        } catch (InvalidCateringException $e) {
            $this->assertSame('client_id', $e->kolom);
        }
    }

    public function test_missing_pic_is_rejected(): void
    {
        try {
            $this->buat(['pic_id' => null]);
            $this->fail('PIC kosong seharusnya ditolak.');
        } catch (InvalidCateringException $e) {
            $this->assertSame('pic_id', $e->kolom);
        }
    }

    public function test_missing_location_is_rejected(): void
    {
        $this->expectException(InvalidCateringException::class);

        $this->buat(['location' => '   ']);
    }

    public function test_menu_items_are_synced_with_pax_and_remark(): void
    {
        $nasi = $this->menu('Nasi Liwet');

        $catering = $this->buat(['menu_items' => [
            ['menu_id' => $nasi->id, 'pax' => 120, 'remark' => ' tidak pedas '],
        ]]);

        $pivot = $catering->fresh()->menus->sole()->pivot;
        $this->assertSame(120, (int) $pivot->pax);
        $this->assertSame('tidak pedas', $pivot->remark);
    }

    public function test_menu_items_absent_keeps_menus_and_empty_clears_them(): void
    {
        $nasi = $this->menu('Nasi Liwet');
        $catering = $this->buat(['menu_items' => [['menu_id' => $nasi->id, 'pax' => 100]]]);

        $catering = $this->writer->update($catering, ['remark' => 'tanpa menyentuh menu'], 1, $this->actor);
        $this->assertCount(1, $catering->fresh()->menus);

        $this->writer->update($catering, ['menu_items' => []], 2, $this->actor);
        $this->assertCount(0, $catering->fresh()->menus);
    }

    public function test_changes_are_logged(): void
    {
        $catering = $this->buat();

        $this->writer->update($catering, ['remark' => 'DP sudah masuk'], 1, $this->actor);

        $this->assertTrue(
            DB::table('activity_log')
                ->where('log_name', 'catering')
                ->where('subject_id', $catering->id)
                ->where('description', 'updated')
                ->exists()
        );
    }
}
