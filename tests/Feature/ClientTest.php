<?php

namespace Tests\Feature;

use App\Filament\Resources\Caterings\Pages\CreateCatering;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Clients\Pages\ManageClients;
use App\Models\Catering;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ClientTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel('cms');

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    private function migrasiKlien(): object
    {
        return require database_path('migrations/2026_12_04_000002_add_client_id_to_caterings_table.php');
    }

    // ── Master klien ──────────────────────────────────────────────────

    public function test_staff_without_catering_rights_cannot_open_clients(): void
    {
        $staf = User::factory()->create();
        $staf->assignRole('staff');

        $this->actingAs($staf)->get(ClientResource::getUrl('index'))->assertForbidden();
        $this->actingAs($this->admin)->get(ClientResource::getUrl('index'))->assertOk();
    }

    public function test_admin_creates_a_client(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ManageClients::class)
            ->callAction('create', [
                'name' => '  Pertamina  ',
                'contact_person' => 'Bu Rina',
                'phone' => '0812-3456-789',
                'email' => 'RINA@Pertamina.test',
                'address' => 'Jl. Medan Merdeka Timur 1A',
            ])
            ->assertHasNoActionErrors();

        $klien = Client::sole();
        $this->assertSame('Pertamina', $klien->name);
        $this->assertSame('08123456789', $klien->phone);
        $this->assertSame('rina@pertamina.test', $klien->email);
    }

    public function test_client_names_are_unique_regardless_of_case(): void
    {
        Client::factory()->create(['name' => 'Pertamina']);
        $this->actingAs($this->admin);

        Livewire::test(ManageClients::class)
            ->callAction('create', ['name' => 'PERTAMINA'])
            ->assertHasActionErrors(['name' => 'unique']);

        $this->assertSame(1, Client::count());
    }

    public function test_a_client_with_caterings_cannot_be_deleted(): void
    {
        $catering = Catering::factory()->create();
        $this->actingAs($this->admin);

        Livewire::test(ManageClients::class)
            ->callTableAction(DeleteAction::class, $catering->client)
            ->assertNotified('Tidak bisa dihapus');

        $this->assertModelExists($catering->client);
    }

    public function test_an_unused_client_can_be_deleted(): void
    {
        $klien = Client::factory()->create();
        $this->actingAs($this->admin);

        Livewire::test(ManageClients::class)
            ->callTableAction(DeleteAction::class, $klien);

        $this->assertModelMissing($klien);
    }

    // ── Form catering ────────────────────────────────────────────────

    public function test_picking_a_client_fills_contact_fields(): void
    {
        $klien = Client::factory()->create([
            'name' => 'Pertamina',
            'contact_person' => 'Bu Rina',
            'phone' => '08123456789',
            'email' => 'rina@pertamina.test',
            'address' => 'Gedung Pertamina Pusat',
        ]);
        $this->actingAs($this->admin);

        Livewire::test(CreateCatering::class)
            ->fillForm(['client_id' => $klien->id])
            ->assertSchemaStateSet([
                'contact_person' => 'Bu Rina',
                'phone' => '08123456789',
                'email' => 'rina@pertamina.test',
                'location' => 'Gedung Pertamina Pusat',
            ]);
    }

    /** Lokasi acara bisa berbeda dari alamat klien: yang sudah diketik tidak ditimpa. */
    public function test_picking_a_client_keeps_a_location_already_typed(): void
    {
        $klien = Client::factory()->create(['address' => 'Kantor Pusat']);
        $this->actingAs($this->admin);

        Livewire::test(CreateCatering::class)
            ->fillForm(['location' => 'Lapangan Monas', 'client_id' => $klien->id])
            ->assertSchemaStateSet(['location' => 'Lapangan Monas']);
    }

    /** Pilihan (a): kontak bisa diubah per pesanan tanpa mengubah data klien. */
    public function test_contact_can_differ_per_order_without_touching_the_client(): void
    {
        $klien = Client::factory()->create(['name' => 'Pertamina', 'contact_person' => 'Bu Rina']);
        $this->actingAs($this->admin);

        Livewire::test(CreateCatering::class)
            ->fillForm([
                'event_date' => '2026-12-24',
                'start_time' => '10.00-12.00',
                'client_id' => $klien->id,
                'contact_person' => 'Pak Budi',
                'location' => 'Gedung Pertamina',
                'pax' => 100,
                'pic_id' => $this->admin->id,
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('Pak Budi', Catering::sole()->contact_person);
        $this->assertSame('Bu Rina', $klien->fresh()->contact_person);
        $this->assertSame($klien->id, Catering::sole()->client_id);
    }

    public function test_a_new_client_can_be_added_from_the_catering_form(): void
    {
        $this->actingAs($this->admin);

        $form = Livewire::test(CreateCatering::class)
            ->callFormComponentAction('client_id', 'createOption', data: [
                'name' => 'Bank BCA',
                'contact_person' => 'Pak Andi',
                'phone' => '0811-222-333',
            ])
            ->assertHasNoFormComponentActionErrors();

        $klien = Client::where('name', 'Bank BCA')->sole();

        $form->assertSchemaStateSet([
            'client_id' => $klien->id,
            'contact_person' => 'Pak Andi',
            'phone' => '0811222333',
        ]);
    }

    public function test_client_is_required_on_the_catering_form(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateCatering::class)
            ->fillForm(['client_id' => null])
            ->call('create')
            ->assertHasFormErrors(['client_id' => 'required']);
    }

    // ── Migrasi data lama ────────────────────────────────────────────

    /**
     * Catering yang sudah tercatat dengan nama klien sebagai teks dihubungkan ke
     * baris klien: nama yang sama (abaikan spasi dan huruf besar) jadi satu klien,
     * kontaknya diambil dari baris pertama yang punya isi. Diuji lewat method
     * logikanya, bukan up() — DDL meng-commit transaksi test (aturan #21).
     */
    public function test_existing_caterings_are_linked_to_clients_by_name(): void
    {
        $a = Catering::factory()->create();
        $b = Catering::factory()->create();
        $c = Catering::factory()->create();

        $this->migrasiKlien()->hubungkan([
            (object) ['id' => $a->id, 'client_name' => 'Pertamina', 'contact_person' => null, 'phone' => null, 'email' => null],
            (object) ['id' => $b->id, 'client_name' => ' pertamina ', 'contact_person' => 'Bu Rina', 'phone' => '0812', 'email' => null],
            (object) ['id' => $c->id, 'client_name' => 'BCA', 'contact_person' => null, 'phone' => null, 'email' => 'x@bca.test'],
        ]);

        $this->assertSame(1, Client::where('name', 'Pertamina')->count(), 'Nama yang sama harus jadi satu klien.');
        $this->assertSame(1, Client::where('name', 'BCA')->count());

        $pertamina = Client::where('name', 'Pertamina')->sole();
        $this->assertSame('Bu Rina', $pertamina->contact_person);
        $this->assertSame('0812', $pertamina->phone);

        $this->assertSame($pertamina->id, (int) DB::table('caterings')->where('id', $a->id)->value('client_id'));
        $this->assertSame($pertamina->id, (int) DB::table('caterings')->where('id', $b->id)->value('client_id'));
        $this->assertSame(
            Client::where('name', 'BCA')->value('id'),
            (int) DB::table('caterings')->where('id', $c->id)->value('client_id'),
        );
    }
}
