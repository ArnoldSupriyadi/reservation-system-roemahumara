<?php

namespace Tests\Feature;

use App\Models\Catering;
use App\Models\Client;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CateringModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_catering_counter_row_exists(): void
    {
        $nilai = DB::table('counters')->where('name', 'catering')->value('value');

        $this->assertNotNull($nilai, 'Baris penghitung catering tidak ada.');
        $this->assertSame(0, (int) $nilai);
        $this->assertTrue(DB::table('counters')->where('name', 'reservation')->exists());
    }

    public function test_times_cast_to_jam(): void
    {
        $catering = Catering::factory()->create(['start_time' => '10:00', 'end_time' => '12:00']);

        $this->assertSame('10:00', (string) $catering->fresh()->start_time);
        $this->assertSame('12:00', (string) $catering->fresh()->end_time);
    }

    public function test_pax_label(): void
    {
        $this->assertSame('10–14', Catering::factory()->make(['pax' => 10, 'pax_max' => 14])->paxLabel());
        $this->assertSame('50', Catering::factory()->make(['pax' => 50, 'pax_max' => null])->paxLabel());
    }

    public function test_menus_pivot_carries_pax_and_remark(): void
    {
        $catering = Catering::factory()->create();
        $kategori = MenuCategory::create(['name' => 'Utama']);
        $menu = Menu::create(['name' => 'Nasi Liwet', 'menu_category_id' => $kategori->id]);

        $catering->menus()->attach($menu->id, ['pax' => 30, 'remark' => 'tidak pedas']);

        $pivot = $catering->fresh()->menus->first()->pivot;
        $this->assertSame(30, (int) $pivot->pax);
        $this->assertSame('tidak pedas', $pivot->remark);
    }

    public function test_pic_is_required_at_database_level(): void
    {
        $user = User::factory()->create();

        $this->assertTrue(Schema::hasTable('caterings'));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/pic_id/');

        DB::table('caterings')->insert([
            'catering_number' => 'UCR-999',
            'event_date' => '2026-12-24',
            'start_time' => '10:00',
            'client_id' => Client::factory()->create()->id,
            'location' => 'Jakarta',
            'pax' => 100,
            'created_by' => $user->id,
            'version' => 1,
        ]);
    }

    public function test_a_catering_belongs_to_a_client(): void
    {
        $catering = Catering::factory()->create(['client_name' => 'Pertamina']);

        $this->assertSame('Pertamina', $catering->fresh()->client->name);
        $this->assertTrue($catering->client->caterings->contains($catering));
    }

    public function test_public_columns_exclude_private_contact(): void
    {
        foreach (['phone', 'email', 'contact_person'] as $kolom) {
            $this->assertNotContains($kolom, Catering::KOLOM_PUBLIK);
        }
    }
}
